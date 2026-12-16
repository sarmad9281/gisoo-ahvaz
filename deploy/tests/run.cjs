#!/usr/bin/env node
/**
 * Gisoo Beauty — release deployment test suite.
 *
 * Exercises deploy/release.php, the release gate (deploy/gate/index.php),
 * deploy/probe/health.php and deploy/lib/* against real temp site directories
 * using an isolated PHP runtime:
 *
 *   - PHP runs through @php-wasm/node via deploy/tests/support/php-exec.cjs
 *     (no system PHP needed; needs `npm install` of the two dev packages).
 *   - HTTP requests are simulated by driving the installed gate/index.php with
 *     CGI-style superglobals (support/cgi-bin.php) — that is a simulation.
 *   - `init`'s fail-closed barrier proof runs against a real HTTP server
 *     stand-in (support/web-server.cjs) that applies the site's deployed
 *     .htaccess files the way Apache does (gate/barrier rules, child .htaccess
 *     overrides, mod_rewrite unavailable, .htaccess ignored).
 *   - With GISOO_TEST_APACHE_BIN set, support/apache-test.cjs additionally runs
 *     the same rules against a REAL Apache httpd 2.4 (PHP via a php-wasm CGI
 *     wrapper, support/php-cgi.cjs). It is skipped otherwise.
 *   - Artifact provenance is verified against a local stand-in of the GitHub
 *     Git Data API (support/provenance-server.cjs + support/git-tree.cjs) via
 *     GISOO_RELEASE_API_BASE. Real git blob/tree SHAs are computed, so the PHP
 *     verifier runs the exact production code path.
 *   - The application + database health check runs against a SQLite fixture
 *     built from database/schema.sql (support/mkdb.php), because no MySQL
 *     server exists in this sandbox. MySQL behaviour must still be verified on
 *     the host.
 *
 * This file is test tooling and is not copied into release artifacts.
 */
'use strict';

const { spawn, spawnSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const http = require('http');
const os = require('os');
const path = require('path');

const { buildCommitTree } = require('./support/git-tree.cjs');

const REPO = path.resolve(__dirname, '..', '..');
const PHP_EXEC = path.join(__dirname, 'support', 'php-exec.cjs');
const RELEASE_CLI = path.join(REPO, 'deploy', 'release.php');
const PROVENANCE_SERVER = path.join(__dirname, 'support', 'provenance-server.cjs');
const MKDB = path.join(__dirname, 'support', 'mkdb.php');
const SCHEMA = path.join(REPO, 'database', 'schema.sql');
const WEB_SERVER = path.join(__dirname, 'support', 'web-server.cjs');
const APACHE_TEST = path.join(__dirname, 'support', 'apache-test.cjs');
const DBFIX = path.join(__dirname, 'support', 'dbfix.php');
const SCHEMA_EVAL = path.join(__dirname, 'support', 'schema-eval.php');

let passed = 0;
let failed = 0;
let skipped = 0;
const failures = [];
const skips = [];

function check(name, condition, detail) {
  if (condition) {
    passed++;
    console.log('  PASS ' + name);
  } else {
    failed++;
    failures.push(name + (detail ? ' — ' + detail : ''));
    console.log('  FAIL ' + name + (detail ? ' — ' + detail : ''));
  }
}

/**
 * Honest skip: the check could not run in this environment (missing git
 * objects / tooling). Never counted as a pass. With
 * GISOO_REQUIRE_COMBINED_FIXTURE=1 (set in CI) a skip is escalated to a FAIL
 * so CI can never silently lose the real combined-artifact proof.
 */
function skip(name, reason) {
  if (process.env.GISOO_REQUIRE_COMBINED_FIXTURE === '1') {
    check(name + ' [REQUIRED in CI, cannot skip]', false, reason);
    return;
  }
  skipped++;
  skips.push(name + ' — ' + reason);
  console.log('  SKIP ' + name + ' — ' + reason);
}

function sha256(text) {
  return crypto.createHash('sha256').update(text).digest('hex');
}

function makeSha(label) {
  // Git commit SHAs are 40 hex characters (the deploy tool enforces this).
  return sha256('gisoo-test-release-' + label).slice(0, 40);
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

// ---------------------------------------------------------------------------
// Temporary directories
// ---------------------------------------------------------------------------

const tmpBase = fs.mkdtempSync(path.join(os.tmpdir(), 'gisoo-tests-'));
const sites = [];

function mkTmp(prefix) {
  const dir = fs.mkdtempSync(path.join(tmpBase, prefix));
  return dir;
}

// ---------------------------------------------------------------------------
// Fixture helpers
// ---------------------------------------------------------------------------

function copyDir(src, dst) {
  fs.mkdirSync(dst, { recursive: true });
  for (const entry of fs.readdirSync(src, { withFileTypes: true })) {
    if (entry.name === 'node_modules' || entry.name === '.git') continue;
    if (entry.name === 'config.local.php' || entry.name === '.env') continue;
    const from = path.join(src, entry.name);
    const to = path.join(dst, entry.name);
    if (entry.isSymbolicLink()) continue;
    if (entry.isDirectory()) copyDir(from, to);
    else if (entry.isFile()) fs.copyFileSync(from, to);
  }
}

function listFilesRecursive(dir, prefix = '') {
  const out = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const rel = prefix ? prefix + '/' + entry.name : entry.name;
    if (entry.isDirectory()) out.push(...listFilesRecursive(path.join(dir, entry.name), rel));
    else if (entry.isFile()) out.push(rel);
  }
  return out;
}

/**
 * Build a zip artifact from the current working tree that looks exactly like a
 * GitHub archive: root directory `gisoo-ahvaz-<sha>/` containing the repository.
 *
 * Returns the artifact path and the commit-tree listing for <sha>, so the
 * provenance server can serve a real Git Data API commit/tree for it.
 */
function buildArtifact(sha, options = {}) {
  const mutate = options.mutate;
  const prefixOverride = options.prefixOverride;
  // Source tree for the archive contents. Defaults to this checkout; the
  // combined-artifact test passes a tree assembled from the real PR #65 +
  // PR #66 commit objects (never a branch merge).
  const sourceDir = options.sourceDir || REPO;
  const top = prefixOverride || ('gisoo-ahvaz-' + sha);
  const tmp = mkTmp('artifact-src-');
  const dest = path.join(tmp, top);
  fs.mkdirSync(dest, { recursive: true });
  for (const dir of ['public', 'src', 'config', 'database', 'docs', 'deploy']) {
    if (fs.existsSync(path.join(sourceDir, dir))) copyDir(path.join(sourceDir, dir), path.join(dest, dir));
  }
  for (const file of ['README.md', '.gitignore']) {
    if (fs.existsSync(path.join(sourceDir, file))) fs.copyFileSync(path.join(sourceDir, file), path.join(dest, file));
  }
  const localConfig = path.join(dest, 'config', 'config.local.php');
  if (fs.existsSync(localConfig)) fs.unlinkSync(localConfig);
  if (mutate) mutate(dest);

  // Commit-tree listing over the archive contents (relative to the root dir).
  const files = listFilesRecursive(dest)
    .sort()
    .map((rel) => ({ path: rel, content: fs.readFileSync(path.join(dest, rel)) }));
  const tree = buildCommitTree(files);

  const zipFile = path.join(tmpBase, 'artifact-' + crypto.randomBytes(4).toString('hex') + '.zip');
  const zip = spawnSync('zip', ['-rq', zipFile, top], { cwd: tmp, encoding: 'utf8' });
  if (zip.status !== 0) throw new Error('zip failed: ' + zip.stderr);
  fs.rmSync(tmp, { recursive: true, force: true });
  return { file: zipFile, rootTreeSha: tree.rootTreeSha, listing: tree.listing, fileCount: files.length };
}

/** Create a pre-init legacy site (public_html + app/config/config.local.php + uploads). */
function createLegacySite(options = {}) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'gisoo-site-'));
  sites.push(root);
  const publicHtml = path.join(root, 'public_html');
  fs.mkdirSync(path.join(publicHtml, 'assets'), { recursive: true });
  fs.mkdirSync(path.join(publicHtml, 'uploads'), { recursive: true });
  fs.writeFileSync(path.join(publicHtml, 'index.php'), "<?php // legacy entrypoint\nrequire dirname(__DIR__) . '/app/src/bootstrap.php';\n");
  fs.writeFileSync(path.join(publicHtml, 'assets', 'legacy.css'), '/* legacy asset */\n');
  fs.writeFileSync(path.join(publicHtml, '.htaccess'), "<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteCond %{REQUEST_FILENAME} !-f\n    RewriteCond %{REQUEST_FILENAME} !-d\n    RewriteRule ^(.*)$ index.php [QSA,L]\n</IfModule>\nOptions -Indexes\n");
  fs.writeFileSync(path.join(publicHtml, 'uploads', 'real-upload.txt'), 'user-upload-content-KEEP');
  fs.writeFileSync(path.join(publicHtml, 'uploads', '.htaccess'), "Options -Indexes\n");
  if (options.withWellKnown) {
    fs.mkdirSync(path.join(publicHtml, '.well-known', 'acme-challenge'), { recursive: true });
    fs.writeFileSync(path.join(publicHtml, '.well-known', 'acme-challenge', 'token.txt'), 'acme-token');
  }
  fs.mkdirSync(path.join(root, 'app', 'config'), { recursive: true });
  fs.mkdirSync(path.join(root, 'app', 'src'), { recursive: true });
  fs.writeFileSync(path.join(root, 'app', 'src', 'bootstrap.php'), "<?php // legacy app\n");
  // A real config.local.php that can run the health check: sqlite fixture DB
  // + debug=false (production-like: DB failures are not hidden behind samples).
  const dbFile = path.join(root, 'legacy-fixture.sqlite');
  const db = runMkdb(dbFile, options.schemaFile || SCHEMA);
  if (!db.ok) throw new Error('mkdb failed: ' + db.stderr);
  fs.writeFileSync(path.join(root, 'app', 'config', 'config.local.php'), legacyConfigSource(dbFile));
  return root;
}

function legacyConfigSource(dbFile) {
  return [
    '<?php',
    'return [',
    "    'app' => ['name' => 'test', 'base_url' => '', 'debug' => false, 'timezone' => 'Asia/Tehran'],",
    "    'db' => ['dsn' => 'sqlite:" + dbFile + "', 'host' => '127.0.0.1', 'port' => 3306, 'name' => 'x', 'user' => 'y', 'pass' => '', 'charset' => 'utf8mb4'],",
    "    'owner' => ['username' => 'owner-test', 'password' => 'SECRET_TOKEN_SHOULD_NOT_LEAK', 'password_hash' => ''],",
    "    'features' => ['zarinpal' => false, 'card_transfer' => true, 'sms' => false],",
    '];',
    '',
  ].join('\n');
}

function runMkdb(dbFile, schemaFile = SCHEMA) {
  const res = spawnSync(process.execPath, [PHP_EXEC, 'cli', MKDB, dbFile, schemaFile], { encoding: 'utf8' });
  return { ok: res.status === 0, stdout: res.stdout || '', stderr: res.stderr || '' };
}

/** Run one SQL statement against a SQLite test DB (test-only fixture helper). */
function dbFix(dbFile, sql) {
  const res = spawnSync(process.execPath, [PHP_EXEC, 'cli', DBFIX, dbFile, sql], { encoding: 'utf8' });
  if (res.status !== 0) {
    throw new Error('dbfix failed (' + res.status + '): ' + (res.stderr || '').slice(0, 300));
  }
}

/**
 * Artifact mutation modelling the Phase 4B release: database/schema.sql gains
 * `products.inventory_version` (exactly as the 4B schema defines it) and the
 * release's schema contract declares it explicitly.
 */
function schema4bMutate(tag) {
  return (dest) => {
    releaseMarker(tag)(dest);
    const schemaFile = path.join(dest, 'database', 'schema.sql');
    const lines = fs.readFileSync(schemaFile, 'utf8').split('\n');
    const inventoryIndex = lines.findIndex((line) => line.includes('`inventory_version`'));
    if (inventoryIndex < 0) {
      const stockIndex = lines.findIndex((line) => line.includes('`stock` INT UNSIGNED NOT NULL DEFAULT 0,'));
      if (stockIndex < 0) throw new Error('stock column line not found in schema.sql');
      lines.splice(stockIndex + 1, 0, '  `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0,');
    } else if (!/`inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0,/.test(lines[inventoryIndex])) {
      throw new Error('existing inventory_version declaration does not match the Phase 4B schema');
    }
    fs.writeFileSync(schemaFile, lines.join('\n'));
    const contractFile = path.join(dest, 'database', 'schema-contract.json');
    const contract = JSON.parse(fs.readFileSync(contractFile, 'utf8'));
    contract.release = 'phase4b-inventory-version';
    if (!contract.requires.some((rule) => rule && rule.table === 'products' && rule.column === 'inventory_version')) {
      contract.requires.push({ table: 'products', column: 'inventory_version', type: 'BIGINT UNSIGNED', nullable: false, default: '0' });
    }
    fs.writeFileSync(contractFile, JSON.stringify(contract, null, 4) + '\n');
  };
}

// ---------------------------------------------------------------------------
// Provenance registry (GitHub API stand-in)
// ---------------------------------------------------------------------------

const provenanceRegistryFile = path.join(tmpBase, 'provenance-registry.json');
const provenancePortFile = path.join(tmpBase, 'provenance-port.txt');
let provenanceServer = null;
let provenanceBase = '';

function writeRegistry(registry) {
  fs.writeFileSync(provenanceRegistryFile, JSON.stringify(registry));
}

function registryAddCommit(registry, sha, artifact) {
  registry.commits[sha] = artifact.rootTreeSha;
  registry.trees[artifact.rootTreeSha] = { sha: artifact.rootTreeSha, truncated: false, tree: artifact.listing };
  return registry;
}

async function startProvenanceServer() {
  writeRegistry({ commits: {}, trees: {} });
  provenanceServer = spawn(process.execPath, [PROVENANCE_SERVER, provenanceRegistryFile, provenancePortFile], {
    stdio: 'ignore',
  });
  const started = Date.now();
  while (!fs.existsSync(provenancePortFile) && Date.now() - started < 10000) {
    await sleep(50);
  }
  if (!fs.existsSync(provenancePortFile)) throw new Error('provenance test server did not start');
  provenanceBase = 'http://127.0.0.1:' + fs.readFileSync(provenancePortFile, 'utf8').trim();
}

// ---------------------------------------------------------------------------
// Web server stand-in (real HTTP for init's barrier proof)
// ---------------------------------------------------------------------------

const webDocrootFile = path.join(tmpBase, 'web-docroot.txt');
const webModeFile = path.join(tmpBase, 'web-mode.txt');
const webPortFile = path.join(tmpBase, 'web-port.txt');
let webServer = null;
let webBase = '';
let webRootOverride = null;

async function startWebServer() {
  fs.writeFileSync(webModeFile, 'normal');
  webServer = spawn(process.execPath, [WEB_SERVER, tmpBase, webPortFile], {
    env: {
      ...process.env,
      WEB_DOCROOT_FILE: webDocrootFile,
      WEB_MODE_FILE: webModeFile,
    },
    stdio: ['ignore', 'ignore', 'pipe'],
  });
  let stderr = '';
  webServer.stderr.on('data', (d) => { stderr += d; });
  const started = Date.now();
  while (!fs.existsSync(webPortFile) && Date.now() - started < 20000) {
    await sleep(50);
  }
  if (!fs.existsSync(webPortFile)) {
    throw new Error('test web server did not start: ' + stderr.slice(0, 500));
  }
  webBase = 'http://127.0.0.1:' + fs.readFileSync(webPortFile, 'utf8').trim();
}

/** Point the test web server at a site's public_html (one site at a time). */
function useSiteWebRoot(root) {
  fs.writeFileSync(webDocrootFile, path.join(root, 'public_html'));
}

/** Switch the simulated web server behaviour: normal | no-rewrite | ignore-htaccess. */
function setWebMode(mode) {
  fs.writeFileSync(webModeFile, mode);
}

/**
 * Real HTTP request through the test web server stand-in (applies the site's
 * actual .htaccess rules, including the barrier rules that only the web server
 * enforces). Switches the server's docroot to <root>/public_html first.
 */
async function webRequest(root, uri) {
  useSiteWebRoot(root);
  return new Promise((resolve, reject) => {
    const req = http.request(
      { host: '127.0.0.1', port: Number(new URL(webBase).port), path: uri, method: 'GET', timeout: 60000, agent: false },
      (res) => {
        const chunks = [];
        res.on('data', (c) => chunks.push(c));
        res.on('end', () => resolve({
          status: res.statusCode,
          headers: res.headers,
          text: Buffer.concat(chunks).toString('utf8'),
        }));
      }
    );
    req.on('timeout', () => { req.destroy(); reject(new Error('webRequest timeout for ' + uri)); });
    req.on('error', reject);
    req.end();
  });
}

/**
 * Every `init` call in this suite goes through the test web server: point it
 * at the site's public_html and pass --web-url unless the caller set one.
 */
function prepareWebArgs(args) {
  if (args[0] !== 'init') return args;
  const rootArg = args.find((a) => a.startsWith('--root='));
  if (rootArg && webRootOverride === null) useSiteWebRoot(rootArg.slice('--root='.length));
  if (!args.some((a) => a.startsWith('--web-url='))) {
    args = [...args, '--web-url=' + webBase];
  }
  return args;
}

/** Run fn while the test web server serves a DIFFERENT docroot than the site's. */
async function withWebRootOverride(root, fn) {
  webRootOverride = true;
  useSiteWebRoot(root);
  try {
    return await fn();
  } finally {
    webRootOverride = null;
  }
}

// ---------------------------------------------------------------------------
// PHP execution helpers
// ---------------------------------------------------------------------------

function baseEnv(extra = {}) {
  return {
    ...process.env,
    GISOO_RELEASE_API_BASE: provenanceBase,
    ...extra,
  };
}

function cli(args, env = {}) {
  args = prepareWebArgs(args);
  const res = spawnSync(process.execPath, [PHP_EXEC, 'cli', RELEASE_CLI, ...args], {
    env: baseEnv(env),
    encoding: 'utf8',
    maxBuffer: 64 * 1024 * 1024,
  });
  if (res.error) throw res.error;
  let json = null;
  try { json = JSON.parse(res.stdout); } catch (e) { /* not json */ }
  return { code: res.status, stdout: res.stdout || '', stderr: res.stderr || '', json };
}

function cliAsync(args, env = {}) {
  args = prepareWebArgs(args);
  return new Promise((resolve) => {
    const child = spawn(process.execPath, [PHP_EXEC, 'cli', RELEASE_CLI, ...args], { env: baseEnv(env) });
    let stdout = '';
    let stderr = '';
    child.stdout.on('data', (d) => { stdout += d; });
    child.stderr.on('data', (d) => { stderr += d; });
    child.on('close', (code) => {
      let json = null;
      try { json = JSON.parse(stdout); } catch (e) { /* not json */ }
      resolve({ code, stdout, stderr, json });
    });
  });
}

function httpRequestAsync(docroot, uri, opts = {}) {
  return new Promise((resolve, reject) => {
    const env = {
      ...process.env,
      TEST_DOCROOT: docroot,
      HTTP_METHOD: opts.method || 'GET',
      HTTP_URI: uri,
      HTTP_HEADERS: JSON.stringify(opts.headers || {}),
      ...(opts.env || {}),
    };
    if (opts.body !== undefined) env.HTTP_BODY_B64 = Buffer.from(String(opts.body)).toString('base64');
    const child = spawn(process.execPath, [PHP_EXEC, 'http', docroot], { env });
    let stdout = '';
    let stderr = '';
    child.stdout.on('data', (d) => { stdout += d; });
    child.stderr.on('data', (d) => { stderr += d; });
    child.on('close', (code) => {
      if (code !== 0) {
        reject(new Error('php-exec http failed: ' + stderr.slice(0, 500)));
        return;
      }
      try {
        const parsed = JSON.parse(stdout);
        parsed.text = Buffer.from(parsed.bodyB64 || '', 'base64').toString('utf8');
        resolve(parsed);
      } catch (e) {
        reject(new Error('bad php-exec output: ' + stdout.slice(0, 300) + ' ' + stderr.slice(0, 300)));
      }
    });
  });
}

function httpRequest(docroot, uri, opts = {}) {
  const env = {
    ...process.env,
    TEST_DOCROOT: docroot,
    HTTP_METHOD: opts.method || 'GET',
    HTTP_URI: uri,
    HTTP_HEADERS: JSON.stringify(opts.headers || {}),
    ...(opts.env || {}),
  };
  if (opts.body !== undefined) env.HTTP_BODY_B64 = Buffer.from(String(opts.body)).toString('base64');
  const res = spawnSync(process.execPath, [PHP_EXEC, 'http', docroot], {
    env,
    encoding: 'utf8',
    maxBuffer: 64 * 1024 * 1024,
  });
  if (res.status !== 0) throw new Error('php-exec http failed: ' + (res.stderr || '').slice(0, 500));
  const parsed = JSON.parse(res.stdout);
  parsed.text = Buffer.from(parsed.bodyB64 || '', 'base64').toString('utf8');
  return parsed;
}

async function waitForFile(file, timeoutMs = 20000) {
  const start = Date.now();
  while (Date.now() - start < timeoutMs) {
    if (fs.existsSync(file) && fs.readFileSync(file, 'utf8').trim() !== '') return true;
    await sleep(100);
  }
  return false;
}

async function waitForExit(childPromise, timeoutMs = 90000) {
  return Promise.race([
    childPromise,
    new Promise((_, reject) => setTimeout(() => reject(new Error('timeout waiting for process')), timeoutMs)),
  ]);
}

function readJson(file) {
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

function readState(root) {
  return readJson(path.join(root, 'state', 'state.json'));
}

function headerValue(response, name) {
  const lower = name.toLowerCase();
  for (const [k, v] of Object.entries(response.headers || {})) {
    if (k.toLowerCase() === lower) return Array.isArray(v) ? v.join(', ') : String(v);
  }
  return null;
}

/**
 * Replace the shared config with a broken one (bad DB path), restoring it after
 * the callback. Used to test that the pre-activation health check fails closed.
 */
function withBrokenSharedConfig(root, fn) {
  const file = path.join(root, 'shared', 'config.local.php');
  const original = fs.readFileSync(file, 'utf8');
  // Point the sqlite DSN at a non-existent directory so the health probe fails.
  const broken = original.replace(/sqlite:[^']*/, 'sqlite:/nonexistent-dir/gisoo-missing.sqlite');
  fs.writeFileSync(file, broken);
  try {
    return fn();
  } finally {
    fs.writeFileSync(file, original);
  }
}

/**
 * Run fn with the shared config's sqlite DSN replaced by `dsn` (async-aware),
 * restoring the original config afterwards. The operator's fixed shared config
 * is never left modified, even on exceptions.
 */
async function withSharedConfigDsn(root, dsn, fn) {
  const file = path.join(root, 'shared', 'config.local.php');
  const original = fs.readFileSync(file, 'utf8');
  const swapped = original.replace(/sqlite:[^']*/, dsn);
  if (swapped === original) throw new Error('shared config has no sqlite DSN to replace');
  fs.writeFileSync(file, swapped);
  try {
    return await fn();
  } finally {
    fs.writeFileSync(file, original);
  }
}

/** Initialize a fresh site and run the SQLite fixture; returns helpers. */
function initSite(options = {}) {
  const root = createLegacySite(options);
  const args = ['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=' + (options.drainNote || 'legacy workers drained in test fixture'), '--json'];
  const res = cli(args);
  if (res.code !== 0) throw new Error('init failed: ' + res.stdout + res.stderr);
  return { root, docroot: path.join(root, 'public_html') };
}

/**
 * Register an artifact for a sha in the provenance registry and return the
 * common metadata used by assertions.
 */
function registerArtifact(registry, sha, options = {}) {
  const artifact = buildArtifact(sha, options);
  registryAddCommit(registry, sha, artifact);
  writeRegistry(registry);
  return artifact;
}

function releaseMarker(tag) {
  return (dest) => {
    const home = path.join(dest, 'src', 'views', 'pages', 'home.php');
    fs.appendFileSync(home, '\n<!-- GISOO-TEST-RELEASE:' + tag + ' -->\n');
    const css = path.join(dest, 'public', 'assets', 'css', 'style.css');
    fs.appendFileSync(css, '\n/* GISOO-TEST-RELEASE:' + tag + ' */\n');
  };
}

/**
 * Register an artifact whose archive name and SHA are correct, but whose
 * *content* does not match the commit tree the provenance source reports:
 * the registry tree is the honest repository content, while the zip carries a
 * tampered file (a release marker appended to home.php / style.css).
 */
function registerForgedArtifact(registry, sha, tag) {
  const tampered = buildArtifact(sha, { mutate: releaseMarker(tag) });
  const honest = buildArtifact(sha, {});
  registry.commits[sha] = honest.rootTreeSha;
  registry.trees[honest.rootTreeSha] = { sha: honest.rootTreeSha, truncated: false, tree: honest.listing };
  writeRegistry(registry);
  return tampered;
}

/** Make sure `sha` is the active release; no-op when it already is. */
function ensureActive(root, sha) {
  const state = readState(root);
  if (state.status === 'active' && state.active_sha === sha) return { code: 0, json: { result: 'already-active' } };
  return cli(['activate', '--sha=' + sha, '--root=' + root, '--json']);
}

// ---------------------------------------------------------------------------
// Real combined artifact (PR #65 + PR #66) — test-only, git-object based
// ---------------------------------------------------------------------------
//
// Finding 1 of the follow-up review: the synthetic `mutate4b()` fixture edits
// schema.sql AND hand-adds an explicit `inventory_version` rule to the contract,
// so passing it does not prove the REAL combined artifact of PR #65 + PR #66
// carries or enforces that definition.
//
// This builder reconstructs the combined tree from the actual git commit
// objects of the two PR heads (and main, when the checkout is a PR merge
// commit). It never merges into any branch, never creates a branch, never
// pushes: it only uses `git merge-tree --write-tree` + `git cat-file` on
// already-present objects and writes the result into a temporary directory.
//
// The combined tree needs ONE semantic conflict resolution (src/helpers.php:
// PR #65's SHA-pinned asset prefix + PR #66's product-upload routing). The
// resolver keeps both sides; the resulting file is compared byte-for-byte with
// an expected resolution so a silently different resolution cannot pass.

const COMBINED_PINNED = {
  'database/schema.sql': {
    sha256: 'efaf02e2f777bd75da80afc393a1ff7cd53fb25b217c27ce4077ce0806ebed82',
    note: 'PR #66 database/schema.sql (inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0 after stock)',
  },
  'database/migrations/2026_12_12_0001_phase4b_inventory_version.sql': {
    sha256: '8204d12a0bb9e25ce451cc22ced68c9f74abac1cf505f3e71f86c8f3ea31f6c2',
    note: 'PR #66 operator-run additive migration',
  },
  'database/schema-contract.json': {
    sha256: '7dd012c09e06d54ce43e5c58efc908589975c7ae6fb6c7a5bd3aa80de7b1d0c4',
    note: 'PR #65 contract (storefront-baseline, 15 rules, no inventory_version rule)',
  },
  'src/config.php': {
    sha256: null,
    note: 'PR #65 version (GISOO_SHARED_CONFIG literal required by verifyRelease)',
  },
};

function gitShow(refPath) {
  const r = spawnSync('git', ['-C', REPO, 'show', refPath], { maxBuffer: 256 * 1024 * 1024 });
  if (r.status !== 0) return null;
  return r.stdout;
}

// PR #65's merge commit is the real pre-Phase-4B baseline (old schema, but
// release-aware health). Use it explicitly so PR #66's current schema.sql does
// not accidentally turn an "old release" fixture into a 4B release.
const PRE_4B_BASELINE_COMMIT = '10806b781810e6fe4e2c809f7932e2e680a712d8';
let pre4bBaselineDir = null;
function getPre4bBaselineSource() {
  if (pre4bBaselineDir !== null) return pre4bBaselineDir;
  const dir = mkTmp('pre-4b-baseline-');
  const archive = spawnSync('git', ['-C', REPO, 'archive', '--format=tar', PRE_4B_BASELINE_COMMIT], {
    maxBuffer: 512 * 1024 * 1024,
  });
  if (archive.status !== 0) throw new Error('Cannot read pre-4B baseline commit ' + PRE_4B_BASELINE_COMMIT + ': ' + (archive.stderr || '').toString().slice(0, 500));
  const extracted = spawnSync('tar', ['-x', '-C', dir], { input: archive.stdout });
  if (extracted.status !== 0) throw new Error('Cannot extract pre-4B baseline commit: ' + (extracted.stderr || '').toString().slice(0, 500));
  pre4bBaselineDir = dir;
  return dir;
}

function gitObjectType(rev) {
  const r = spawnSync('git', ['-C', REPO, 'cat-file', '-t', rev], { encoding: 'utf8' });
  return r.status === 0 ? r.stdout.trim() : '';
}

function gitRevParse(rev) {
  const r = spawnSync('git', ['-C', REPO, 'rev-parse', '--verify', '--quiet', rev + '^{commit}'], { encoding: 'utf8' });
  return r.status === 0 ? r.stdout.trim() : '';
}

/**
 * True when text contains a real git conflict marker (line-anchored at column
 * 0: `<<<<<<< `, `=======`, `>>>>>>> `). Plain substring checks would match the
 * test tooling's own marker-detection source in the combined tree.
 */
function hasConflictMarkers(text) {
  return /^<{7} /m.test(text) || /^={7}$/m.test(text) || /^>{7} /m.test(text);
}

/**
 * Resolve PR #65's and PR #66's src/helpers.php asset() bodies into one file.
 * Returns the resolved content or null when the conflict shape is unexpected.
 */
function resolveCombinedHelpers(template) {
  const conflict = /^<{7} ([^\n]*)\n([\s\S]*?)^={7}\n([\s\S]*?)^>{7} ([0-9a-f]{40})\n/m;
  const m = template.match(conflict);
  if (!m) return null;
  const ours = m[2];
  const theirs = m[3];
  // PR #65 side: SHA-pinned asset prefix (must be present).
  // PR #66 side: product upload routing (must be present).
  if (!/defined\('GISOO_RELEASE_SHA'\)\s*\?\s*'\/assets\/'\s*\.\s*\(string\)\s*GISOO_RELEASE_SHA\s*\.\s*'\/'\s*:\s*'\/assets\/'/.test(ours)) return null;
  if (!/\$isProductUpload = str_starts_with\(\$relativePath, 'uploads\/products\/'\)/.test(theirs)) return null;
  const resolved = [
    "    $isProductUpload = str_starts_with($relativePath, 'uploads/products/');",
    "    // Release layout: assets are pinned to the release SHA by the gate; product uploads live in shared/uploads.",
    "    $assetPrefix = defined('GISOO_RELEASE_SHA') ? '/assets/' . (string) GISOO_RELEASE_SHA . '/' : '/assets/';",
    "    $assetUrl = $isProductUpload ? url('/' . $relativePath) : url($assetPrefix . $relativePath);",
    '',
  ].join('\n');
  return template.replace(conflict, () => resolved);
}

/**
 * Assemble the REAL combined PR #65 + PR #66 source tree into tmpDir from git
 * objects only. Returns { ok, reason, tree, files }.
 */
function buildCombinedSource(tmpDir) {
  // PR #66 head at the time this review was prepared (pinned). The digests
  // below are for this exact commit; when PR #66 moves, update this pin and
  // the COMBINED_PINNED digests in the same change.
  const pr66 = '69bf6dd70d859ef8f3eaee78e7b0b0da3f344efe';
  const info = { ok: false, reason: '', tree: '', files: 0 };
  if (gitObjectType(pr66) !== 'commit') {
    info.reason = 'PR #66 commit ' + pr66 + ' is not present in this checkout';
    return info;
  }
  const head = gitRevParse('HEAD');
  if (!head) { info.reason = 'HEAD is not a commit'; return info; }

  // Reproduce the CI checkout shape: on pull_request events the checkout is a
  // merge commit (main x PR #65) with two parents; locally it is usually the
  // PR head itself. Either way `git merge-tree HEAD <pr66>` computes the three-
  // way merge of THIS checkout with the PR #66 head. Nothing is written to any
  // ref: the result is only a tree object plus a temp directory.
  const treeOrFail = spawnSync('git', ['-C', REPO, 'merge-tree', '--write-tree', head, pr66], { encoding: 'utf8', maxBuffer: 256 * 1024 * 1024 });
  const first = (treeOrFail.stdout || '').split('\n')[0].trim();
  let tree = '';
  if (/^[0-9a-f]{40}$/.test(first)) {
    tree = first;
  } else {
    info.reason = 'merge-tree failed: ' + ((treeOrFail.stderr || treeOrFail.stdout || '').slice(0, 300));
    return info;
  }
  // Extract the tree via git archive (no working tree / index of the repo is touched).
  fs.rmSync(tmpDir, { recursive: true, force: true });
  fs.mkdirSync(tmpDir, { recursive: true });
  const archive = spawnSync('git', ['-C', REPO, 'archive', '--format=tar', tree], { maxBuffer: 512 * 1024 * 1024 });
  if (archive.status !== 0) { info.reason = 'git archive failed'; return info; }
  const untar = spawnSync('tar', ['-x', '-C', tmpDir], { input: archive.stdout });
  if (untar.status !== 0) { info.reason = 'tar extract failed'; return info; }

  // Resolve the src/helpers.php conflict using both PR sides.
  const helpers = path.join(tmpDir, 'src', 'helpers.php');
  if (fs.existsSync(helpers)) {
    const raw = fs.readFileSync(helpers, 'utf8');
    if (hasConflictMarkers(raw)) {
      const resolved = resolveCombinedHelpers(raw);
      if (resolved === null) {
        info.reason = 'unexpected src/helpers.php conflict shape (resolver would not preserve both PR sides)';
        return info;
      }
      fs.writeFileSync(helpers, resolved);
    }
  }
  // deploy/deploy.sh + deploy/deploy_pull.php are not part of release artifacts
  // (Artifact::INCLUDED_DIRS excludes deploy/); keep PR #66's versions for the tree.
  for (const rel of ['deploy/deploy.sh', 'deploy/deploy_pull.php']) {
    const file = path.join(tmpDir, rel);
    if (fs.existsSync(file) && hasConflictMarkers(fs.readFileSync(file, 'utf8'))) {
      const theirs = gitShow(pr66 + ':' + rel);
      if (theirs !== null) fs.writeFileSync(file, theirs);
    }
  }
  // No conflict markers may remain anywhere in the combined tree. The check is
  // line-anchored because the test tooling's own source contains the marker
  // patterns as strings.
  const leftovers = listFilesRecursive(tmpDir).filter((rel) => {
    try { return hasConflictMarkers(fs.readFileSync(path.join(tmpDir, rel), 'utf8')); } catch (e) { return false; }
  });
  if (leftovers.length) { info.reason = 'conflict markers left in: ' + leftovers.join(', '); return info; }

  info.ok = true;
  info.tree = tree;
  info.files = listFilesRecursive(tmpDir).length;
  return info;
}

// ---------------------------------------------------------------------------
// Test scenarios
// ---------------------------------------------------------------------------

async function testInitBarrierFirst(registry) {
  console.log('\n[test] init: refusal without drain, barrier before any legacy move, legacy preservation');
  const root = createLegacySite({ withWellKnown: true });
  const before = fs.readFileSync(path.join(root, 'app', 'config', 'config.local.php'), 'utf8');

  // 1) init without the drain confirmation is refused and touches nothing.
  const refused = cli(['init', '--root=' + root, '--json']);
  check('init without --legacy-drained-confirmed refused', refused.code !== 0 && refused.json && refused.json.result === 'failed', refused.stdout + refused.stderr);
  check('refused init created no state/releases', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'releases')));
  check('refused init left legacy index.php intact', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint'));

  const noNote = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--json']);
  check('drain confirmation without --drain-note refused', noNote.code !== 0 && /drain-note/i.test(noNote.stdout + noNote.stderr), noNote.stdout + noNote.stderr);

  const riskWithoutNote = cli(['init', '--root=' + root, '--legacy-drain-risk-accepted', '--json']);
  check('risk acceptance without note refused before state creation', riskWithoutNote.code !== 0 && /drain-note/i.test(riskWithoutNote.stdout) && !fs.existsSync(path.join(root, 'state')), riskWithoutNote.stdout);
  const falseRisk = cli(['init', '--root=' + root, '--legacy-drain-risk-accepted=false', '--drain-note=no', '--json']);
  check('risk flag with value false is rejected', falseRisk.code !== 0 && !fs.existsSync(path.join(root, 'state')), falseRisk.stdout);
  const blankRisk = cli(['init', '--root=' + root, '--legacy-drain-risk-accepted', '--drain-note=   ', '--json']);
  check('whitespace-only risk note rejected', blankRisk.code !== 0 && !fs.existsSync(path.join(root, 'state')), blankRisk.stdout);
  const bothModes = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--legacy-drain-risk-accepted', '--drain-note=conflicting', '--json']);
  check('conflicting drain modes refused before state creation', bothModes.code !== 0 && /not both/i.test(bothModes.stdout) && !fs.existsSync(path.join(root, 'state')), bothModes.stdout);
  const riskRoot = createLegacySite({ withWellKnown: true });
  const riskFailed = cli(['init', '--root=' + riskRoot, '--legacy-drain-risk-accepted', '--drain-note=operator accepts unverified legacy workers', '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1', GISOO_RELEASE_FAILPOINT: 'fail_barrier_probe',
  });
  const riskFailedState = readState(riskRoot);
  check('risk mode preserves fail-closed barrier and records no drain proof', riskFailed.code !== 0 && riskFailedState.status === 'failed' && riskFailedState.init.drain_confirmed === false && riskFailedState.init.drain_risk_accepted === true && fs.existsSync(path.join(riskRoot, 'app', 'config', 'config.local.php')), riskFailed.stdout + JSON.stringify(riskFailedState.init));
  const riskResume = cli(['init', '--root=' + riskRoot, '--legacy-drain-risk-accepted', '--drain-note=operator accepts risk on resume', '--json']);
  const riskState = readState(riskRoot);
  check('risk mode resumes closed without claiming drain was verified', riskResume.code === 0 && riskState.status === 'closed' && riskState.init.complete === true && riskState.init.drain_confirmed === false && riskState.init.drain_risk_accepted === true, riskResume.stdout + JSON.stringify(riskState.init));

  const caps = cli(['capabilities', '--root=' + root, '--json']);
  check('capabilities ok including child PHP ping', caps.code === 0 && caps.json && caps.json.result === 'ok' && caps.json.child_php && caps.json.child_php.ok === true, caps.stdout + caps.stderr);

  // 2) Barrier probe failure blocks before any legacy file is moved.
  const failedProbe = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=probe fail test', '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_FAILPOINT: 'fail_barrier_probe',
  });
  check('init fails when barrier probe fails', failedProbe.code !== 0 && failedProbe.json && failedProbe.json.result === 'failed', failedProbe.stdout + failedProbe.stderr);
  let state = readState(root);
  check('failed barrier probe leaves site closed/failed (never active)', state.status === 'failed' && state.active_sha === null, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('failed barrier probe did NOT move legacy config', fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')) && !fs.existsSync(path.join(root, 'shared', 'config.local.php')));
  check('failed barrier probe did NOT move uploads', fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')) && !fs.existsSync(path.join(root, 'shared', 'uploads', 'real-upload.txt')));
  check('failed barrier probe did NOT touch legacy assets', fs.existsSync(path.join(root, 'public_html', 'assets', 'legacy.css')));
  check('failed barrier probe: legacy index.php is preserved in backup before the gate replaced it', fs.existsSync(path.join(root, 'backup')) && fs.readdirSync(path.join(root, 'backup')).some((d) => {
    const b = path.join(root, 'backup', d, 'index.php');
    return fs.existsSync(b) && fs.readFileSync(b, 'utf8').includes('legacy entrypoint');
  }));
  const closedSite = httpRequest(path.join(root, 'public_html'), '/');
  check('failed barrier probe still fails closed (gate 503)', closedSite.status === 503 && closedSite.text.includes('فروشگاه موقتاً در دسترس نیست'), 'status=' + closedSite.status);

  // 3) Resume init after the failure: the state exists, drain confirmation is required again.
  const notConfirmed = cli(['init', '--root=' + root, '--json']);
  check('resume of incomplete init without confirmation refused', notConfirmed.code !== 0 && /legacy-drained-confirmed/.test(notConfirmed.stdout), notConfirmed.stdout);
  // A deploy/activate/prepare must not run on incomplete init.
  const depIncomplete = cli(['deploy', '--sha=' + makeSha('INITX'), '--root=' + root, '--json']);
  check('deploy refused while init incomplete', depIncomplete.code !== 0 && /init is incomplete/i.test(depIncomplete.stdout), depIncomplete.stdout);

  const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resumed after probe failure', '--json']);
  check('init resumes and succeeds after barrier probe failure', resumed.code === 0 && resumed.json && resumed.json.result === 'initialized' && resumed.json.resumed === true, resumed.stdout + resumed.stderr);

  state = readState(root);
  check('init completes with status closed and init.complete', state.status === 'closed' && state.init && state.init.complete === true, JSON.stringify({ s: state.status, i: state.init && state.init.complete }));
  check('gate installed in public_html/index.php', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE'));
  check('gate .htaccess installed with marker', fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('GISOO_RELEASE_GATE_HTACCESS'));
  const sharedConfig = path.join(root, 'shared', 'config.local.php');
  check('legacy config.local.php copied to shared/ with same content', fs.existsSync(sharedConfig) && fs.readFileSync(sharedConfig, 'utf8') === before);
  check('legacy config.local.php removed from app/ only after completion', !fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')));
  check('legacy upload moved to shared/uploads', fs.existsSync(path.join(root, 'shared', 'uploads', 'real-upload.txt')));
  check('legacy upload removed from public_html/uploads', !fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
  check('legacy web root backed up in backup/', fs.existsSync(path.join(root, 'backup')) && fs.readdirSync(path.join(root, 'backup')).some((d) => d.startsWith('legacy-public_html-')));
  check('ACME .well-known preserved in web root', fs.existsSync(path.join(root, 'public_html', '.well-known', 'acme-challenge', 'token.txt')));
  const webroot = fs.readdirSync(path.join(root, 'public_html')).sort();
  check('web root contains gate files (+ preserved .well-known)', JSON.stringify(webroot) === JSON.stringify(['.htaccess', '.well-known', 'index.php']), JSON.stringify(webroot));

  const secondInit = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=again', '--json']);
  check('second init refused after completion', secondInit.code !== 0, secondInit.stdout);

  const docroot = path.join(root, 'public_html');
  const r1 = httpRequest(docroot, '/');
  check('closed site returns 503', r1.status === 503, 'status=' + r1.status);
  const st = httpRequest(docroot, '/deploy-status.json');
  const stJson = JSON.parse(st.text);
  check('status.json honest when closed', st.status === 200 && stJson.status === 'closed' && stJson.active_sha === null && stJson.serving === false && stJson.health_ok === false, st.text);
  check('status.json has no secrets/paths', !/SECRET|shared\/|releases\/|\/home\//.test(st.text), st.text);
  const shared = httpRequest(docroot, '/uploads/real-upload.txt');
  check('closed site does not serve uploads', shared.status === 503, 'status=' + shared.status);
  check('init response reports backup path', typeof resumed.json.legacy_backup === 'string' && resumed.json.legacy_backup.includes('legacy-public_html-'));
  return { root, docroot };
}

async function testInitInterruptions(registry) {
  console.log('\n[test] init: interruption at every stage resumes safely (no legacy file lost, site stays closed)');

  // --- Interruption right after the barrier, before config migration ---
  {
    const root = createLegacySite();
    const configBefore = fs.readFileSync(path.join(root, 'app', 'config', 'config.local.php'), 'utf8');
    const crashed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=crash after barrier', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'crash_during_init',
    });
    check('init crash after barrier exits abnormally', crashed.code === 87, 'code=' + crashed.code + ' ' + crashed.stderr);
    let state = readState(root);
    check('state stuck initializing after crash', state.status === 'initializing', state.status);
    const statusCli = cli(['status', '--root=' + root, '--json']);
    check('status CLI reports interrupted + lock free for crashed init', statusCli.json && statusCli.json.status === 'interrupted' && statusCli.json.lock_held === false, statusCli.stdout);
    const sj = JSON.parse(httpRequest(path.join(root, 'public_html'), '/deploy-status.json').text);
    check('gate reports initializing/interrupted honestly (503, not serving)', sj.status === 'interrupted' && sj.serving === false && sj.active_sha === null, JSON.stringify(sj));
    check('gate already blocks requests after crash (503)', httpRequest(path.join(root, 'public_html'), '/').status === 503);
    check('legacy config not yet moved after crash before config stage', fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')));
    check('legacy backup holds original index.php', fs.existsSync(path.join(root, 'backup')) && fs.readdirSync(path.join(root, 'backup')).some((d) => fs.existsSync(path.join(root, 'backup', d, 'index.php'))));
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resume after crash', '--json']);
    check('init resumes to completion after barrier crash', resumed.code === 0 && resumed.json.result === 'initialized' && resumed.json.resumed === true, resumed.stdout + resumed.stderr);
    state = readState(root);
    check('resumed init completed closed', state.status === 'closed' && state.init.complete === true);
    check('resumed init migrated config exactly', fs.readFileSync(path.join(root, 'shared', 'config.local.php'), 'utf8') === configBefore);
    check('resumed init migrated uploads', fs.existsSync(path.join(root, 'shared', 'uploads', 'real-upload.txt')));
  }

  // --- Interruption after config, before uploads moved ---
  {
    const root = createLegacySite();
    const failed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=after config', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'init_after_config',
    });
    check('init failure after config stage', failed.code !== 0 && failed.json && failed.json.result === 'failed', failed.stdout);
    let state = readState(root);
    check('state failed after config-stage failure (site closed)', state.status === 'failed' && state.stage === 'init_config' || state.status === 'failed', JSON.stringify({ s: state.status, st: state.stage }));
    check('config already in shared, legacy copy still present until completion', fs.existsSync(path.join(root, 'shared', 'config.local.php')) && fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')));
    check('uploads not moved yet', fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resume after config', '--json']);
    check('init resumes after config-stage failure', resumed.code === 0, resumed.stdout + resumed.stderr);
    state = readState(root);
    check('resumed init complete', state.init.complete === true && state.status === 'closed');
    check('legacy config removed after resumed completion', !fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')));
    check('uploads migrated on resume', fs.existsSync(path.join(root, 'shared', 'uploads', 'real-upload.txt')) && !fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
  }

  // --- Interruption during uploads ---
  {
    const root = createLegacySite();
    fs.writeFileSync(path.join(root, 'public_html', 'uploads', 'second.txt'), 'second-upload');
    const failed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=uploads', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'init_after_uploads',
    });
    check('init failure after uploads stage', failed.code !== 0, failed.stdout);
    check('uploads fully migrated before the failure point', fs.existsSync(path.join(root, 'shared', 'uploads', 'real-upload.txt')) && fs.existsSync(path.join(root, 'shared', 'uploads', 'second.txt')));
    check('legacy web root still has uploads dir at this point (only emptied)', fs.existsSync(path.join(root, 'public_html', 'index.php')) && fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE'));
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resume', '--json']);
    check('init resumes after uploads-stage failure', resumed.code === 0, resumed.stdout + resumed.stderr);
    check('no duplicate upload counts on resume (ids 1,2 present once)', JSON.stringify(fs.readdirSync(path.join(root, 'shared', 'uploads')).sort()) === JSON.stringify(['real-upload.txt', 'second.txt']), JSON.stringify(fs.readdirSync(path.join(root, 'shared', 'uploads'))));
  }

  // --- Interruption after legacy web-root snapshot/removal (late) ---
  {
    const root = createLegacySite();
    const crashed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=late crash', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'crash_during_init_late',
    });
    check('late init crash exits abnormally', crashed.code === 87, 'code=' + crashed.code);
    check('web root already reduced to gate files after late crash', JSON.stringify(fs.readdirSync(path.join(root, 'public_html')).sort()) === JSON.stringify(['.htaccess', 'index.php']), JSON.stringify(fs.readdirSync(path.join(root, 'public_html'))));
    check('backup holds the full original web root', fs.existsSync(path.join(root, 'backup')) && fs.readdirSync(path.join(root, 'backup')).some((d) => {
      const b = path.join(root, 'backup', d);
      return fs.existsSync(path.join(b, 'index.php')) && fs.existsSync(path.join(b, 'assets', 'legacy.css'));
    }));
    check('gate still serves the closed page after late crash', httpRequest(path.join(root, 'public_html'), '/').status === 503);
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resume late', '--json']);
    check('init completes after late crash', resumed.code === 0, resumed.stdout + resumed.stderr);
    const state = readState(root);
    check('late-resumed init complete and closed', state.init.complete === true && state.status === 'closed');
  }

  // --- recover on an interrupted init leaves the site closed and init resumable ---
  {
    const root = createLegacySite();
    const crashed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=crash for recover', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'crash_during_init',
    });
    check('init crash fixture for recover', crashed.code === 87);
    const rec = cli(['recover', '--root=' + root, '--json']);
    check('recover succeeds for an interrupted init', rec.code === 0 && rec.json.result === 'recovered', rec.stdout + rec.stderr);
    const state = readState(root);
    check('recover marks init failed/closed; never active', state.status === 'failed' && state.active_sha === null && state.init.complete === false, JSON.stringify({ s: state.status, a: state.active_sha }));
    check('recover keeps the gate barrier in place', httpRequest(path.join(root, 'public_html'), '/').status === 503);
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resume after recover', '--json']);
    check('init still resumable after recover', resumed.code === 0 && resumed.json.result === 'initialized', resumed.stdout + resumed.stderr);
  }
}

async function testWebServerProof(registry) {
  console.log('\n[test] init barrier proof through the real web server (unreachable, ignored .htaccess, no mod_rewrite, child overrides, crashes between gate writes)');

  // 1) Web server unreachable: init stops BEFORE touching anything.
  {
    const root = createLegacySite({ withWellKnown: true });
    const before = fs.readFileSync(path.join(root, 'app', 'config', 'config.local.php'), 'utf8');
    const res = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=unreachable web server', '--web-url=http://127.0.0.1:1', '--json']);
    check('init refused when the web server cannot be reached', res.code !== 0 && res.json && res.json.result === 'failed' && /web server/i.test(res.json.message || ''), res.stdout + res.stderr);
    check('unreachable web server: no state/releases/shared created', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'releases')) && !fs.existsSync(path.join(root, 'shared')));
    check('unreachable web server: legacy index.php/.htaccess untouched', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint') && fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('RewriteEngine On'));
    check('unreachable web server: legacy config and uploads untouched', fs.readFileSync(path.join(root, 'app', 'config', 'config.local.php'), 'utf8') === before && fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
  }

  // 2) Web server ignores .htaccess (AllowOverride None): REFUSED AT PREFLIGHT,
  //    before the state file, lock, barrier or any legacy file is touched.
  {
    const root = createLegacySite({ withWellKnown: true });
    const legacyHt = fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8');
    setWebMode('ignore-htaccess');
    try {
      const res = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=htaccess ignored', '--json']);
      check('init refused at preflight when the web server ignores .htaccess', res.code !== 0 && res.json && res.json.result === 'failed' && /htaccess_rewrite_applied_child/.test(res.json.message || ''), res.stdout + res.stderr);
      check('ignored .htaccess: refusal happened BEFORE any write (no state/releases/shared, no backup)', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'releases')) && !fs.existsSync(path.join(root, 'shared')) && !fs.existsSync(path.join(root, 'backup')), JSON.stringify(fs.readdirSync(root)));
      check('ignored .htaccess: legacy index.php/.htaccess/.config/uploads untouched', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint') && fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8') === legacyHt && fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')) && fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')) && fs.existsSync(path.join(root, 'public_html', 'assets', 'legacy.css')));
      check('ignored .htaccess: preflight probe files cleaned up (incl. .well-known)', !fs.readdirSync(path.join(root, 'public_html')).some((f) => f.includes('__gisoo')) && !fs.readdirSync(path.join(root, 'public_html', '.well-known')).some((f) => f.includes('__gisoo')), JSON.stringify(fs.readdirSync(path.join(root, 'public_html', '.well-known'))));
      check('ignored .htaccess: message names the failed .htaccess proof and AllowOverride/mod_rewrite', /AllowOverride/.test(res.json.message || '') && /mod_rewrite/.test(res.json.message || '') && /Nothing was changed/.test(res.json.message || ''), res.json && res.json.message);
    } finally {
      setWebMode('normal');
    }
    const retried = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=after fixing web server', '--json']);
    check('init succeeds once the web server applies .htaccess (no resume needed: nothing was written)', retried.code === 0 && retried.json && retried.json.result === 'initialized' && retried.json.resumed === false, retried.stdout + retried.stderr);
    const state = readState(root);
    check('init records passing barrier+gate proofs with instance binding', state.init && state.init.barrier_proof && state.init.barrier_proof.ok === true && state.init.gate_proof && state.init.gate_proof.ok === true && state.init.barrier_proof.checks.length >= 10 && state.init.barrier_proof.instance_id === state.instance_id && state.init.gate_proof.instance_id === state.instance_id, JSON.stringify({ b: state.init.barrier_proof && state.init.barrier_proof.ok, g: state.init.gate_proof && state.init.gate_proof.ok, inst: state.instance_id }));
    check('init proof checks include instance-bound maintenance + rewrite-to-gate checks', state.init.barrier_proof.checks.some((c) => c.check === 'home_returns_maintenance' && c.pass === true) && state.init.barrier_proof.checks.some((c) => c.check === 'existing_static_file_not_served_directly' && c.pass === true) && state.init.barrier_proof.checks.some((c) => c.check === 'direct_php_probe_not_executed' && c.pass === true), JSON.stringify(state.init.barrier_proof.checks.map((c) => c.check + ':' + c.pass)));
    check('init complete and closed', state.status === 'closed' && state.init.complete === true);
    const home = await webRequest(root, '/');
    check('closed gate response carries this node\'s X-Gisoo-Instance header', String(home.headers['x-gisoo-instance'] || '') === state.instance_id, 'header=' + home.headers['x-gisoo-instance']);
  }

  // 3) mod_rewrite unavailable: refused at preflight (nothing written). A
  //    resumed init whose barrier is already installed is also refused at
  //    preflight while mod_rewrite is missing, and succeeds when it is back.
  {
    const root = createLegacySite({ withWellKnown: true });
    setWebMode('no-rewrite');
    try {
      const res = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=no rewrite', '--json']);
      check('init refused at preflight when mod_rewrite is unavailable', res.code !== 0 && res.json && res.json.result === 'failed' && /htaccess_rewrite_applied_child/.test(res.json.message || ''), res.stdout + res.stderr);
      check('no mod_rewrite: refusal happened BEFORE any write (no state/releases/shared)', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'releases')) && !fs.existsSync(path.join(root, 'shared')));
      check('no mod_rewrite: legacy files untouched', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint') && fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')) && fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
    } finally {
      setWebMode('normal');
    }
    const ok = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=after enabling rewrite', '--json']);
    check('init completes once mod_rewrite is back', ok.code === 0 && ok.json && ok.json.result === 'initialized', ok.stdout + ok.stderr);

    // Resume path: barrier installed, then mod_rewrite disappears -> resume
    // init refuses at preflight (installed barrier 403, not the 503 proof).
    const root2 = createLegacySite({ withWellKnown: true });
    const crashed = cli(['init', '--root=' + root2, '--legacy-drained-confirmed', '--drain-note=crash after barrier', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'crash_after_gate_install',
    });
    check('crash before first proof exits abnormally (87) with the gate installed', crashed.code === 87 && fs.readFileSync(path.join(root2, 'public_html', '.htaccess'), 'utf8').includes('gisoo-gate-mode: gate') && fs.readFileSync(path.join(root2, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE'), 'code=' + crashed.code);
    setWebMode('no-rewrite');
    try {
      const res = cli(['init', '--root=' + root2, '--legacy-drained-confirmed', '--drain-note=resume without rewrite', '--json']);
      check('resumed init refused at preflight while mod_rewrite is missing (installed gate answers 403, not 503)', res.code !== 0 && res.json && res.json.result === 'failed' && /htaccess_rewrite_applied_root/.test(res.json.message || '') && /503/.test(res.json.message || ''), res.stdout + res.stderr);
      check('resumed refusal did not move any legacy file', fs.existsSync(path.join(root2, 'app', 'config', 'config.local.php')) && !fs.existsSync(path.join(root2, 'shared', 'config.local.php')) && fs.existsSync(path.join(root2, 'public_html', 'uploads', 'real-upload.txt')));
    } finally {
      setWebMode('normal');
    }
    const resumed = cli(['init', '--root=' + root2, '--legacy-drained-confirmed', '--drain-note=resume after rewrite back', '--json']);
    check('resumed init completes after mod_rewrite is back', resumed.code === 0 && resumed.json && resumed.json.result === 'initialized' && resumed.json.resumed === true, resumed.stdout + resumed.stderr);
  }

  // 4) Child .htaccess that disables rewriting: refused before anything is written.
  for (const [label, content] of [
    ['RewriteEngine Off', "RewriteEngine Off\n"],
    ['RewriteOptions IgnoreInherit', "RewriteEngine On\nRewriteOptions IgnoreInherit\n"],
  ]) {
    const root = createLegacySite();
    fs.mkdirSync(path.join(root, 'public_html', 'legacy-dir'), { recursive: true });
    fs.writeFileSync(path.join(root, 'public_html', 'legacy-dir', '.htaccess'), content);
    const res = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=child override', '--json']);
    check('init refused while a child .htaccess has ' + label + ' (nothing changed)', res.code !== 0 && res.json && res.json.result === 'failed' && /child \.htaccess/i.test(res.json.message || '') && /legacy-dir\/\.htaccess/.test(res.json.message || ''), res.stdout + res.stderr);
    check('child override (' + label + '): no state/releases/shared created and legacy intact', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'releases')) && fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint') && fs.existsSync(path.join(root, 'public_html', 'assets', 'legacy.css')));
    // Removing the offending file allows init to proceed (the legacy uploads/.htaccess that only denies PHP is fine).
    fs.unlinkSync(path.join(root, 'public_html', 'legacy-dir', '.htaccess'));
    const ok = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=after removing override', '--json']);
    check('init succeeds after the offending child .htaccess (' + label + ') is removed', ok.code === 0 && ok.json && ok.json.result === 'initialized', ok.stdout + ok.stderr);
  }
  {
    // A legacy uploads/.htaccess that only denies PHP and disables indexes is NOT refused.
    const root = createLegacySite();
    const res = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=legacy uploads htaccess', '--json']);
    check('init accepts the legacy uploads/.htaccess that only denies PHP execution', res.code === 0 && res.json && res.json.result === 'initialized', res.stdout + res.stderr);
  }

  // 5) Crash between the two installGate writes: the barrier keeps the site closed at the web-server level (no PHP runs), and resume completes.
  {
    const root = createLegacySite({ withWellKnown: true });
    const crashed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=crash after barrier htaccess', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'crash_after_barrier_htaccess',
    });
    check('crash after barrier .htaccess write exits abnormally (87)', crashed.code === 87, 'code=' + crashed.code + ' ' + crashed.stderr);
    check('after that crash: barrier .htaccess installed with mode marker', fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('gisoo-gate-mode: barrier'));
    check('after that crash: legacy index.php still in place (gate not yet written)', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint'));
    const after = await webRequest(root, '/');
    check('after that crash: barrier closes every URL at the web-server level (503, no PHP runs)', after.status === 503 && !after.text.includes('legacy entrypoint'), 'status=' + after.status);
    const legacyAsset = await webRequest(root, '/assets/legacy.css');
    check('after that crash: legacy asset not served (503, content not leaked)', legacyAsset.status === 503 && !legacyAsset.text.includes('legacy asset'), 'status=' + legacyAsset.status);
    const legacyIndex = await webRequest(root, '/index.php');
    check('after that crash: legacy index.php not executed (web-server 503)', legacyIndex.status === 503, 'status=' + legacyIndex.status);
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resume after barrier write crash', '--json']);
    check('init resumes after crash between gate writes', resumed.code === 0 && resumed.json && resumed.json.result === 'initialized' && resumed.json.resumed === true, resumed.stdout + resumed.stderr);
    const state = readState(root);
    check('resumed after gate-write crash: complete, closed, gate rules active', state.status === 'closed' && state.init.complete === true && fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('gisoo-gate-mode: gate'));
  }
  {
    const root = createLegacySite({ withWellKnown: true });
    const crashed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=crash between gate writes', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'crash_between_gate_writes',
    });
    check('crash between gate writes exits abnormally (87)', crashed.code === 87, 'code=' + crashed.code + ' ' + crashed.stderr);
    check('after crash between writes: barrier .htaccess + gate index.php installed', fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('gisoo-gate-mode: barrier') && fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE'));
    const closed = await webRequest(root, '/');
    check('after crash between writes: site still fails closed (503 via web server)', closed.status === 503 && !closed.text.includes('legacy entrypoint'), 'status=' + closed.status);
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resume after between-writes crash', '--json']);
    check('init resumes after crash between the two gate writes', resumed.code === 0 && resumed.json && resumed.json.result === 'initialized' && resumed.json.resumed === true, resumed.stdout + resumed.stderr);
    const state = readState(root);
    check('resumed: complete, closed, gate .htaccess applied', state.status === 'closed' && state.init.complete === true && fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('gisoo-gate-mode: gate'));
  }
}

async function testEndpointBindingAndPreflight(registry) {
  console.log('\n[test] round 4: endpoint binding (wrong endpoint, second node), preflight .htaccess proof, execution blockers, crash before first proof');

  // 1) Wrong endpoint: --web-url points at a DIFFERENT node's public_html
  //    (another site on the same web server). Its responses look plausible
  //    (legacy site answers 200 on /), but it cannot serve THIS node's nonce.
  {
    const rootA = createLegacySite({ withWellKnown: true });
    const rootB = createLegacySite({ withWellKnown: true });
    const legacyABefore = fs.readFileSync(path.join(rootA, 'public_html', 'index.php'), 'utf8');
    await withWebRootOverride(rootB, () => {
      const res = cli(['init', '--root=' + rootA, '--legacy-drained-confirmed', '--drain-note=wrong endpoint node B', '--json']);
      check('wrong endpoint (another node\'s public_html): init REFUSED at preflight', res.code !== 0 && res.json && res.json.result === 'failed' && /endpoint_serves_this_public_html/.test(res.json.message || ''), res.stdout + res.stderr);
      check('wrong endpoint: nothing was written or changed on node A', !fs.existsSync(path.join(rootA, 'state')) && !fs.existsSync(path.join(rootA, 'releases')) && !fs.existsSync(path.join(rootA, 'shared')) && fs.readFileSync(path.join(rootA, 'public_html', 'index.php'), 'utf8') === legacyABefore && fs.existsSync(path.join(rootA, 'public_html', 'uploads', 'real-upload.txt')));
      check('wrong endpoint: node B untouched too', !fs.existsSync(path.join(rootB, 'state')) && fs.readFileSync(path.join(rootB, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint'));
      check('wrong endpoint: message names the endpoint-binding check and how to fix', /endpoint_serves_this_public_html/.test(res.json.message || '') && /--web-url|GISOO_WEB_URL|AllowOverride/.test(res.json.message || ''), res.json && res.json.message);
    });
    // Sanity: the same node A initializes fine when the web root is correct.
    const ok = cli(['init', '--root=' + rootA, '--legacy-drained-confirmed', '--drain-note=correct endpoint', '--json']);
    check('wrong endpoint recovered: init succeeds with the right web root', ok.code === 0 && ok.json && ok.json.result === 'initialized', ok.stdout + ok.stderr);
  }

  // 2) Multi-node: node A is already an initialized closed gate; a fresh init
  //    on node B pointed at node A's web root must be refused: node A's gate
  //    answers 503 with A's instance header, never B's nonce token.
  {
    const rootA = createLegacySite({ withWellKnown: true });
    const initA = cli(['init', '--root=' + rootA, '--legacy-drained-confirmed', '--drain-note=node A', '--json']);
    check('multi-node: node A initialized', initA.code === 0 && initA.json && initA.json.result === 'initialized', initA.stdout + initA.stderr);
    const stateA = readState(rootA);
    const rootB = createLegacySite({ withWellKnown: true });
    await withWebRootOverride(rootA, () => {
      const res = cli(['init', '--root=' + rootB, '--legacy-drained-confirmed', '--drain-note=node B pointed at node A', '--json']);
      check('multi-node: init on B refused when the endpoint is node A\'s gate', res.code !== 0 && res.json && res.json.result === 'failed' && /endpoint_serves_this_public_html/.test(res.json.message || ''), res.stdout + res.stderr);
      check('multi-node: node B untouched (no state/releases/shared)', !fs.existsSync(path.join(rootB, 'state')) && !fs.existsSync(path.join(rootB, 'releases')) && !fs.existsSync(path.join(rootB, 'shared')) && fs.readFileSync(path.join(rootB, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint'));
      check('multi-node: node A state unchanged (still closed, same instance id)', (() => { const s = readState(rootA); return s.instance_id === stateA.instance_id && s.status === 'closed' && s.init.complete === true; })());
    });
    // Node B initializes against its own web root afterwards, with a DIFFERENT instance id.
    const initB = cli(['init', '--root=' + rootB, '--legacy-drained-confirmed', '--drain-note=node B own root', '--json']);
    check('multi-node: node B initialized against its own web root', initB.code === 0 && initB.json && initB.json.result === 'initialized', initB.stdout + initB.stderr);
    const stateB = readState(rootB);
    check('multi-node: A and B have distinct instance ids', stateA.instance_id !== stateB.instance_id && /^[0-9a-f]{32}$/.test(stateA.instance_id) && /^[0-9a-f]{32}$/.test(stateB.instance_id), stateA.instance_id + ' vs ' + stateB.instance_id);
    const homeB = await webRequest(rootB, '/');
    check('multi-node: B gate answers with B\'s instance id, not A\'s', String(homeB.headers['x-gisoo-instance'] || '') === stateB.instance_id && stateB.instance_id !== stateA.instance_id, 'b=' + homeB.headers['x-gisoo-instance']);
    const homeA = await webRequest(rootA, '/');
    check('multi-node: A gate answers with A\'s instance id, not B\'s', String(homeA.headers['x-gisoo-instance'] || '') === stateA.instance_id && stateA.instance_id !== stateB.instance_id, 'a=' + homeA.headers['x-gisoo-instance']);
  }

  // 3) Generic wrong endpoint: an HTTP server that returns 200 HTML for every
  //    path (catch-all placeholder page) must not pass the endpoint binding.
  {
    const root = createLegacySite({ withWellKnown: true });
    const fake = http.createServer((req, res) => {
      res.writeHead(200, { 'content-type': 'text/html' });
      res.end('<!DOCTYPE html><title>Welcome to nginx!</title><h1>It works</h1>');
    });
    await new Promise((resolve) => fake.listen(0, '127.0.0.1', resolve));
    const port = fake.address().port;
    try {
      const res = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=generic endpoint', '--web-url=http://127.0.0.1:' + port, '--json']);
      check('generic catch-all web endpoint (200 HTML everywhere): init REFUSED', res.code !== 0 && res.json && res.json.result === 'failed' && /endpoint_serves_this_public_html/.test(res.json.message || ''), res.stdout + res.stderr);
      check('generic endpoint: nothing written', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'releases')) && !fs.existsSync(path.join(root, 'shared')) && fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
    } finally {
      await new Promise((resolve) => fake.close(resolve));
    }
  }

  // 4) Execution blocker: legacy root .htaccess exists but has NO rewrite rule.
  //    Root .htaccess evaluation cannot be proven before the first write
  //    without modifying a legacy file -> init refuses explicitly.
  {
    const root = createLegacySite({ withWellKnown: true });
    fs.writeFileSync(path.join(root, 'public_html', '.htaccess'), 'Options -Indexes\n');
    const res = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=no rewrite rule in legacy htaccess', '--json']);
    check('legacy root .htaccess without RewriteRule: init REFUSED as execution blocker', res.code !== 0 && res.json && res.json.result === 'failed' && /htaccess_rewrite_applied_root/.test(res.json.message || '') && /execution|before the first write|cannot be proven/i.test(res.json.message || ''), res.stdout + res.stderr);
    check('legacy root .htaccess blocker: nothing written, files untouched', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'releases')) && !fs.existsSync(path.join(root, 'shared')) && fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8') === 'Options -Indexes\n' && fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint'));
    check('legacy root .htaccess blocker: message tells the operator what to restore', /RewriteRule/.test(res.json.message || '') && /public\/\.htaccess|legacy web root/i.test(res.json.message || ''), res.json && res.json.message);
    // No root .htaccess at all is the same blocker.
    fs.unlinkSync(path.join(root, 'public_html', '.htaccess'));
    const res2 = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=no legacy htaccess', '--json']);
    check('missing legacy root .htaccess: init REFUSED as execution blocker', res2.code !== 0 && res2.json && res2.json.result === 'failed' && /htaccess_rewrite_applied_root/.test(res2.json.message || '') && /does not exist/.test(res2.json.message || ''), res2.stdout + res2.stderr);
    check('missing legacy root .htaccess: nothing written', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'public_html', '.htaccess')));
  }

  // 5) Crash BEFORE the first proof (right after the barrier+gate are written):
  //    the site is already closed through the web server because the preflight
  //    proved .htaccess works; resume completes.
  {
    const root = createLegacySite({ withWellKnown: true });
    const crashed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=crash right after gate install', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'crash_after_gate_install',
    });
    check('crash before the first proof exits abnormally (87)', crashed.code === 87, 'code=' + crashed.code + ' ' + crashed.stderr);
    const state = readState(root);
    check('crash before first proof: barrier/gate installed, init incomplete, proof not yet recorded', state.status === 'initializing' && state.init.complete === false && !state.init.barrier_proof && fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('gisoo-gate-mode: gate') && fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE'));
    const home = await webRequest(root, '/');
    check('crash before first proof: site already closed through the web server (503 + instance header)', home.status === 503 && String(home.headers['x-gisoo-instance'] || '') === state.instance_id && home.text.includes('فروشگاه موقتاً در دسترس نیست'), 'status=' + home.status + ' inst=' + home.headers['x-gisoo-instance']);
    const legacyAsset = await webRequest(root, '/assets/legacy.css');
    check('crash before first proof: legacy asset not served, rewritten to gate', legacyAsset.status === 503 && !legacyAsset.text.includes('legacy asset'), 'status=' + legacyAsset.status);
    check('crash before first proof: no legacy config/upload moved', fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')) && fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=resume after crash before proof', '--json']);
    check('resume after crash before first proof completes', resumed.code === 0 && resumed.json && resumed.json.result === 'initialized' && resumed.json.resumed === true, resumed.stdout + resumed.stderr);
    const state2 = readState(root);
    check('resumed: proofs recorded, complete, closed, same instance id', state2.status === 'closed' && state2.init.complete === true && state2.init.barrier_proof.ok === true && state2.init.gate_proof.ok === true && state2.instance_id === state.instance_id);
  }

  // 6) Crash DURING the preflight (before any state/lock write): probe files
  //    stay behind, legacy is untouched; the next init cleans them up and succeeds.
  {
    const root = createLegacySite({ withWellKnown: true });
    const crashed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=crash during preflight', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: 'crash_during_preflight',
    });
    check('crash during preflight exits abnormally (87)', crashed.code === 87, 'code=' + crashed.code + ' ' + crashed.stderr);
    check('crash during preflight: no state/releases/shared/backup created', !fs.existsSync(path.join(root, 'state')) && !fs.existsSync(path.join(root, 'releases')) && !fs.existsSync(path.join(root, 'shared')) && !fs.existsSync(path.join(root, 'backup')));
    check('crash during preflight: legacy index.php/.htaccess/config/uploads untouched', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('legacy entrypoint') && fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('RewriteRule') && fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')) && fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
    const leftovers = fs.readdirSync(path.join(root, 'public_html', '.well-known')).filter((f) => f.startsWith('__gisoo-pre-'));
    check('crash during preflight: only an inert __gisoo-pre-* probe dir is left behind', leftovers.length === 1, JSON.stringify(leftovers));
    const resumed = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=after preflight crash', '--json']);
    check('next init after preflight crash succeeds', resumed.code === 0 && resumed.json && resumed.json.result === 'initialized', resumed.stdout + resumed.stderr);
    check('stale preflight probe dir cleaned up', !fs.readdirSync(path.join(root, 'public_html', '.well-known')).some((f) => f.startsWith('__gisoo-pre-')), JSON.stringify(fs.readdirSync(path.join(root, 'public_html', '.well-known'))));
    check('final web root is exactly the gate files + .well-known', JSON.stringify(fs.readdirSync(path.join(root, 'public_html')).sort()) === JSON.stringify(['.htaccess', '.well-known', 'index.php']), JSON.stringify(fs.readdirSync(path.join(root, 'public_html'))));
  }

  // 7) Post-install proof is positively bound: if the gate stopped emitting
  //    this node's instance header (e.g. state file swapped/tampered), the
  //    proof must fail and no legacy file may move.
  {
    const root = createLegacySite({ withWellKnown: true });
    const stateFile = path.join(root, 'state', 'state.json');
    // Run init with a hold at init_barrier_verify so we can strip instance_id
    // from the gate's view (rename state file away) while the proof runs.
    const run = cliAsync(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=bound proof tamper', '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_TEST_HOLD_STAGE: 'init_barrier_verify',
      GISOO_RELEASE_TEST_HOLD_MS: '4000',
    });
    // Wait until the init process is holding at init_barrier_verify (gate
    // installed, proof about to run), then swap the instance id in the state
    // file: the gate answers with the new id while release.php still expects
    // the old one in memory -> the proof must fail.
    const waitStart = Date.now();
    while (Date.now() - waitStart < 30000) {
      try {
        if (readState(root).stage === 'init_barrier_verify') break;
      } catch (e) { /* state not readable yet */ }
      await sleep(100);
    }
    const tampered = readState(root);
    tampered.instance_id = 'f'.repeat(32);
    fs.writeFileSync(stateFile, JSON.stringify(tampered, null, 2));
    const result = await run;
    check('tampered instance id during proof: init FAILS (proof not bound to this node\'s gate)', result.code !== 0 && result.json && result.json.result === 'failed' && /Barrier verification through the web server failed/.test(result.json.message || '') && /instance_bound=false/.test(result.json.message || ''), result.stdout + result.stderr);
    check('tampered instance id: failing check is a gate-signed one (maintenance or status JSON)', /home_returns_maintenance|index_php_returns_maintenance|dynamic_route_rewritten_to_gate|status_json_honest|existing_static_file_not_served_directly/.test(result.json.message || ''), result.json && result.json.message);
    check('tampered instance id: no legacy file moved and site stays closed (503 via gate)', fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')) && fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')) && (await webRequest(root, '/')).status === 503);
  }
}

async function testSuccessfulDeploy(registry, site) {
  console.log('\n[test] successful deploy (SHA-pinned, provenance, health gate, uploads/config preserved)');
  const { root, docroot } = site;
  const shaA = makeSha('A');
  const artA = registerArtifact(registry, shaA, { mutate: releaseMarker('A') });

  const res = cli(['deploy', '--sha=' + shaA, '--artifact=' + artA.file, '--root=' + root, '--json']);
  check('deploy A succeeds', res.code === 0 && res.json && res.json.result === 'deployed' && res.json.sha === shaA, res.stdout + res.stderr);
  const state = readState(root);
  check('state active with SHA A', state.status === 'active' && state.active_sha === shaA, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('deploy response includes verified provenance', res.json && res.json.provenance && res.json.provenance.commit_sha === shaA && res.json.provenance.tree_sha === artA.rootTreeSha && res.json.provenance.source === 'github-api-commit-tree', JSON.stringify(res.json && res.json.provenance));
  check('deploy response includes passing health record (app+DB+SHA)', res.json && res.json.health && res.json.health.ok === true && res.json.health.sha === shaA && res.json.health.http_code === 200 && res.json.health.has_html === true && res.json.health.has_sha_assets === true && res.json.health.config_source_ok === true && res.json.health.db_connected === true && res.json.health.db_query_ok === true && res.json.health.db_tables_ok === true, JSON.stringify(res.json && res.json.health));
  check('state stores the health record for the active SHA', state.health && state.health.ok === true && state.health.sha === shaA, JSON.stringify(state.health));

  check('release manifest exists with provenance', fs.existsSync(path.join(root, 'releases', shaA, 'release.json')));
  const manifest = readJson(path.join(root, 'releases', shaA, 'release.json'));
  check('manifest provenance records commit+tree+archive sha256', manifest.provenance && manifest.provenance.commit_sha === shaA && manifest.provenance.tree_sha === artA.rootTreeSha && /^[0-9a-f]{64}$/.test(manifest.provenance.archive_sha256 || ''), JSON.stringify(manifest.provenance));
  check('release excludes config.local.php', !fs.existsSync(path.join(root, 'releases', shaA, 'config', 'config.local.php')));
  check('release excludes public/uploads', !fs.existsSync(path.join(root, 'releases', shaA, 'public', 'uploads')));
  check('release excludes deploy tooling/tests', !fs.existsSync(path.join(root, 'releases', shaA, 'deploy')));
  check('shared config untouched', fs.readFileSync(path.join(root, 'shared', 'config.local.php'), 'utf8').includes('SECRET_TOKEN_SHOULD_NOT_LEAK'));
  check('shared upload untouched', fs.existsSync(path.join(root, 'shared', 'uploads', 'real-upload.txt')));

  const home = httpRequest(docroot, '/');
  check('home 200 after deploy', home.status === 200, 'status=' + home.status);
  check('home rendered from release A', home.text.includes('GISOO-TEST-RELEASE:A') && !home.text.includes('GISOO-TEST-RELEASE:B'));
  check('home assets pinned to SHA A', home.text.includes('/assets/' + shaA + '/css/style.css'), (home.text.match(/\/assets\/[^"']+/g) || []).slice(0, 3).join(', '));
  check('home does not contain secrets from config', !home.text.includes('SECRET_TOKEN_SHOULD_NOT_LEAK'));

  const status = httpRequest(docroot, '/deploy-status.json');
  const sj = JSON.parse(status.text);
  check('status.json reports active SHA A + serving + health_ok', sj.status === 'active' && sj.active_sha === shaA && sj.serving === true && sj.health_ok === true, status.text);
  check('status.json content-type json and no-store', (headerValue(status, 'content-type') || '').includes('application/json') && (headerValue(status, 'cache-control') || '').includes('no-store'));
  const postStatus = httpRequest(docroot, '/deploy-status.json', { method: 'POST' });
  check('deploy-status rejects POST with 405', postStatus.status === 405, 'status=' + postStatus.status);

  const css = httpRequest(docroot, '/assets/' + shaA + '/css/style.css');
  check('pinned css served 200 with release content', css.status === 200 && css.text.includes('GISOO-TEST-RELEASE:A') && (headerValue(css, 'content-type') || '').includes('text/css'));
  const cssHead = httpRequest(docroot, '/assets/' + shaA + '/css/style.css', { method: 'HEAD' });
  check('HEAD on static returns 200 empty body', cssHead.status === 200 && cssHead.text === '', 'status=' + cssHead.status + ' bodyLen=' + cssHead.text.length);
  const icon = httpRequest(docroot, '/assets/' + shaA + '/img/favicon.svg');
  check('pinned svg served 200', icon.status === 200 && (headerValue(icon, 'content-type') || '').includes('image/svg+xml'));
  const traversal = httpRequest(docroot, '/assets/' + shaA + '/..%2f..%2fconfig/config.example.php');
  check('traversal in assets rejected', traversal.status === 404, 'status=' + traversal.status);
  const badAsset = httpRequest(docroot, '/assets/' + shaA + '/does-not-exist.css');
  check('missing asset 404', badAsset.status === 404, 'status=' + badAsset.status);
  const upload = httpRequest(docroot, '/uploads/real-upload.txt');
  check('upload served from shared/uploads while active', upload.status === 200 && upload.text.includes('user-upload-content-KEEP'), 'status=' + upload.status);
  const uploadPhp = httpRequest(docroot, '/uploads/evil.php');
  check('upload .php path not served', uploadPhp.status === 404, 'status=' + uploadPhp.status);
  const uploadHtaccess = httpRequest(docroot, '/uploads/.htaccess');
  check('upload dotfile not served', uploadHtaccess.status === 404, 'status=' + uploadHtaccess.status);
  fs.writeFileSync(path.join(root, 'shared', 'uploads', 'real-upload.php'), '<?php echo 1;');
  const uploadPhp2 = httpRequest(docroot, '/uploads/real-upload.php');
  check('real .php file in uploads is not served by gate', uploadPhp2.status === 404, 'status=' + uploadPhp2.status);
  fs.unlinkSync(path.join(root, 'shared', 'uploads', 'real-upload.php'));

  const cat = httpRequest(docroot, '/category/perfume');
  check('dynamic route /category/perfume works', cat.status === 200 && cat.text.includes('عطر و ادکلن') && cat.text.includes('/assets/' + shaA + '/css/style.css'), 'status=' + cat.status);
  const missing = httpRequest(docroot, '/does-not-exist');
  check('unknown route 404', missing.status === 404, 'status=' + missing.status);
  const health = httpRequest(docroot, '/health');
  check('no public health endpoint exposed', health.status === 404, 'status=' + health.status);
  const probePublic = httpRequest(docroot, '/deploy/probe/health.php');
  check('health probe is not reachable over the public web root', probePublic.status === 404 || probePublic.status === 503 || probePublic.status === 403, 'status=' + probePublic.status);
  const owner = httpRequest(docroot, '/malek/login');
  check('owner login page still served', owner.status === 200, 'status=' + owner.status);

  const statusCli = cli(['status', '--root=' + root, '--json']);
  check('status CLI shows active+verified+init_complete+serving', statusCli.code === 0 && statusCli.json.status === 'active' && statusCli.json.active_sha === shaA && statusCli.json.active_release_verified === true && statusCli.json.init_complete === true && statusCli.json.serving === true, statusCli.stdout);
  check('status CLI exposes health record', statusCli.json.health && statusCli.json.health.ok === true && statusCli.json.health.sha === shaA, JSON.stringify(statusCli.json.health));
  return { shaA };
}

async function testProvenanceRejections(registry, site) {
  console.log('\n[test] artifact provenance: independent commit-tree proof, forged artifacts rejected');
  const { root, docroot } = site;

  // 1) Forged artifact: correct archive name and correct SHA, tampered content.
  const shaForged = makeSha('FORGED');
  const forged = registerForgedArtifact(registry, shaForged, 'FORGED');
  const resForged = cli(['deploy', '--sha=' + shaForged, '--artifact=' + forged.file, '--root=' + root, '--json']);
  check('forged artifact (right SHA name, tampered content) rejected as provenance_failed', resForged.code !== 0 && resForged.json && resForged.json.error_kind === 'provenance_failed', resForged.stdout + resForged.stderr);
  check('forged artifact not installed', !fs.existsSync(path.join(root, 'releases', shaForged)));
  let state = readState(root);
  check('after forged artifact site is closed (failed, never auto-reopened)', state.status === 'failed' && state.active_sha === null && state.stage === 'provenance_failed', JSON.stringify({ s: state.status, st: state.stage, a: state.active_sha }));
  check('site returns 503 after forged artifact', httpRequest(docroot, '/').status === 503);

  // 2) Unknown commit: provenance source has no such commit.
  const shaUnknown = makeSha('UNKNOWN');
  const artUnknown = buildArtifact(shaUnknown, { mutate: releaseMarker('UNKNOWN') });
  const resUnknown = cli(['prepare', '--sha=' + shaUnknown, '--artifact=' + artUnknown.file, '--root=' + root, '--json']);
  check('artifact for commit unknown to provenance source rejected', resUnknown.code !== 0 && resUnknown.json && resUnknown.json.error_kind === 'provenance_failed', resUnknown.stdout + resUnknown.stderr);

  // 3) Provenance source failure modes: 404/500/invalid json/truncated tree/bad tree sha.
  const shaSrc = makeSha('SRC');
  const artSrc = registerArtifact(registry, shaSrc, { mutate: releaseMarker('SRC') });
  for (const [mode, expected] of [['500', 'provenance_failed'], ['invalid-json', 'provenance_failed'], ['truncated', 'provenance_failed'], ['bad-tree-sha', 'provenance_failed'], ['404', 'provenance_failed']]) {
    const saved = JSON.parse(fs.readFileSync(provenanceRegistryFile, 'utf8'));
    writeRegistry({ ...saved, fail: mode });
    const r = cli(['prepare', '--sha=' + shaSrc, '--artifact=' + artSrc.file, '--root=' + root, '--json']);
    check('provenance source failure (' + mode + ') rejected as ' + expected, r.code !== 0 && r.json && r.json.error_kind === expected, r.stdout + r.stderr);
    writeRegistry(saved);
  }
  check('failed provenance attempts installed nothing', !fs.existsSync(path.join(root, 'releases', shaSrc)) && !fs.existsSync(path.join(root, 'releases', shaUnknown)));

  // 4) Provenance failure mid-deploy (after download): failpoint after_provenance.
  const shaMid = makeSha('PROVMID');
  const artMid = registerArtifact(registry, shaMid, { mutate: releaseMarker('PROVMID') });
  const failedMid = cli(['deploy', '--sha=' + shaMid, '--artifact=' + artMid.file, '--root=' + root, '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_FAILPOINT: 'after_provenance',
  });
  check('deploy failing after provenance step fails closed', failedMid.code !== 0 && failedMid.json && failedMid.json.result === 'failed', failedMid.stdout);
  state = readState(root);
  check('state failed/closed after post-provenance failure', state.status === 'failed' && state.active_sha === null, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('site 503 after post-provenance failure', httpRequest(docroot, '/').status === 503);

  // 5) Archive root name mismatch is still rejected (shape check only, not proof).
  const shaRoot = makeSha('ROOT');
  const artRoot = registerArtifact(registry, shaRoot, { mutate: releaseMarker('ROOT'), prefixOverride: 'gisoo-ahvaz-' + makeSha('OTHER') });
  const resRoot = cli(['prepare', '--sha=' + shaRoot, '--artifact=' + artRoot.file, '--root=' + root, '--json']);
  check('wrong archive root rejected', resRoot.code !== 0 && resRoot.json && resRoot.json.result === 'failed', resRoot.stdout);
}

async function testHealthGate(registry, site, shaActive) {
  console.log('\n[test] pre-open health gate: failure at any stage keeps the site closed; activation requires a passing app+DB+SHA probe');
  const { root, docroot } = site;

  // Reactivate the known-good release first so we start from a serving state.
  const react = cli(['activate', '--sha=' + shaActive, '--root=' + root, '--json']);
  check('activate known-good release succeeds with health gate', react.code === 0 && react.json && react.json.result === 'activated' && react.json.health && react.json.health.ok === true, react.stdout + react.stderr);
  check('site serves again after activate', httpRequest(docroot, '/').status === 200);

  // --- 1) Database unreachable at deploy time: fail closed BEFORE the running
  //        release is closed (Finding 2 acceptance). No maintenance window
  //        opens, no state is written, the active release keeps serving.
  const shaBad = makeSha('HEALTHBAD');
  const artBad = registerArtifact(registry, shaBad, { mutate: releaseMarker('HEALTHBAD') });
  const beforeBroken = readState(root);
  const brokenRes = withBrokenSharedConfig(root, () => cli(['deploy', '--sha=' + shaBad, '--artifact=' + artBad.file, '--root=' + root, '--json']));
  check('deploy with broken DB rejected before cutover as schema_check_failed (database unreachable, no defer)',
    brokenRes.code !== 0 && brokenRes.json && brokenRes.json.error_kind === 'schema_check_failed'
    && /database is not reachable for the schema check/.test(String(brokenRes.json.message || ''))
    && !/SECRET_TOKEN_SHOULD_NOT_LEAK/.test(brokenRes.stdout + brokenRes.stderr),
    brokenRes.stdout + brokenRes.stderr);
  let state = readState(root);
  check('pre-close DB failure leaves the running release active and serving (state untouched)',
    state.status === 'active' && state.active_sha === shaActive && state.revision === beforeBroken.revision
    && state.stage === 'active' && state.last_error === null,
    JSON.stringify({ s: state.status, a: state.active_sha, rev: state.revision, before: beforeBroken.revision, st: state.stage }));
  check('pre-close DB failure writes no failure record and never activates the candidate',
    state.active_sha !== shaBad && (!state.health || state.health.sha !== shaBad),
    JSON.stringify(state.health));
  const homeAfterBroken = httpRequest(docroot, '/');
  check('site still serves 200 the previous release after the pre-close DB failure',
    homeAfterBroken.status === 200 && homeAfterBroken.text.includes('GISOO-TEST-RELEASE:A'),
    'status=' + homeAfterBroken.status);
  const sjHealth = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json stays serving after the pre-close DB failure (no opened maintenance window)',
    sjHealth.status === 'active' && sjHealth.active_sha === shaActive && sjHealth.serving === true && sjHealth.health_ok === true,
    JSON.stringify(sjHealth));
  check('release from the pre-close-cancelled deploy is NOT installed', !fs.existsSync(path.join(root, 'releases', shaBad)));

  // --- 1b) Deploy fails inside the health stage for a non-DB reason (a
  //         candidate app with a fatal error): the site is closed for the
  //         maintenance window, fails closed, never reopens.
  const shaHealthFail = makeSha('HEALTHFAIL');
  const artHealthFail = registerArtifact(registry, shaHealthFail, {
    mutate: (dest) => {
      releaseMarker('HEALTHFAIL')(dest);
      fs.appendFileSync(path.join(dest, 'public', 'index.php'), '\nundefined_function_gisoo_healthfail_xyz();\n');
    },
  });
  const healthFailRes = cli(['deploy', '--sha=' + shaHealthFail, '--artifact=' + artHealthFail.file, '--root=' + root, '--json']);
  check('deploy with a failing health check (candidate fatal) rejected as health_check_failed',
    healthFailRes.code !== 0 && healthFailRes.json && healthFailRes.json.error_kind === 'health_check_failed',
    healthFailRes.stdout + healthFailRes.stderr);
  state = readState(root);
  check('state failed/closed after health failure (never active)', state.status === 'failed' && state.active_sha === null, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('stage recorded as health_check_failed', state.stage === 'health_check_failed' && state.last_error && state.last_error.stage === 'health_check_failed', JSON.stringify({ st: state.stage, e: state.last_error && state.last_error.stage }));
  check('health record stored as failed with sha', state.health && state.health.ok === false && state.health.sha === shaHealthFail, JSON.stringify(state.health));
  check('site returns 503 after failed health check (not auto-reopened)', httpRequest(docroot, '/').status === 503);
  const sjHealthFail = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json honest after health failure (failed, not serving, health_ok false)', sjHealthFail.status === 'failed' && sjHealthFail.active_sha === null && sjHealthFail.serving === false && sjHealthFail.health_ok === false, JSON.stringify(sjHealthFail));
  check('release from failed-health deploy is installed but NOT active', fs.existsSync(path.join(root, 'releases', shaHealthFail)) && readState(root).active_sha !== shaHealthFail);

  // With the config repaired, activating the known-good release must pass the health gate.
  const fixedAct = cli(['activate', '--sha=' + shaActive, '--root=' + root, '--json']);
  check('activate succeeds once health recovers', fixedAct.code === 0 && fixedAct.json.result === 'activated' && fixedAct.json.health.ok === true, fixedAct.stdout + fixedAct.stderr);
  check('site 200 after recovered activation', httpRequest(docroot, '/').status === 200);

  // --- 2) Gate refuses to serve active release whose health state is not ok for that SHA ---
  const stateFile = path.join(root, 'state', 'state.json');
  const originalState = fs.readFileSync(stateFile, 'utf8');
  const tampered = JSON.parse(originalState);
  tampered.health = { ok: false, sha: tampered.active_sha, checked_at: '2026-01-01T00:00:00Z', reason: 'simulated' };
  fs.writeFileSync(stateFile, JSON.stringify(tampered, null, 2));
  check('gate refuses to serve when health.ok is false even if status=active', httpRequest(docroot, '/').status === 503);
  const sjStale = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json reports serving=false + health_ok=false for health-mismatched active state', sjStale.status === 'active' && sjStale.serving === false && sjStale.health_ok === false, JSON.stringify(sjStale));
  const wrongSha = JSON.parse(originalState);
  wrongSha.health = { ok: true, sha: makeSha('OTHER'), checked_at: '2026-01-01T00:00:00Z' };
  fs.writeFileSync(stateFile, JSON.stringify(wrongSha, null, 2));
  check('gate refuses to serve when health.sha differs from active_sha', httpRequest(docroot, '/').status === 503);
  fs.writeFileSync(stateFile, originalState);
  check('gate serves again when state is restored', httpRequest(docroot, '/').status === 200);

  // --- 3) Failures inside the health stage: before_health / after_health / crash_after_health ---
  const shaLate = makeSha('HEALTHLATE');
  const artLate = registerArtifact(registry, shaLate, { mutate: releaseMarker('HEALTHLATE') });
  const beforeHealth = cli(['deploy', '--sha=' + shaLate, '--artifact=' + artLate.file, '--root=' + root, '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_FAILPOINT: 'before_health',
  });
  check('deploy failing before health stage fails closed', beforeHealth.code !== 0 && beforeHealth.json.result === 'failed', beforeHealth.stdout);
  state = readState(root);
  check('state failed/closed after before_health failure', state.status === 'failed' && state.active_sha === null && httpRequest(docroot, '/').status === 503);

  const afterHealth = cli(['deploy', '--sha=' + shaLate, '--artifact=' + artLate.file, '--root=' + root, '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_FAILPOINT: 'after_health',
  });
  check('deploy failing after a passing health check still fails closed', afterHealth.code !== 0 && afterHealth.json.result === 'failed', afterHealth.stdout);
  state = readState(root);
  check('health passed but activation aborted: state failed, not active', state.status === 'failed' && state.active_sha === null && state.health && state.health.ok === true && state.health.sha === shaLate, JSON.stringify({ s: state.status, a: state.active_sha, h: state.health && state.health.ok }));
  check('gate still 503 after after_health failure (health alone does not open the site)', httpRequest(docroot, '/').status === 503);

  // --- 4) Crash after health (state is activating, lock released on exit) ---
  const shaCrash = makeSha('HEALTHCRASH');
  const artCrash = registerArtifact(registry, shaCrash, { mutate: releaseMarker('HEALTHCRASH') });
  const crashed = cli(['deploy', '--sha=' + shaCrash, '--artifact=' + artCrash.file, '--root=' + root, '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_FAILPOINT: 'crash_after_health',
  });
  check('crash after health exits abnormally', crashed.code === 87, 'code=' + crashed.code);
  state = readState(root);
  check('on-disk state stuck in activating after crash', state.status === 'activating', state.status);
  const stCrash = cli(['status', '--root=' + root, '--json']);
  check('status CLI reports interrupted for crashed activation', stCrash.json.status === 'interrupted' && stCrash.json.lock_held === false && stCrash.json.active_sha === null, stCrash.stdout);
  const sjCrash = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('gate reports interrupted + not serving after crash', sjCrash.status === 'interrupted' && sjCrash.serving === false, JSON.stringify(sjCrash));
  check('gate 503 after crash post-health (not auto-opened)', httpRequest(docroot, '/').status === 503);
  const rec = cli(['recover', '--root=' + root, '--json']);
  check('recover after crash succeeds and keeps site closed', rec.code === 0 && readState(root).status === 'failed' && httpRequest(docroot, '/').status === 503, rec.stdout + rec.stderr);

  // --- 5) activate() (no download) with the site already closed: broken DB
  //        fails closed before any state change (state stays failed/closed).
  const shaAct = makeSha('ACTHEALTH');
  const artAct = registerArtifact(registry, shaAct, { mutate: releaseMarker('ACTHEALTH') });
  const prep = cli(['prepare', '--sha=' + shaAct, '--artifact=' + artAct.file, '--root=' + root, '--json']);
  check('prepare installs release without health gate', prep.code === 0 && prep.json.result === 'prepared', prep.stdout + prep.stderr);
  const closedBeforeAct = readState(root);
  const brokenAct = withBrokenSharedConfig(root, () => cli(['activate', '--sha=' + shaAct, '--root=' + root, '--json']));
  check('activate with broken DB rejected before cutover as schema_check_failed (fail-closed, no defer)',
    brokenAct.code !== 0 && brokenAct.json && brokenAct.json.error_kind === 'schema_check_failed'
    && /database is not reachable for the schema check/.test(String(brokenAct.json.message || '')),
    brokenAct.stdout + brokenAct.stderr);
  state = readState(root);
  check('activate preflight failure on an already-closed site writes no state (stays failed/closed)',
    state.status === 'failed' && state.active_sha === null && state.revision === closedBeforeAct.revision
    && httpRequest(docroot, '/').status === 503,
    JSON.stringify({ s: state.status, a: state.active_sha, rev: state.revision, before: closedBeforeAct.revision }));
  const okAct = cli(['activate', '--sha=' + shaAct, '--root=' + root, '--json']);
  check('activate passes once health is healthy', okAct.code === 0 && okAct.json.result === 'activated' && okAct.json.health.ok === true, okAct.stdout + okAct.stderr);
  check('site 200 after recovered activation from closed state', httpRequest(docroot, '/').status === 200);

  // --- 6) Health probe script missing => fail closed ---
  // (simulated via capability/child process failure is covered above; here we
  //  verify the boundary: public web cannot reach the probe.)
  const probeHttp = httpRequest(docroot, '/deploy/probe/health.php');
  check('health probe not publicly reachable', probeHttp.status === 404 || probeHttp.status === 403 || probeHttp.status === 503, 'status=' + probeHttp.status);
  return { shaAct };
}

async function testHealthWithoutProcOpen(registry) {
  console.log('\n[test] health check without proc_open (in-process probe): capabilities, deploy, failures, abort guard');
  const noProc = { GISOO_TEST_DISABLE_PROC_OPEN: '1' };
  const site = initSite();
  const { root, docroot } = site;

  // 1) capabilities: proc_open disabled by PHP itself (-d disable_functions), yet
  //    the release flow is supported via the in-process health probe.
  const caps = cli(['capabilities', '--root=' + root, '--json'], noProc);
  check('capabilities ok with proc_open disabled (health runs in-process)', caps.code === 0 && caps.json && caps.json.result === 'ok' && caps.json.proc_open === false && caps.json.health_check && caps.json.health_check.mode === 'in_process' && caps.json.health_check.child_process === false, caps.stdout + caps.stderr);
  check('child_php ping honestly reports no child process when proc_open is disabled', caps.json && caps.json.child_php && caps.json.child_php.ok === false, caps.stdout.slice(0, 500));
  check('capabilities without proc_open does not list proc_open as a problem', caps.json && Array.isArray(caps.json.problems) && !caps.json.problems.some((p) => /proc_open/i.test(String(p))), JSON.stringify(caps.json && caps.json.problems));

  // 2) full deploy succeeds with the probe running in the deploy CLI process.
  const shaIn = makeSha('INPROC');
  const artIn = registerArtifact(registry, shaIn, { mutate: releaseMarker('INPROC') });
  const dep = cli(['deploy', '--sha=' + shaIn, '--artifact=' + artIn.file, '--root=' + root, '--json'], noProc);
  check('deploy succeeds without proc_open (in-process health probe)', dep.code === 0 && dep.json && dep.json.result === 'deployed' && dep.json.sha === shaIn && dep.json.health && dep.json.health.ok === true && dep.json.health.mode === 'in_process', dep.stdout + dep.stderr);
  check('in-process health record proves app + DB + SHA', dep.json && dep.json.health && dep.json.health.http_code === 200 && dep.json.health.has_html === true && dep.json.health.has_sha_assets === true && dep.json.health.config_source_ok === true && dep.json.health.db_connected === true && dep.json.health.db_query_ok === true && dep.json.health.db_tables_ok === true, JSON.stringify(dep.json && dep.json.health));
  const stateOk = readState(root);
  check('state active with in-process health record for the SHA', stateOk.status === 'active' && stateOk.active_sha === shaIn && stateOk.health && stateOk.health.ok === true && stateOk.health.sha === shaIn && stateOk.health.mode === 'in_process', JSON.stringify({ s: stateOk.status, a: stateOk.active_sha, h: stateOk.health && stateOk.health.mode }));
  check('site serves 200 after in-process-verified activation', httpRequest(docroot, '/').status === 200);

  // 3) broken DB with proc_open disabled fails closed BEFORE the running
  //    release is closed (no maintenance window opens).
  const shaBad = makeSha('INPROCBAD');
  const artBad = registerArtifact(registry, shaBad, { mutate: releaseMarker('INPROCBAD') });
  const beforeBad = readState(root);
  const bad = withBrokenSharedConfig(root, () => cli(['deploy', '--sha=' + shaBad, '--artifact=' + artBad.file, '--root=' + root, '--json'], noProc));
  check('deploy with broken DB rejected before cutover as schema_check_failed without proc_open',
    bad.code !== 0 && bad.json && bad.json.error_kind === 'schema_check_failed',
    bad.stdout + bad.stderr);
  let state = readState(root);
  check('pre-close broken-DB failure without proc_open leaves the active release untouched',
    state.status === 'active' && state.active_sha === shaIn && state.revision === beforeBad.revision
    && state.health && state.health.ok === true && state.health.sha === shaIn,
    JSON.stringify({ s: state.status, a: state.active_sha, rev: state.revision, h: state.health && state.health.ok }));
  check('site still serves 200 after the pre-close broken-DB failure (not closed)',
    httpRequest(docroot, '/').status === 200);

  // 4) a candidate app that calls exit(0) after rendering the full page must
  //    NEVER pass the health check: the shutdown guard converts the early exit
  //    into a failed health record (in-process mode).
  const shaExit = makeSha('EXITAPP');
  const artExit = registerArtifact(registry, shaExit, {
    mutate: (dest) => {
      releaseMarker('EXITAPP')(dest);
      fs.appendFileSync(path.join(dest, 'public', 'index.php'), '\nexit(0);\n');
    },
  });
  const exitDep = cli(['deploy', '--sha=' + shaExit, '--artifact=' + artExit.file, '--root=' + root, '--json'], noProc);
  check('candidate calling exit(0) after a full render fails health (abort guard, in-process)', exitDep.code !== 0 && exitDep.json && exitDep.json.result === 'failed' && exitDep.json.error_kind === 'health_check_failed' && /aborted before completion/i.test(String(exitDep.json.message || '')), exitDep.stdout + exitDep.stderr);
  state = readState(root);
  check('exit(0) app: state failed/closed, health ok=false, never active', state.status === 'failed' && state.active_sha === null && state.health && state.health.ok === false && state.health.sha === shaExit, JSON.stringify({ s: state.status, a: state.active_sha, h: state.health }));
  check('exit(0) app: site stays closed (503)', httpRequest(docroot, '/').status === 503);

  // 5) a candidate app with a fatal error fails health closed (in-process).
  const shaFatal = makeSha('FATALAPP');
  const artFatal = registerArtifact(registry, shaFatal, {
    mutate: (dest) => {
      releaseMarker('FATALAPP')(dest);
      fs.appendFileSync(path.join(dest, 'public', 'index.php'), '\nundefined_function_gisoo_fatal_xyz();\n');
    },
  });
  const fatalDep = cli(['deploy', '--sha=' + shaFatal, '--artifact=' + artFatal.file, '--root=' + root, '--json'], noProc);
  check('candidate with fatal error fails health closed (in-process)', fatalDep.code !== 0 && fatalDep.json && fatalDep.json.result === 'failed' && fatalDep.json.error_kind === 'health_check_failed', fatalDep.stdout + fatalDep.stderr);
  state = readState(root);
  check('fatal app: state failed/closed, health ok=false, never active', state.status === 'failed' && state.active_sha === null && state.health && state.health.ok === false && state.health.sha === shaFatal, JSON.stringify({ s: state.status, a: state.active_sha, h: state.health && state.health.ok }));
  check('fatal app: site stays closed (503)', httpRequest(docroot, '/').status === 503);

  // 6) the same exit(0) artifact fails in child-process mode too (when a child
  //    process IS available): probe/health.php aborts with a failed result.
  const exitDepChild = cli(['deploy', '--sha=' + shaExit, '--artifact=' + artExit.file, '--root=' + root, '--json']);
  check('exit(0) app also fails health in child-process mode', exitDepChild.code !== 0 && exitDepChild.json && exitDepChild.json.error_kind === 'health_check_failed', exitDepChild.stdout + exitDepChild.stderr);

  // 6b) proc_open exists but no usable PHP CLI binary (GISOO_PHP_BIN is
  //     authoritative and invalid): the probe falls back to in-process and the
  //     deploy still succeeds with an honest child_note.
  const shaBin = makeSha('NOBIN');
  const artBin = registerArtifact(registry, shaBin, { mutate: releaseMarker('NOBIN') });
  const noBin = cli(['deploy', '--sha=' + shaBin, '--artifact=' + artBin.file, '--root=' + root, '--json'], { GISOO_PHP_BIN: '/nonexistent/php-gisoo-test' });
  check('deploy falls back to in-process probe when PHP CLI binary is unusable', noBin.code === 0 && noBin.json && noBin.json.result === 'deployed' && noBin.json.health && noBin.json.health.ok === true && noBin.json.health.mode === 'in_process' && typeof noBin.json.health.child_note === 'string' && /child PHP unavailable/i.test(noBin.json.health.child_note), noBin.stdout + noBin.stderr);
  const shaBin2 = makeSha('NOBIN2');
  const artBin2 = registerArtifact(registry, shaBin2, { mutate: releaseMarker('NOBIN2') });
  const brokenBin = withBrokenSharedConfig(root, () => cli(['deploy', '--sha=' + shaBin2, '--artifact=' + artBin2.file, '--root=' + root, '--json'], { GISOO_PHP_BIN: '/nonexistent/php-gisoo-test' }));
  check('in-process fallback still fails closed on a broken DB before any cutover (active release preserved)',
    brokenBin.code !== 0 && brokenBin.json && brokenBin.json.error_kind === 'schema_check_failed'
    && readState(root).status === 'active' && readState(root).active_sha === shaBin
    && httpRequest(docroot, '/').status === 200,
    brokenBin.stdout + brokenBin.stderr);

  // 7) activate (no download) works without proc_open and fails closed before
  //    any state change on a broken DB; then restore the good release.
  const brokenAct = withBrokenSharedConfig(root, () => cli(['activate', '--sha=' + shaIn, '--root=' + root, '--json'], noProc));
  check('activate without proc_open fails closed before cutover on a broken DB (active release preserved)',
    brokenAct.code !== 0 && brokenAct.json && brokenAct.json.error_kind === 'schema_check_failed'
    && readState(root).status === 'active' && readState(root).active_sha === shaBin
    && httpRequest(docroot, '/').status === 200,
    brokenAct.stdout + brokenAct.stderr);
  const act = cli(['activate', '--sha=' + shaIn, '--root=' + root, '--json'], noProc);
  check('activate works without proc_open and records in_process health', act.code === 0 && act.json && act.json.result === 'activated' && act.json.health && act.json.health.ok === true && act.json.health.mode === 'in_process', act.stdout + act.stderr);
  check('site serves again after in-process-verified activate', httpRequest(docroot, '/').status === 200);
}

async function testSchemaContractMatrix(registry) {
  console.log('\n[test] release schema contract: version-aware fail-closed schema check before activation (disposable SQLite matrix)');
  const pre4bSchema = path.join(getPre4bBaselineSource(), 'database', 'schema.sql');
  const site = initSite({ schemaFile: pre4bSchema });
  const { root, docroot } = site;
  const dbFile = path.join(root, 'legacy-fixture.sqlite');

  // --- A) Old release (schema.sql has no inventory_version) on a pre-4B DB ---
  const shaOld = makeSha('SCHEMA-OLD');
  const artOld = registerArtifact(registry, shaOld, {
    sourceDir: getPre4bBaselineSource(),
    mutate: releaseMarker('SCHEMA-OLD'),
  });
  const prepOld = cli(['prepare', '--sha=' + shaOld, '--artifact=' + artOld.file, '--root=' + root, '--json']);
  check('schema: old release prepares and manifest records the contract digest',
    prepOld.code === 0 && prepOld.json.result === 'prepared' && prepOld.json.schema_contract
    && prepOld.json.schema_contract.path === 'database/schema-contract.json'
    && /^[0-9a-f]{64}$/.test(prepOld.json.schema_contract.sha256 || ''),
    prepOld.stdout + prepOld.stderr);
  const oldManifest = readJson(path.join(root, 'releases', shaOld, 'release.json'));
  check('schema: manifest contract digest equals sha256 of the installed contract file',
    oldManifest.schema_contract
    && oldManifest.schema_contract.sha256 === sha256(fs.readFileSync(path.join(root, 'releases', shaOld, 'database', 'schema-contract.json'), 'utf8')),
    JSON.stringify(oldManifest.schema_contract));
  const scOld = cli(['schema-check', '--sha=' + shaOld, '--root=' + root, '--json']);
  check('schema: schema-check passes for old release on pre-4B DB',
    scOld.code === 0 && scOld.json.result === 'ok' && scOld.json.schema_ok === true
    && scOld.json.contract_status === 'present' && scOld.json.checked > 0,
    scOld.stdout + scOld.stderr);
  const deployOld = cli(['deploy', '--sha=' + shaOld, '--artifact=' + artOld.file, '--root=' + root, '--json']);
  check('schema: old release deploys without the 4B column (version-aware, not a global 4B requirement)',
    deployOld.code === 0 && deployOld.json.result === 'deployed'
    && deployOld.json.health.ok === true
    && deployOld.json.health.schema_contract_status === 'present'
    && deployOld.json.health.schema_contract_ok === true
    && deployOld.json.health.schema_sql_status === 'ok'
    && Array.isArray(deployOld.json.health.schema_missing) && deployOld.json.health.schema_missing.length === 0
    && deployOld.json.health.schema_checked > 0,
    deployOld.stdout + deployOld.stderr);
  const stOld = cli(['status', '--root=' + root, '--json']);
  check('schema: status exposes active release schema contract',
    stOld.json && stOld.json.active_schema_contract && stOld.json.active_schema_contract.status === 'present'
    && stOld.json.health && stOld.json.health.schema_contract_ok === true,
    JSON.stringify(stOld.json && stOld.json.active_schema_contract));

  // --- B) 4B release (schema.sql + contract require inventory_version) on pre-4B DB ---
  const sha4b = makeSha('SCHEMA-4B');
  const art4b = registerArtifact(registry, sha4b, { mutate: schema4bMutate('SCHEMA-4B') });
  const prep4b = cli(['prepare', '--sha=' + sha4b, '--artifact=' + art4b.file, '--root=' + root, '--json']);
  check('schema: 4B release prepares (schema.sql declares inventory_version)',
    prep4b.code === 0 && prep4b.json.result === 'prepared', prep4b.stdout + prep4b.stderr);
  const sc4bMissing = cli(['schema-check', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: schema-check for 4B without column fails listing products.inventory_version',
    sc4bMissing.code !== 0 && sc4bMissing.json.result === 'failed' && sc4bMissing.json.schema_ok === false
    && Array.isArray(sc4bMissing.json.missing)
    && sc4bMissing.json.missing.some((m) => m.includes('products.inventory_version')),
    sc4bMissing.stdout + sc4bMissing.stderr);

  const stateBeforeAct = readState(root);
  const actFail = cli(['activate', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: activate 4B without column rejected as schema_check_failed before cutover',
    actFail.code !== 0 && actFail.json && actFail.json.error_kind === 'schema_check_failed'
    && /inventory_version/.test(actFail.json.message || ''),
    actFail.stdout + actFail.stderr);
  const stateAfterAct = readState(root);
  const homeAfterAct = httpRequest(docroot, '/');
  check('schema: failed preflight leaves the previously active release untouched (active, serving, same revision)',
    stateAfterAct.status === 'active' && stateAfterAct.active_sha === shaOld
    && stateAfterAct.revision === stateBeforeAct.revision
    && homeAfterAct.status === 200 && homeAfterAct.text.includes('GISOO-TEST-RELEASE:SCHEMA-OLD'),
    JSON.stringify({ s: stateAfterAct.status, a: stateAfterAct.active_sha, rev: stateAfterAct.revision, before: stateBeforeAct.revision, http: homeAfterAct.status }));
  const rbFail = cli(['rollback', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: rollback to 4B without column rejected as schema_check_failed, previous release preserved',
    rbFail.code !== 0 && rbFail.json.error_kind === 'schema_check_failed'
    && readState(root).active_sha === shaOld && httpRequest(docroot, '/').status === 200,
    rbFail.stdout + rbFail.stderr);

  // --- C) deploy 4B without column: fail closed, never active ---
  const dep4bMissing = cli(['deploy', '--sha=' + sha4b, '--artifact=' + art4b.file, '--root=' + root, '--json']);
  check('schema: deploy 4B without column rejected as schema_check_failed',
    dep4bMissing.code !== 0 && dep4bMissing.json && dep4bMissing.json.error_kind === 'schema_check_failed'
    && /inventory_version/.test(dep4bMissing.json.message || ''),
    dep4bMissing.stdout + dep4bMissing.stderr);
  let state = readState(root);
  check('schema: 4B deploy failure is failed/closed at stage schema_check_failed, never active',
    state.status === 'failed' && state.active_sha === null && state.stage === 'schema_check_failed'
    && state.last_error && state.last_error.stage === 'schema_check_failed',
    JSON.stringify({ s: state.status, a: state.active_sha, st: state.stage }));
  check('schema: health record stores schema mismatch with the missing column',
    state.health && state.health.ok === false && state.health.sha === sha4b
    && state.health.mode === 'schema_preflight'
    && state.health.schema_contract_ok === false && state.health.schema_contract_status === 'present'
    && state.health.schema_sql_status === 'ok'
    && state.health.schema_checked > 0
    && Array.isArray(state.health.schema_missing)
    && state.health.schema_missing.some((m) => m.includes('products.inventory_version'))
    && /products\.inventory_version: column missing/.test(state.health.reason || ''),
    JSON.stringify(state.health));
  check('schema: site stays 503 after 4B schema failure (incompatible release never opened)',
    httpRequest(docroot, '/').status === 503);
  const sj4b = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('schema: status.json honest after schema failure (failed, not serving, health_ok false)',
    sj4b.status === 'failed' && sj4b.active_sha === null && sj4b.serving === false && sj4b.health_ok === false,
    JSON.stringify(sj4b));
  let dropAbsentFailed = false;
  try { dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version'); } catch (e) { dropAbsentFailed = true; }
  check('schema: verification never ran a migration (column still absent after failed 4B deploy)', dropAbsentFailed);

  // --- D) 4B with the column present ---
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0');
  const sc4bOk = cli(['schema-check', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: schema-check passes for 4B once the column exists with the declared definition',
    sc4bOk.code === 0 && sc4bOk.json.result === 'ok' && sc4bOk.json.schema_ok === true && sc4bOk.json.checked > 0,
    sc4bOk.stdout + sc4bOk.stderr);
  const dep4bOk = cli(['deploy', '--sha=' + sha4b, '--artifact=' + art4b.file, '--root=' + root, '--json']);
  check('schema: 4B deploys when the column exists (health schema ok)',
    dep4bOk.code === 0 && dep4bOk.json.result === 'deployed' && dep4bOk.json.health.ok === true
    && dep4bOk.json.health.schema_contract_ok === true && dep4bOk.json.health.schema_sql_status === 'ok'
    && dep4bOk.json.health.schema_checked > 0 && dep4bOk.json.health.schema_missing.length === 0,
    dep4bOk.stdout + dep4bOk.stderr);
  const home4b = httpRequest(docroot, '/');
  check('schema: site serves 4B after successful deploy',
    home4b.status === 200 && home4b.text.includes('GISOO-TEST-RELEASE:SCHEMA-4B'));

  // --- E) rollback to the older release still works with the 4B column present ---
  const rbOld = cli(['rollback', '--sha=' + shaOld, '--root=' + root, '--json']);
  check('schema: rollback from 4B to the older release succeeds while the 4B column still exists',
    rbOld.code === 0 && rbOld.json.result === 'rolled_back' && rbOld.json.health.ok === true
    && rbOld.json.health.schema_contract_ok === true,
    rbOld.stdout + rbOld.stderr);
  const homeRb = httpRequest(docroot, '/');
  check('schema: site serves the older release after rollback',
    homeRb.status === 200 && homeRb.text.includes('GISOO-TEST-RELEASE:SCHEMA-OLD'));

  // --- F) DDL race AFTER the preflight (post-cutover): column dropped during activation ---
  const held = cliAsync(['activate', '--sha=' + sha4b, '--root=' + root, '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_TEST_HOLD_STAGE: 'activating',
    GISOO_RELEASE_TEST_HOLD_MS: '8000',
  });
  let sawActivating = false;
  for (let i = 0; i < 400; i++) {
    await sleep(50);
    try {
      const st = readState(root);
      if (st.status === 'activating' && st.stage === 'activating') { sawActivating = true; break; }
    } catch (e) { /* state being replaced */ }
  }
  check('schema: activation passed the preflight and reached the post-cutover hold', sawActivating);
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  const heldRes = await waitForExit(held, 60000);
  check('schema: DDL race after cutover is caught by the health probe (health_check_failed)',
    heldRes.code !== 0 && heldRes.json && heldRes.json.error_kind === 'health_check_failed'
    && /inventory_version/.test(heldRes.json.message || ''),
    heldRes.stdout + heldRes.stderr);
  state = readState(root);
  check('schema: post-cutover schema failure leaves state failed/closed, 4B never active',
    state.status === 'failed' && state.active_sha === null
    && state.health && state.health.ok === false && state.health.schema_contract_ok === false
    && Array.isArray(state.health.schema_missing)
    && state.health.schema_missing.some((m) => m.includes('products.inventory_version')),
    JSON.stringify({ s: state.status, a: state.active_sha, h: state.health }));
  check('schema: site 503 after post-cutover schema failure', httpRequest(docroot, '/').status === 503);
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0');
  const react4b = cli(['activate', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: 4B activates once the column is restored',
    react4b.code === 0 && react4b.json.result === 'activated' && react4b.json.health.schema_contract_ok === true,
    react4b.stdout + react4b.stderr);

  // --- G) column with an inconsistent definition ---
  const actOldAgain = cli(['activate', '--sha=' + shaOld, '--root=' + root, '--json']);
  check('schema: old release activates before inconsistent-definition checks',
    actOldAgain.code === 0 && actOldAgain.json.result === 'activated', actOldAgain.stdout + actOldAgain.stderr);
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version INT NOT NULL DEFAULT 0');
  const scType = cli(['schema-check', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: column with wrong type reported (INT vs declared BIGINT UNSIGNED)',
    scType.code !== 0 && scType.json.schema_ok === false
    && scType.json.missing.some((m) => /products\.inventory_version: type INT does not match declared BIGINT UNSIGNED/.test(m)),
    scType.stdout + scType.stderr);
  const actWrongType = cli(['activate', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: 4B rejected as schema_check_failed on inconsistent column type; old release preserved',
    actWrongType.code !== 0 && actWrongType.json.error_kind === 'schema_check_failed'
    && /does not match declared BIGINT UNSIGNED/.test(actWrongType.json.message || '')
    && readState(root).active_sha === shaOld && readState(root).status === 'active'
    && httpRequest(docroot, '/').status === 200,
    actWrongType.stdout + actWrongType.stderr);
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NULL DEFAULT 0');
  const scNullable = cli(['schema-check', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: nullable mismatch reported for the declared column',
    scNullable.code !== 0 && scNullable.json.missing.some((m) => /products\.inventory_version: nullable mismatch/.test(m)),
    scNullable.stdout + scNullable.stderr);
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 5');
  const scDefault = cli(['schema-check', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: default mismatch reported for the declared column',
    scDefault.code !== 0 && scDefault.json.missing.some((m) => /products\.inventory_version: default mismatch/.test(m)),
    scDefault.stdout + scDefault.stderr);
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0');

  // --- H) release without the optional contract file: schema.sql still enforced ---
  const shaNoContract = makeSha('SCHEMA-4B-NOCONTRACT');
  const artNoContract = registerArtifact(registry, shaNoContract, { mutate: (dest) => {
    schema4bMutate('SCHEMA-4B-NOCONTRACT')(dest);
    fs.unlinkSync(path.join(dest, 'database', 'schema-contract.json'));
  } });
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  const prepNoContract = cli(['prepare', '--sha=' + shaNoContract, '--artifact=' + artNoContract.file, '--root=' + root, '--json']);
  check('schema: 4B release without contract file still prepares (schema.sql is the source)',
    prepNoContract.code === 0 && prepNoContract.json.result === 'prepared' && prepNoContract.json.schema_contract === null,
    prepNoContract.stdout + prepNoContract.stderr);
  const actNoContract = cli(['activate', '--sha=' + shaNoContract, '--root=' + root, '--json']);
  check('schema: release whose schema.sql declares a missing column fails even without a contract file',
    actNoContract.code !== 0 && actNoContract.json.error_kind === 'schema_check_failed'
    && /products\.inventory_version: column missing/.test(actNoContract.json.message || '')
    && readState(root).active_sha === shaOld,
    actNoContract.stdout + actNoContract.stderr);
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0');
  const actNoContractOk = cli(['activate', '--sha=' + shaNoContract, '--root=' + root, '--json']);
  check('schema: contract-less 4B activates once the column exists (contract absent, schema.sql ok)',
    actNoContractOk.code === 0 && actNoContractOk.json.result === 'activated'
    && actNoContractOk.json.health.schema_contract_status === 'absent'
    && actNoContractOk.json.health.schema_sql_status === 'ok'
    && actNoContractOk.json.health.schema_contract_ok === true,
    actNoContractOk.stdout + actNoContractOk.stderr);

  // --- I) malformed / inconsistent schema metadata rejected when the artifact is built ---
  const shaBadContract = makeSha('SCHEMA-BADJSON');
  const artBadContract = registerArtifact(registry, shaBadContract, { mutate: (dest) => {
    fs.writeFileSync(path.join(dest, 'database', 'schema-contract.json'), '{not json');
  } });
  const prepBad = cli(['prepare', '--sha=' + shaBadContract, '--artifact=' + artBadContract.file, '--root=' + root, '--json']);
  check('schema: artifact with malformed contract rejected at build (verification_failed)',
    prepBad.code !== 0 && prepBad.json.error_kind === 'verification_failed'
    && /schema contract is invalid/.test(prepBad.json.message || ''),
    prepBad.stdout + prepBad.stderr);
  check('schema: malformed-contract release not installed', !fs.existsSync(path.join(root, 'releases', shaBadContract)));

  const shaInconsistent = makeSha('SCHEMA-INCONSISTENT');
  const artInconsistent = registerArtifact(registry, shaInconsistent, { mutate: (dest) => {
    const f = path.join(dest, 'database', 'schema-contract.json');
    const c = JSON.parse(fs.readFileSync(f, 'utf8'));
    c.requires.push({ table: 'products', column: 'ghost_column', type: 'BIGINT UNSIGNED' });
    fs.writeFileSync(f, JSON.stringify(c, null, 4) + '\n');
  } });
  const prepInconsistent = cli(['prepare', '--sha=' + shaInconsistent, '--artifact=' + artInconsistent.file, '--root=' + root, '--json']);
  check('schema: contract inconsistent with schema.sql rejected at build',
    prepInconsistent.code !== 0 && prepInconsistent.json.error_kind === 'verification_failed'
    && /does not match database\/schema\.sql/.test(prepInconsistent.json.message || ''),
    prepInconsistent.stdout + prepInconsistent.stderr);

  const shaBadSchemaSql = makeSha('SCHEMA-BADSQL');
  const artBadSchemaSql = registerArtifact(registry, shaBadSchemaSql, { mutate: (dest) => {
    fs.appendFileSync(path.join(dest, 'database', 'schema.sql'), '\nthis is not a column definition\n');
  } });
  const prepBadSql = cli(['prepare', '--sha=' + shaBadSchemaSql, '--artifact=' + artBadSchemaSql.file, '--root=' + root, '--json']);
  check('schema: schema.sql that cannot be parsed is rejected at build',
    prepBadSql.code !== 0 && prepBadSql.json.error_kind === 'verification_failed'
    && /schema\.sql cannot be parsed/.test(prepBadSql.json.message || ''),
    prepBadSql.stdout + prepBadSql.stderr);

  // --- J) contract cannot be swapped in an installed release (digest/hash binding) ---
  const installedContract = path.join(root, 'releases', sha4b, 'database', 'schema-contract.json');
  const origContract = fs.readFileSync(installedContract);
  fs.writeFileSync(installedContract, origContract.toString('utf8').replace('"phase4b-inventory-version"', '"forged"'));
  const scTampered = cli(['schema-check', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: tampered contract in an installed release fails verification before any check',
    scTampered.code !== 0 && scTampered.json.error_kind === 'verification_failed',
    scTampered.stdout + scTampered.stderr);
  fs.writeFileSync(installedContract, origContract);

  // --- K) metadata trust matrix (manifest <-> contract file binding) ---
  const metaDir = path.join(tmpBase, 'schema-meta-' + crypto.randomBytes(4).toString('hex'));
  fs.mkdirSync(path.join(metaDir, 'database'), { recursive: true });
  fs.copyFileSync(path.join(REPO, 'database', 'schema.sql'), path.join(metaDir, 'database', 'schema.sql'));
  const cRaw = JSON.stringify({ format: 1, release: 'meta', requires: [{ table: 'settings' }] }, null, 2);
  fs.writeFileSync(path.join(metaDir, 'database', 'schema-contract.json'), cRaw);
  const evalMeta = (manifestObj) => {
    fs.writeFileSync(path.join(metaDir, 'release.json'), JSON.stringify(manifestObj));
    const res = spawnSync(process.execPath, [PHP_EXEC, 'cli', SCHEMA_EVAL, REPO, metaDir, dbFile], { encoding: 'utf8' });
    try { return JSON.parse(res.stdout); } catch (e) { return { ok: false, error: 'parse: ' + (res.stdout || '').slice(0, 200) + (res.stderr || '').slice(0, 200) }; }
  };
  const metaGood = evalMeta({ schema_contract: { path: 'database/schema-contract.json', sha256: sha256(cRaw) } });
  check('schema metadata: valid manifest-bound contract evaluates ok',
    metaGood.ok === true && metaGood.contract_status === 'present', JSON.stringify(metaGood));
  const metaNoRecord = evalMeta({ schema_contract: null });
  check('schema metadata: contract file present but manifest records none -> invalid',
    metaNoRecord.ok === false && metaNoRecord.error === 'contract_schema_contract_not_in_manifest', JSON.stringify(metaNoRecord));
  const metaBadDigest = evalMeta({ schema_contract: { path: 'database/schema-contract.json', sha256: '0'.repeat(64) } });
  check('schema metadata: manifest digest mismatch -> invalid',
    metaBadDigest.ok === false && metaBadDigest.error === 'contract_schema_contract_manifest_mismatch', JSON.stringify(metaBadDigest));
  const metaBadPath = evalMeta({ schema_contract: { path: 'database/other.json', sha256: sha256(cRaw) } });
  check('schema metadata: manifest record with wrong path -> invalid',
    metaBadPath.ok === false && metaBadPath.error === 'contract_schema_contract_manifest_record_invalid', JSON.stringify(metaBadPath));
  fs.unlinkSync(path.join(metaDir, 'database', 'schema-contract.json'));
  const metaGone = evalMeta({ schema_contract: { path: 'database/schema-contract.json', sha256: sha256(cRaw) } });
  check('schema metadata: manifest records a contract whose file is missing -> invalid',
    metaGone.ok === false && metaGone.error === 'contract_schema_contract_missing_from_release', JSON.stringify(metaGone));
  const metaLegacy = evalMeta({});
  check('schema metadata: legacy manifest without contract key and no file -> absent, schema.sql still checked',
    metaLegacy.contract_status === 'absent' && metaLegacy.schema_sql_status === 'ok' && metaLegacy.ok === true,
    JSON.stringify(metaLegacy));

  // --- L) wrong schema (a table the release's schema.sql declares is missing) ---
  // Rename (not drop) so the disposable DB can be restored for the later
  // scenarios; the release's schema declares `homepage_deals`, which is now
  // absent under that name.
  dbFix(dbFile, 'ALTER TABLE homepage_deals RENAME TO homepage_deals_hidden');
  const scWrong = cli(['schema-check', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: wrong schema (missing required table) reported by schema-check',
    scWrong.code !== 0 && scWrong.json.missing.some((m) => /homepage_deals: table missing/.test(m)),
    scWrong.stdout + scWrong.stderr);
  const actWrongSchema = cli(['activate', '--sha=' + sha4b, '--root=' + root, '--json']);
  check('schema: wrong schema rejects activation as schema_check_failed; active release preserved',
    actWrongSchema.code !== 0 && actWrongSchema.json.error_kind === 'schema_check_failed'
    && /homepage_deals: table missing/.test(actWrongSchema.json.message || '')
    && readState(root).active_sha === shaNoContract && readState(root).status === 'active',
    actWrongSchema.stdout + actWrongSchema.stderr);
  dbFix(dbFile, 'ALTER TABLE homepage_deals_hidden RENAME TO homepage_deals');
  const scRestored = cli(['schema-check', '--sha=' + shaNoContract, '--root=' + root, '--json']);
  check('schema: renaming the table back restores a clean schema-check',
    scRestored.code === 0 && scRestored.json.schema_ok === true, scRestored.stdout + scRestored.stderr);

  // --- M) inaccessible DB at deploy time: fail-closed BEFORE close (no defer) ---
  // Restore the serving baseline first so the pre-close behaviour is observable.
  const reactM = ensureActive(root, shaNoContract);
  check('schema: baseline active again before the DB-inaccessible scenario',
    reactM.code === 0 && readState(root).status === 'active' && readState(root).active_sha === shaNoContract,
    reactM.stdout + reactM.stderr);
  const shaDbDown = makeSha('SCHEMA-DBDOWN');
  const artDbDown = registerArtifact(registry, shaDbDown, { mutate: releaseMarker('SCHEMA-DBDOWN') });
  const beforeDown = readState(root);
  const downRes = withBrokenSharedConfig(root, () => cli(['deploy', '--sha=' + shaDbDown, '--artifact=' + artDbDown.file, '--root=' + root, '--json']));
  check('schema: inaccessible DB fails closed BEFORE closing the running release (schema_check_failed, no defer)',
    downRes.code !== 0 && downRes.json && downRes.json.error_kind === 'schema_check_failed'
    && /database is not reachable for the schema check/.test(String(downRes.json.message || '')),
    downRes.stdout + downRes.stderr);
  state = readState(root);
  check('schema: pre-close DB failure leaves the active release unchanged (same state revision, still serving)',
    state.status === 'active' && state.active_sha === shaNoContract
    && state.revision === beforeDown.revision
    && state.last_error === null,
    JSON.stringify({ s: state.status, a: state.active_sha, rev: state.revision, before: beforeDown.revision }));
  check('schema: site still serves 200 after the pre-close DB-inaccessible deploy failure',
    httpRequest(docroot, '/').status === 200);
  check('schema: DB-inaccessible deploy did not install the candidate release',
    !fs.existsSync(path.join(root, 'releases', shaDbDown)));

  // --- N) DB lost AFTER the pre-close probe and BEFORE the health check ---
  // Deterministic injection: hold the deploy at deploy_started (state is
  // deploying, site closed for the maintenance window), break the shared
  // config while it is held, then let it continue. The preflight fails closed
  // with schema_check_failed; the site stays closed/failed and the release is
  // never active. (A deploy that is already in its maintenance window cannot
  // "keep serving"; what it must never do is activate an unverified release.)
  const shaMidLoss = makeSha('SCHEMA-MIDLOSS');
  const artMidLoss = registerArtifact(registry, shaMidLoss, { mutate: releaseMarker('SCHEMA-MIDLOSS') });
  const sharedCfgFile = path.join(root, 'shared', 'config.local.php');
  const goodCfg = fs.readFileSync(sharedCfgFile, 'utf8');
  const badCfg = goodCfg.replace(/sqlite:[^']*/, 'sqlite:/nonexistent-dir/gisoo-missing.sqlite');
  const heldMid = cliAsync(['deploy', '--sha=' + shaMidLoss, '--artifact=' + artMidLoss.file, '--root=' + root, '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_TEST_HOLD_STAGE: 'deploy_started',
    GISOO_RELEASE_TEST_HOLD_MS: '6000',
  });
  let sawDeploying = false;
  for (let i = 0; i < 200; i++) {
    await sleep(50);
    try {
      const st = readState(root);
      if (st.status === 'deploying' && st.stage === 'preparing') { sawDeploying = true; break; }
    } catch (e) { /* state being replaced */ }
  }
  check('schema: mid-deploy hold reached (maintenance window open, site closed)', sawDeploying);
  fs.writeFileSync(sharedCfgFile, badCfg);
  let midRes;
  try {
    midRes = await waitForExit(heldMid, 90000);
  } finally {
    fs.writeFileSync(sharedCfgFile, goodCfg);
  }
  check('schema: DB lost during the deploy window fails closed as schema_check_failed (never activates)',
    midRes.code !== 0 && midRes.json && midRes.json.error_kind === 'schema_check_failed'
    && /database is not reachable for the schema check/.test(String(midRes.json.message || '')),
    midRes.stdout + midRes.stderr);
  state = readState(root);
  check('schema: DB loss inside the maintenance window leaves state failed/closed and the candidate never active',
    state.status === 'failed' && state.active_sha === null && state.stage === 'schema_check_failed'
    && state.last_error && state.last_error.stage === 'schema_check_failed'
    && httpRequest(docroot, '/').status === 503,
    JSON.stringify({ s: state.status, a: state.active_sha, st: state.stage }));
  check('schema: outage report on mid-deploy DB loss is honest (no health-ok/"serving" claim)',
    state.health && state.health.ok === false
    && state.health.schema_error && /database_unavailable_for_schema_check/.test(String(state.health.schema_error))
    && !/SECRET_TOKEN_SHOULD_NOT_LEAK/.test(JSON.stringify(state) + midRes.stdout),
    JSON.stringify(state.health));
  const recoverMid = cli(['recover', '--root=' + root, '--json']);
  check('schema: recover after mid-deploy DB loss keeps the site closed (no auto-open)',
    recoverMid.code === 0 && readState(root).status === 'failed' && httpRequest(docroot, '/').status === 503,
    recoverMid.stdout + recoverMid.stderr);
  // Restoring the healthy baseline must still work after the outage.
  const reactN = cli(['activate', '--sha=' + shaNoContract, '--root=' + root, '--json']);
  check('schema: baseline activates again after the outage once the config is back',
    reactN.code === 0 && reactN.json.result === 'activated' && httpRequest(docroot, '/').status === 200,
    reactN.stdout + reactN.stderr);
}

async function testCombinedPrArtifact(registry) {
  console.log('\n[test] REAL combined PR #65 + PR #66 artifact: schema definition enforced without an explicit contract rule');
  const combinedDir = mkTmp('combined-src-');
  const built = buildCombinedSource(combinedDir);
  if (!built.ok) {
    skip('combined artifact: build combined PR #65 + PR #66 source tree from git objects', built.reason);
    return;
  }
  console.log('  INFO combined tree ' + built.tree + ' (' + built.files + ' files)');

  // --- 1) Structure + digests of the REAL combined artifact ---
  const schemaPath = path.join(combinedDir, 'database', 'schema.sql');
  const contractPath = path.join(combinedDir, 'database', 'schema-contract.json');
  const migrationPath = path.join(combinedDir, 'database', 'migrations', '2026_12_12_0001_phase4b_inventory_version.sql');
  const schemaText = fs.readFileSync(schemaPath, 'utf8');
  const contractText = fs.readFileSync(contractPath, 'utf8');
  const schemaDigest = sha256(schemaText);
  const contractDigest = sha256(contractText);
  check('combined artifact: schema.sql is the exact PR #66 file (digest pinned)',
    schemaDigest === COMBINED_PINNED['database/schema.sql'].sha256, 'digest=' + schemaDigest);
  check('combined artifact: schema.sql declares inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0 right after stock',
    /`stock` INT UNSIGNED NOT NULL DEFAULT 0,\n  `inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0,/.test(schemaText),
    (schemaText.match(/`stock`[^\n]*\n[^\n]*/) || [''])[0]);
  check('combined artifact: schema-contract.json is the PR #65 contract (digest pinned)',
    contractDigest === COMBINED_PINNED['database/schema-contract.json'].sha256, 'digest=' + contractDigest);
  let contractJson = null;
  try { contractJson = JSON.parse(contractText); } catch (e) { /* checked below */ }
  check('combined artifact: the shipped contract has NO explicit inventory_version rule (strictness must come from schema.sql)',
    contractJson !== null
    && Array.isArray(contractJson.requires)
    && contractJson.release === 'storefront-baseline'
    && contractJson.requires.length === 15
    && !contractJson.requires.some((r) => r && r.column === 'inventory_version'),
    contractText.slice(0, 200));
  check('combined artifact: PR #66 operator migration file present (idempotent additive ALTER)',
    fs.existsSync(migrationPath)
    && sha256(fs.readFileSync(migrationPath, 'utf8')) === COMBINED_PINNED['database/migrations/2026_12_12_0001_phase4b_inventory_version.sql'].sha256,
    migrationPath);
  check('combined artifact: src/config.php is the PR #65 version (literal GISOO_SHARED_CONFIG required by verifyRelease)',
    fs.readFileSync(path.join(combinedDir, 'src', 'config.php'), 'utf8') === fs.readFileSync(path.join(REPO, 'src', 'config.php'), 'utf8'));

  // --- 2) The artifact built from the combined tree verifies and binds the contract digest ---
  const shaCombined = makeSha('COMBINED-PR65-PR66');
  const artCombined = registerArtifact(registry, shaCombined, {
    sourceDir: combinedDir,
    mutate: releaseMarker('COMBINED'),
  });
  const pre4bSource = getPre4bBaselineSource();
  const site = initSite({ schemaFile: path.join(pre4bSource, 'database', 'schema.sql') });
  const { root, docroot } = site;
  const dbFile = path.join(root, 'legacy-fixture.sqlite');

  // Serving baseline from PR #65 (schema.sql WITHOUT inventory_version).
  const shaOld = makeSha('COMBINED-OLD');
  const artOld = registerArtifact(registry, shaOld, {
    sourceDir: pre4bSource,
    mutate: releaseMarker('COMBINED-OLD'),
  });
  const depOld = cli(['deploy', '--sha=' + shaOld, '--artifact=' + artOld.file, '--root=' + root, '--json']);
  check('combined: baseline release deploys on the pre-4B disposable DB',
    depOld.code === 0 && depOld.json.result === 'deployed' && httpRequest(docroot, '/').status === 200,
    depOld.stdout + depOld.stderr);

  const prepCombined = cli(['prepare', '--sha=' + shaCombined, '--artifact=' + artCombined.file, '--root=' + root, '--json']);
  check('combined: real combined artifact prepares (build-time schema.sql/contract cross-check passes)',
    prepCombined.code === 0 && prepCombined.json.result === 'prepared', prepCombined.stdout + prepCombined.stderr);
  const combinedManifest = readJson(path.join(root, 'releases', shaCombined, 'release.json'));
  check('combined: manifest binds the PR #65 contract digest (sha256 of the installed file)',
    combinedManifest.schema_contract
    && combinedManifest.schema_contract.path === 'database/schema-contract.json'
    && combinedManifest.schema_contract.sha256 === contractDigest
    && sha256(fs.readFileSync(path.join(root, 'releases', shaCombined, 'database', 'schema-contract.json'), 'utf8')) === contractDigest,
    JSON.stringify(combinedManifest.schema_contract));
  check('combined: installed release has database/schema.sql declaring inventory_version and no extra rule in the contract',
    fs.readFileSync(path.join(root, 'releases', shaCombined, 'database', 'schema.sql'), 'utf8').includes('`inventory_version` BIGINT UNSIGNED NOT NULL DEFAULT 0'));

  // --- 3) Disposable DB matrix for the real combined artifact (no explicit contract rule!) ---
  // 3a) column missing → schema.sql definition check must fail (Finding 1 fix)
  const scMissing = cli(['schema-check', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: schema-check fails with column missing even though the contract has no inventory_version rule',
    scMissing.code !== 0 && scMissing.json.result === 'failed'
    && scMissing.json.contract_status === 'present'
    && scMissing.json.missing.some((m) => /products\.inventory_version: column missing/.test(m))
    && scMissing.json.checked > 0,
    scMissing.stdout + scMissing.stderr);

  // 3b) activate rejected before cutover, active release preserved
  const stateBefore = readState(root);
  const actMissing = cli(['activate', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: activate rejected as schema_check_failed before cutover; baseline preserved',
    actMissing.code !== 0 && actMissing.json.error_kind === 'schema_check_failed'
    && /products\.inventory_version: column missing/.test(actMissing.json.message || '')
    && readState(root).active_sha === shaOld
    && readState(root).revision === stateBefore.revision
    && httpRequest(docroot, '/').status === 200
    && httpRequest(docroot, '/').text.includes('GISOO-TEST-RELEASE:COMBINED-OLD'),
    actMissing.stdout + actMissing.stderr);

  // 3c) deploy rejected in the maintenance window, never active, honest failure record
  const depMissing = cli(['deploy', '--sha=' + shaCombined, '--artifact=' + artCombined.file, '--root=' + root, '--json']);
  check('combined: deploy of the combined artifact without the column fails as schema_check_failed',
    depMissing.code !== 0 && depMissing.json.error_kind === 'schema_check_failed'
    && /products\.inventory_version: column missing/.test(depMissing.json.message || ''),
    depMissing.stdout + depMissing.stderr);
  let state = readState(root);
  check('combined: failed deploy is failed/closed at schema_check_failed, combined release never active',
    state.status === 'failed' && state.active_sha === null && state.stage === 'schema_check_failed'
    && state.health && state.health.ok === false
    && Array.isArray(state.health.schema_missing)
    && state.health.schema_missing.some((m) => /products\.inventory_version: column missing/.test(m)),
    JSON.stringify({ s: state.status, a: state.active_sha, h: state.health && state.health.schema_missing }));
  check('combined: site 503 after the failed combined deploy (never opened)', httpRequest(docroot, '/').status === 503);
  let dropAbsent = false;
  try { dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version'); } catch (e) { dropAbsent = true; }
  check('combined: verification ran no migration (column still absent after the failed deploy)', dropAbsent);
  const reactOld = cli(['activate', '--sha=' + shaOld, '--root=' + root, '--json']);
  check('combined: baseline reactivates after the failed combined deploy',
    reactOld.code === 0 && reactOld.json.result === 'activated' && httpRequest(docroot, '/').status === 200,
    reactOld.stdout + reactOld.stderr);

  // 3d) wrong type: INT (signed)
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version INT NOT NULL DEFAULT 0');
  const scType = cli(['schema-check', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: wrong type INT rejected against the schema.sql declaration (no contract rule involved)',
    scType.code !== 0 && scType.json.missing.some((m) => /products\.inventory_version: type INT does not match declared BIGINT UNSIGNED/.test(m)),
    scType.stdout + scType.stderr);
  const actType = cli(['activate', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: activate with wrong type rejected as schema_check_failed; baseline preserved',
    actType.code !== 0 && actType.json.error_kind === 'schema_check_failed'
    && readState(root).active_sha === shaOld && readState(root).status === 'active'
    && httpRequest(docroot, '/').status === 200,
    actType.stdout + actType.stderr);

  // 3e) wrong unsigned flag: BIGINT (signed)
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT NOT NULL DEFAULT 0');
  const scUnsigned = cli(['schema-check', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: wrong UNSIGNED flag rejected (BIGINT vs declared BIGINT UNSIGNED)',
    scUnsigned.code !== 0 && scUnsigned.json.missing.some((m) => /products\.inventory_version: type BIGINT does not match declared BIGINT UNSIGNED/.test(m)),
    scUnsigned.stdout + scUnsigned.stderr);

  // 3f) nullable mismatch
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NULL DEFAULT 0');
  const scNullable = cli(['schema-check', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: nullable mismatch rejected (column is NULL-able)',
    scNullable.code !== 0 && scNullable.json.missing.some((m) => /products\.inventory_version: nullable mismatch \(actual nullable\)/.test(m)),
    scNullable.stdout + scNullable.stderr);

  // 3g) wrong default
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 5');
  const scDefault = cli(['schema-check', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: wrong default rejected (5 vs declared 0)',
    scDefault.code !== 0 && scDefault.json.missing.some((m) => /products\.inventory_version: default mismatch \(actual 5\)/.test(m)),
    scDefault.stdout + scDefault.stderr);

  // 3h) correct definition, exactly as the PR #66 migration adds it
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0');
  const scOk = cli(['schema-check', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: schema-check passes once the column matches the PR #66 definition exactly',
    scOk.code === 0 && scOk.json.result === 'ok' && scOk.json.schema_ok === true && scOk.json.checked > 0,
    scOk.stdout + scOk.stderr);
  const depOk = cli(['deploy', '--sha=' + shaCombined, '--artifact=' + artCombined.file, '--root=' + root, '--json']);
  check('combined: real combined artifact deploys when the column exists (app renders, health ok)',
    depOk.code === 0 && depOk.json.result === 'deployed'
    && depOk.json.health && depOk.json.health.ok === true
    && depOk.json.health.has_html === true && depOk.json.health.has_sha_assets === true
    && depOk.json.health.schema_contract_status === 'present'
    && depOk.json.health.schema_contract_sha256 === contractDigest
    && depOk.json.health.schema_sql_status === 'ok'
    && depOk.json.health.schema_contract_ok === true
    && Array.isArray(depOk.json.health.schema_missing) && depOk.json.health.schema_missing.length === 0,
    depOk.stdout + depOk.stderr);
  const homeCombined = httpRequest(docroot, '/');
  check('combined: site serves the combined PR #65 + PR #66 release (200, release marker, SHA-pinned assets)',
    homeCombined.status === 200
    && homeCombined.text.includes('GISOO-TEST-RELEASE:COMBINED')
    && homeCombined.text.includes('/assets/' + shaCombined + '/'),
    'status=' + homeCombined.status);

  // --- 4) Old release stays healthy on a DB that has the extra column (rollback safety) ---
  const rbOld = cli(['rollback', '--sha=' + shaOld, '--root=' + root, '--json']);
  check('combined: rollback from the combined release to the older release succeeds while the 4B column exists',
    rbOld.code === 0 && rbOld.json.result === 'rolled_back'
    && rbOld.json.health && rbOld.json.health.ok === true
    && rbOld.json.health.schema_sql_status === 'ok'
    && Array.isArray(rbOld.json.health.schema_missing) && rbOld.json.health.schema_missing.length === 0,
    rbOld.stdout + rbOld.stderr);
  const homeRb = httpRequest(docroot, '/');
  check('combined: older release serves 200 on the DB with the extra column',
    homeRb.status === 200 && homeRb.text.includes('GISOO-TEST-RELEASE:COMBINED-OLD'));
  const reactCombined = cli(['activate', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: combined release re-activates cleanly after rollback',
    reactCombined.code === 0 && reactCombined.json.result === 'activated'
    && reactCombined.json.health.ok === true,
    reactCombined.stdout + reactCombined.stderr);

  // --- 5) Strictness does not depend on the contract file: removal still enforces schema.sql ---
  const shaNoContract = makeSha('COMBINED-NOCONTRACT');
  const artNoContract = registerArtifact(registry, shaNoContract, {
    sourceDir: combinedDir,
    mutate: (dest) => {
      releaseMarker('COMBINED-NOCONTRACT')(dest);
      fs.unlinkSync(path.join(dest, 'database', 'schema-contract.json'));
    },
  });
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 5');
  const prepNC = cli(['prepare', '--sha=' + shaNoContract, '--artifact=' + artNoContract.file, '--root=' + root, '--json']);
  check('combined: contract-less variant of the combined artifact prepares (contract absent)',
    prepNC.code === 0 && prepNC.json.result === 'prepared' && prepNC.json.schema_contract === null,
    prepNC.stdout + prepNC.stderr);
  const scNC = cli(['schema-check', '--sha=' + shaNoContract, '--root=' + root, '--json']);
  check('combined: contract-less variant still rejects the wrong default from schema.sql',
    scNC.code !== 0 && scNC.json.contract_status === 'absent'
    && scNC.json.missing.some((m) => /products\.inventory_version: default mismatch \(actual 5\)/.test(m)),
    scNC.stdout + scNC.stderr);
  dbFix(dbFile, 'ALTER TABLE products DROP COLUMN inventory_version');
  dbFix(dbFile, 'ALTER TABLE products ADD COLUMN inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0');
  const actNC = cli(['activate', '--sha=' + shaNoContract, '--root=' + root, '--json']);
  check('combined: contract-less variant activates once the column matches schema.sql exactly',
    actNC.code === 0 && actNC.json.result === 'activated'
    && actNC.json.health.schema_contract_status === 'absent'
    && actNC.json.health.schema_sql_status === 'ok'
    && actNC.json.health.schema_contract_ok === true,
    actNC.stdout + actNC.stderr);
  const reactFinal = cli(['activate', '--sha=' + shaCombined, '--root=' + root, '--json']);
  check('combined: digest-bound combined release re-activates last (final state: active, serving)',
    reactFinal.code === 0 && readState(root).active_sha === shaCombined
    && readState(root).status === 'active' && httpRequest(docroot, '/').status === 200,
    reactFinal.stdout + reactFinal.stderr);
}

async function testConcurrentDeploys(registry, site, shaActive) {
  console.log('\n[test] two concurrent deploys');
  const { root } = site;
  // Restore a serving state to begin.
  const act = ensureActive(root, shaActive);
  if (act.code !== 0) throw new Error('activate baseline failed: ' + act.stdout + act.stderr);

  const shaB = makeSha('B');
  const artB = registerArtifact(registry, shaB, { mutate: releaseMarker('B') });
  const shaC = makeSha('C');
  const artC = registerArtifact(registry, shaC, { mutate: releaseMarker('C') });

  const holdEnv = {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_TEST_HOLD_STAGE: 'downloading',
    GISOO_RELEASE_TEST_HOLD_MS: '20000',
  };
  const first = cliAsync(['deploy', '--sha=' + shaB, '--artifact=' + artB.file, '--root=' + root, '--json'], holdEnv);
  let sawLock = false;
  for (let i = 0; i < 400; i++) {
    await sleep(50);
    try {
      const st = readState(root);
      if (st.status === 'deploying' && st.stage === 'downloading') { sawLock = true; break; }
    } catch (e) { /* file being replaced */ }
  }
  check('first deploy entered deploying state', sawLock);

  const during = cli(['status', '--root=' + root, '--json']);
  check('status CLI during deploy shows deploying + lock held', during.json && during.json.status === 'deploying' && during.json.lock_held === true, during.stdout);

  const duringReq = httpRequest(site.docroot, '/');
  check('request during deploy is not served (503)', duringReq.status === 503, 'status=' + duringReq.status);
  const duringStatus = JSON.parse(httpRequest(site.docroot, '/deploy-status.json').text);
  check('status.json during deploy says deploying (not active, not serving)', duringStatus.status === 'deploying' && duringStatus.serving === false, JSON.stringify(duringStatus));

  const second = cli(['deploy', '--sha=' + shaC, '--artifact=' + artC.file, '--root=' + root, '--json']);
  check('second concurrent deploy rejected with lock_busy (exit 3)', second.code === 3 && second.json && second.json.error_kind === 'lock_busy', 'code=' + second.code + ' ' + second.stdout + second.stderr);

  const firstResult = await waitForExit(first);
  check('first deploy completes after hold', firstResult.code === 0 && firstResult.json && firstResult.json.result === 'deployed' && firstResult.json.sha === shaB, firstResult.stdout + firstResult.stderr);
  const state = readState(root);
  check('state active SHA B after concurrent race', state.status === 'active' && state.active_sha === shaB, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('release C was never installed', !fs.existsSync(path.join(root, 'releases', shaC)));
  const lockProbe = cli(['status', '--root=' + root, '--json']);
  check('lock released after deploy', lockProbe.json && lockProbe.json.lock_held === false);
  return { shaB };
}

async function testConcurrentRequestPinning(registry, site, shaB) {
  console.log('\n[test] in-flight request is pinned to one release across activation');
  const { root, docroot } = site;
  const shaC = makeSha('C');
  const artC = registerArtifact(registry, shaC, { mutate: releaseMarker('C') });

  const markerFile = path.join(tmpBase, 'gate-marker.txt');
  if (fs.existsSync(markerFile)) fs.unlinkSync(markerFile);
  const held = httpRequestAsync(docroot, '/', {
    env: {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_GATE_TEST_HOLD_MS: '3500',
      GISOO_GATE_TEST_MARKER: markerFile,
    },
  });
  const sawMarker = await waitForFile(markerFile, 15000);
  check('held request pinned to release B', sawMarker && fs.readFileSync(markerFile, 'utf8').trim() === shaB, fs.existsSync(markerFile) ? fs.readFileSync(markerFile, 'utf8') : 'no marker');

  const deployC = await cliAsync(['deploy', '--sha=' + shaC, '--artifact=' + artC.file, '--root=' + root, '--json']);
  check('deploy C during in-flight request succeeds', deployC.code === 0 && deployC.json && deployC.json.result === 'deployed' && deployC.json.sha === shaC, deployC.stdout + deployC.stderr);

  const heldResponse = await waitForExit(held, 40000);
  check('held request completes 200', heldResponse.status === 200, 'status=' + heldResponse.status);
  check('held request body is entirely release B', heldResponse.text.includes('GISOO-TEST-RELEASE:B') && !heldResponse.text.includes('GISOO-TEST-RELEASE:C'), 'hasB=' + heldResponse.text.includes('GISOO-TEST-RELEASE:B') + ' hasC=' + heldResponse.text.includes('GISOO-TEST-RELEASE:C'));
  check('held request asset URLs pinned to SHA B', heldResponse.text.includes('/assets/' + shaB + '/css/style.css') && !heldResponse.text.includes('/assets/' + shaC + '/'), '');

  const pinnedCss = httpRequest(docroot, '/assets/' + shaB + '/css/style.css');
  check('pinned asset B still served from release B after switch', pinnedCss.status === 200 && pinnedCss.text.includes('GISOO-TEST-RELEASE:B') && !pinnedCss.text.includes('GISOO-TEST-RELEASE:C'), 'status=' + pinnedCss.status);
  const newCss = httpRequest(docroot, '/assets/' + shaC + '/css/style.css');
  check('new active release C css served', newCss.status === 200 && newCss.text.includes('GISOO-TEST-RELEASE:C'));
  const nowHome = httpRequest(docroot, '/');
  check('new requests after switch render release C', nowHome.status === 200 && nowHome.text.includes('GISOO-TEST-RELEASE:C') && nowHome.text.includes('/assets/' + shaC + '/'));
  return { shaC };
}

async function testFailedAndInterruptedDeploy(registry, site, shaC) {
  console.log('\n[test] failed deploy, interrupted deploy, recovery, rollback and tamper detection');
  const { root, docroot } = site;

  // 1) Verification failure: artifact built for a different SHA's root.
  const shaBad = makeSha('BAD');
  const artWrong = registerArtifact(registry, shaBad, { mutate: releaseMarker('BAD'), prefixOverride: 'gisoo-ahvaz-' + makeSha('OTHER') });
  const failed = cli(['deploy', '--sha=' + shaBad, '--artifact=' + artWrong.file, '--root=' + root, '--json']);
  check('wrong-root artifact deploy fails', failed.code !== 0 && failed.json && failed.json.result === 'failed', failed.stdout + failed.stderr);
  let state = readState(root);
  check('failure leaves site closed (not auto-reopened)', state.status === 'failed' && state.active_sha === null, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('failure keeps previous_sha for rollback', state.previous_sha === shaC, 'previous=' + state.previous_sha);
  check('failure records last_error with stage', state.last_error && typeof state.last_error.stage === 'string', JSON.stringify(state.last_error));
  let r = httpRequest(docroot, '/');
  check('site returns 503 after failed deploy', r.status === 503, 'status=' + r.status);
  let sj = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json honest after failure', sj.status === 'failed' && sj.active_sha === null && sj.serving === false, JSON.stringify(sj));
  check('bad release not installed', !fs.existsSync(path.join(root, 'releases', shaBad)));

  // 2) Interrupted deploy: process dies mid-activation.
  const shaD = makeSha('D');
  const artD = registerArtifact(registry, shaD, { mutate: releaseMarker('D') });
  const crashed = cli(['deploy', '--sha=' + shaD, '--artifact=' + artD.file, '--root=' + root, '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_FAILPOINT: 'crash_during_activate',
  });
  check('crashing deploy exits abnormally', crashed.code === 87, 'code=' + crashed.code + ' ' + crashed.stderr);
  state = readState(root);
  check('on-disk state stuck in activating', state.status === 'activating', state.status);
  const stAfterCrash = cli(['status', '--root=' + root, '--json']);
  check('status CLI reports interrupted + lock free', stAfterCrash.json && stAfterCrash.json.status === 'interrupted' && stAfterCrash.json.lock_held === false && stAfterCrash.json.active_sha === null, stAfterCrash.stdout);
  sj = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json reports interrupted', sj.status === 'interrupted' && sj.serving === false, JSON.stringify(sj));
  r = httpRequest(docroot, '/');
  check('site returns 503 after interruption', r.status === 503, 'status=' + r.status);

  const rec = cli(['recover', '--root=' + root, '--json']);
  check('recover succeeds', rec.code === 0 && rec.json && rec.json.result === 'recovered', rec.stdout + rec.stderr);
  state = readState(root);
  check('recover marks failed and keeps site closed', state.status === 'failed' && state.stage === 'recovered_from_interruption' && state.active_sha === null, JSON.stringify({ s: state.status, st: state.stage }));
  check('recover cleans staging dir', fs.readdirSync(path.join(root, 'staging')).length === 0);

  // 3) Rollback with health gate: verify + health + reactivate previously installed C.
  const rb = cli(['rollback', '--sha=' + shaC, '--root=' + root, '--json']);
  check('rollback to C succeeds (verify + health)', rb.code === 0 && rb.json && rb.json.result === 'rolled_back' && rb.json.sha === shaC && rb.json.health && rb.json.health.ok === true, rb.stdout + rb.stderr);
  state = readState(root);
  check('state active C after rollback', state.status === 'active' && state.active_sha === shaC, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('rollback recorded', state.last_rollback && state.last_rollback.to === shaC, JSON.stringify(state.last_rollback));
  r = httpRequest(docroot, '/');
  check('site 200 again after rollback', r.status === 200 && r.text.includes('GISOO-TEST-RELEASE:C'), 'status=' + r.status);
  sj = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json active C after rollback', sj.status === 'active' && sj.active_sha === shaC && sj.serving === true && sj.health_ok === true, JSON.stringify(sj));

  // 4) Activation of a tampered release must fail without disturbing active C.
  const shaE = makeSha('E');
  const artE = registerArtifact(registry, shaE, { mutate: releaseMarker('E') });
  const prep = cli(['prepare', '--sha=' + shaE, '--artifact=' + artE.file, '--root=' + root, '--json']);
  check('prepare installs E without changing active site', prep.code === 0 && prep.json && prep.json.result === 'prepared' && prep.json.status === 'active', prep.stdout + prep.stderr);
  check('prepare did not change active state', readState(root).active_sha === shaC);
  fs.appendFileSync(path.join(root, 'releases', shaE, 'src', 'views', 'pages', 'home.php'), '\n<!-- TAMPERED -->\n');
  const tamperedStatus = cli(['status', '--root=' + root, '--json']);
  check('status detects tampered non-active release as invalid', tamperedStatus.json.releases.some((x) => x.sha === shaE && x.valid === false));
  const actE = cli(['activate', '--sha=' + shaE, '--root=' + root, '--json']);
  check('activate tampered release refused', actE.code !== 0 && actE.json && actE.json.result === 'failed', actE.stdout + actE.stderr);
  state = readState(root);
  check('active C undisturbed after refused activation', state.status === 'active' && state.active_sha === shaC, JSON.stringify({ s: state.status, a: state.active_sha }));
  r = httpRequest(docroot, '/');
  check('site still 200 C after refused activation', r.status === 200 && r.text.includes('GISOO-TEST-RELEASE:C'));

  // 5) Operator close.
  const close = cli(['close', '--root=' + root, '--json']);
  check('operator close succeeds', close.code === 0 && close.json && close.json.result === 'closed', close.stdout);
  r = httpRequest(docroot, '/');
  check('site 503 after operator close', r.status === 503, 'status=' + r.status);
  sj = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json closed after operator close', sj.status === 'closed' && sj.serving === false, JSON.stringify(sj));

  // 6) Deploy-stage failpoints at each stage: every one keeps the site closed.
  const shaF = makeSha('FAILSTAGES');
  const artF = registerArtifact(registry, shaF, { mutate: releaseMarker('FAILSTAGES') });
  for (const failpoint of ['after_download', 'after_provenance', 'during_extract', 'after_verify', 'after_install', 'before_activate', 'during_activate']) {
    // Reopen C first so each failed deploy starts from a serving state, then
    // asserts that the failure after close leaves the site closed.
    const reopen = ensureActive(root, shaC);
    if (reopen.code !== 0) throw new Error('reopen C failed: ' + reopen.stdout + reopen.stderr);
    const failRes = cli(['deploy', '--sha=' + shaF, '--artifact=' + artF.file, '--root=' + root, '--json'], {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_RELEASE_FAILPOINT: failpoint,
    });
    const st = readState(root);
    const closed = httpRequest(docroot, '/').status === 503;
    check('deploy failpoint ' + failpoint + ' fails closed (state failed, site 503)',
      failRes.code !== 0 && failRes.json && failRes.json.result === 'failed' && st.status === 'failed' && st.active_sha === null && closed,
      'code=' + failRes.code + ' state=' + st.status + '/' + st.active_sha + ' closed=' + closed + ' out=' + failRes.stdout.slice(0, 160));
  }
  // Leave the site serving C again for later tests.
  const reopenFinal = ensureActive(root, shaC);
  check('site serving C restored after failpoint matrix', reopenFinal.code === 0 && httpRequest(docroot, '/').status === 200, reopenFinal.stdout + reopenFinal.stderr);
  return { shaE };
}

async function testArtifactSafety(registry) {
  console.log('\n[test] artifact verification: secrets, uploads, malformed archives, symlinks');
  const { root, docroot } = initSite();

  // Artifact containing config.local.php
  const sha1 = makeSha('with-config');
  const art1 = registerArtifact(registry, sha1, { mutate: (dest) => {
    fs.writeFileSync(path.join(dest, 'config', 'config.local.php'), "<?php return ['secret' => 'LEAK'];\n");
  } });
  const d1 = cli(['prepare', '--sha=' + sha1, '--artifact=' + art1.file, '--root=' + root, '--json']);
  check('artifact with config.local.php rejected', d1.code !== 0 && d1.json && d1.json.error_kind === 'verification_failed', d1.stdout + d1.stderr);
  check('rejected config.local.php release not installed', !fs.existsSync(path.join(root, 'releases', sha1)));

  // Artifact containing a real upload
  const sha2 = makeSha('with-upload');
  const art2 = registerArtifact(registry, sha2, { mutate: (dest) => {
    fs.writeFileSync(path.join(dest, 'public', 'uploads', 'customer-receipt.jpg'), 'fake-image-bytes');
  } });
  const d2 = cli(['prepare', '--sha=' + sha2, '--artifact=' + art2.file, '--root=' + root, '--json']);
  check('artifact with real upload rejected', d2.code !== 0 && d2.json && d2.json.error_kind === 'verification_failed', d2.stdout + d2.stderr);
  check('rejected upload release not installed', !fs.existsSync(path.join(root, 'releases', sha2)));

  // Artifact containing .env
  const sha3 = makeSha('with-env');
  const art3 = registerArtifact(registry, sha3, { mutate: (dest) => {
    fs.writeFileSync(path.join(dest, '.env'), 'DB_PASS=leak\n');
  } });
  const d3 = cli(['prepare', '--sha=' + sha3, '--artifact=' + art3.file, '--root=' + root, '--json']);
  check('artifact with .env rejected', d3.code !== 0 && d3.json && d3.json.error_kind === 'verification_failed', d3.stdout + d3.stderr);

  // Artifact from an older application tree that cannot read shared config.
  const shaOldApp = makeSha('old-app');
  const artOldApp = registerArtifact(registry, shaOldApp, { mutate: (dest) => {
    const f = path.join(dest, 'src', 'config.php');
    fs.writeFileSync(f, fs.readFileSync(f, 'utf8').replace(/GISOO_SHARED_CONFIG/g, 'GISOO_OLD_MARKER'));
  } });
  const dOld = cli(['prepare', '--sha=' + shaOldApp, '--artifact=' + artOldApp.file, '--root=' + root, '--json']);
  check('artifact without release-config support rejected', dOld.code !== 0 && dOld.json && dOld.json.error_kind === 'verification_failed', dOld.stdout + dOld.stderr);
  check('incompatible artifact not installed', !fs.existsSync(path.join(root, 'releases', shaOldApp)));

  // Malformed zip (registered commit exists but archive bytes are not a zip).
  const sha4 = makeSha('malformed');
  const badZip = path.join(tmpBase, 'malformed.zip');
  fs.writeFileSync(badZip, 'this is not a zip archive');
  writeRegistry({ ...registry, commits: { ...registry.commits, [sha4]: registry.commits[sha1] || makeSha('tree') } });
  const d4 = cli(['prepare', '--sha=' + sha4, '--artifact=' + badZip, '--root=' + root, '--json']);
  check('malformed artifact rejected', d4.code !== 0 && d4.json && d4.json.result === 'failed', d4.stdout + d4.stderr);
  check('site remains closed after rejected artifacts', httpRequest(docroot, '/').status === 503);
  check('state remains closed after rejected prepares', readState(root).status === 'closed');

  // Path traversal entry crafted with Python (skipped if python3 is unavailable).
  const py = spawnSync('python3', ['--version']);
  if (py.status === 0) {
    const sha5 = makeSha('traversal');
    const mal = path.join(tmpBase, 'traversal.zip');
    const script = [
      'import zipfile',
      'z = zipfile.ZipFile(' + JSON.stringify(mal) + ', "w")',
      'z.writestr("gisoo-ahvaz-' + sha5 + '/public/index.php", "<?php")',
      'z.writestr("gisoo-ahvaz-' + sha5 + '/../evil.txt", "x")',
      'z.close()',
    ].join('\n');
    const crafted = spawnSync('python3', ['-c', script], { encoding: 'utf8' });
    if (crafted.status === 0) {
      const d5 = cli(['prepare', '--sha=' + sha5, '--artifact=' + mal, '--root=' + root, '--json']);
      check('traversal entry artifact rejected', d5.code !== 0 && d5.json && d5.json.error_kind === 'verification_failed' || d5.json.error_kind === 'provenance_failed', d5.stdout + d5.stderr);
    } else {
      check('python3 crafted zip', false, crafted.stderr);
    }
  } else {
    console.log('  SKIP traversal-artifact test (python3 not available)');
  }

  // Valid artifact still works after all the rejections (with health check).
  const shaOk = makeSha('OK');
  const artOk = registerArtifact(registry, shaOk, { mutate: releaseMarker('OK') });
  const ok = cli(['deploy', '--sha=' + shaOk, '--artifact=' + artOk.file, '--root=' + root, '--json']);
  check('valid deploy still works after rejections', ok.code === 0 && ok.json && ok.json.result === 'deployed', ok.stdout + ok.stderr);
  const home = httpRequest(docroot, '/');
  check('site serves after valid deploy', home.status === 200 && home.text.includes('GISOO-TEST-RELEASE:OK'));
}

async function testRestoreLegacyAndExtras(registry) {
  console.log('\n[test] restore-legacy round-trip, uploads edge cases, symlink detection, idempotency');
  const { root, docroot } = initSite();
  const legacyConfigBefore = fs.readFileSync(path.join(root, 'shared', 'config.local.php'), 'utf8');
  fs.mkdirSync(path.join(root, 'shared', 'uploads', 'nested'), { recursive: true });
  fs.writeFileSync(path.join(root, 'shared', 'uploads', 'nested', 'deep.txt'), 'nested-upload-KEEP');

  const sha = makeSha('RESTORE');
  const art = registerArtifact(registry, sha, { mutate: releaseMarker('RESTORE') });
  const dep = cli(['deploy', '--sha=' + sha, '--artifact=' + art.file, '--root=' + root, '--json']);
  check('deploy for restore test works', dep.code === 0 && dep.json.result === 'deployed', dep.stdout + dep.stderr);
  const nested = httpRequest(docroot, '/uploads/nested/deep.txt');
  check('nested upload served with correct content', nested.status === 200 && nested.text === 'nested-upload-KEEP', 'status=' + nested.status);
  fs.writeFileSync(path.join(root, 'shared', 'uploads', 'note.html'), '<script>alert(1)</script>');
  fs.writeFileSync(path.join(root, 'shared', 'uploads', 'doc.pdf'), '%PDF-1.4 fake');
  fs.writeFileSync(path.join(root, 'shared', 'uploads', 'pic.png'), 'PNGDATA');
  const html = httpRequest(docroot, '/uploads/note.html');
  check('html upload not served by gate', html.status === 404, 'status=' + html.status);
  const pdf = httpRequest(docroot, '/uploads/doc.pdf');
  check('pdf upload served with application/pdf', pdf.status === 200 && (headerValue(pdf, 'content-type') || '').includes('application/pdf'));
  const png = httpRequest(docroot, '/uploads/pic.png');
  check('png upload served with image/png', png.status === 200 && (headerValue(png, 'content-type') || '').includes('image/png'));
  check('nested upload gets nosniff + noindex', (headerValue(nested, 'x-content-type-options') || '') === 'nosniff' && (headerValue(nested, 'x-robots-tag') || '').includes('noindex'));

  // Re-deploy of the already-active SHA is refused.
  const again = cli(['deploy', '--sha=' + sha, '--artifact=' + art.file, '--root=' + root, '--json']);
  check('re-deploy of active SHA refused', again.code !== 0 && again.json && again.json.result === 'failed', again.stdout);
  check('site still active after refused re-deploy', httpRequest(docroot, '/').status === 200);

  // prepare of an already-installed SHA is idempotent and keeps state.
  const prepAgain = cli(['prepare', '--sha=' + sha, '--artifact=' + art.file, '--root=' + root, '--json']);
  check('prepare of installed SHA is idempotent (already-prepared)', prepAgain.code === 0 && prepAgain.json && prepAgain.json.result === 'already-prepared', prepAgain.stdout + prepAgain.stderr);

  // Symlink planted in a release directory is detected and blocks activation.
  const shaSym = makeSha('SYMLINK');
  const artSym = registerArtifact(registry, shaSym, { mutate: releaseMarker('SYMLINK') });
  const prepSym = cli(['prepare', '--sha=' + shaSym, '--artifact=' + artSym.file, '--root=' + root, '--json']);
  check('prepare symlink fixture', prepSym.code === 0, prepSym.stdout + prepSym.stderr);
  fs.symlinkSync('/etc/hostname', path.join(root, 'releases', shaSym, 'public', 'assets', 'css', 'link.css'));
  const verSym = cli(['verify', '--sha=' + shaSym, '--root=' + root, '--json']);
  check('symlink in release fails verify', verSym.code !== 0 && verSym.json && verSym.json.result === 'failed', verSym.stdout);
  const actSym = cli(['activate', '--sha=' + shaSym, '--root=' + root, '--json']);
  check('symlinked release cannot be activated', actSym.code !== 0);
  check('site still serves original release', httpRequest(docroot, '/').status === 200);
  fs.unlinkSync(path.join(root, 'releases', shaSym, 'public', 'assets', 'css', 'link.css'));

  // Legacy in-place deploy script must refuse once the release layout is initialized.
  const legacyPull = spawnSync(process.execPath, [PHP_EXEC, 'cli', path.join(REPO, 'deploy', 'deploy_pull.php')], {
    env: baseEnv({
      GISOO_DOMAIN_DIR: root,
      GISOO_PUBLIC_HTML: path.join(root, 'public_html'),
      GISOO_APP_DIR: path.join(root, 'app'),
      GISOO_TMP_DIR: path.join(tmpBase, 'legacy-tmp'),
    }),
    encoding: 'utf8',
  });
  check('legacy deploy_pull refuses when release layout is initialized', legacyPull.status === 2 && (legacyPull.stderr || '').includes('REFUSED'), 'code=' + legacyPull.status + ' ' + (legacyPull.stdout || '').slice(0, 200));
  check('legacy deploy_pull did not touch the gate', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE'));

  // State file atomic write sanity.
  const stateFiles = fs.readdirSync(path.join(root, 'state'));
  check('no temp files left in state dir', !stateFiles.some((f) => f.includes('.tmp.')), JSON.stringify(stateFiles));

  // Events log does not contain the secret from config.
  const events = fs.readFileSync(path.join(root, 'state', 'events.log'), 'utf8');
  check('events log has no config secrets', !events.includes('SECRET_TOKEN_SHOULD_NOT_LEAK'));

  // restore-legacy requires closed site.
  const restoreActive = cli(['restore-legacy', '--root=' + root, '--json']);
  check('restore-legacy refused while active', restoreActive.code !== 0, restoreActive.stdout);
  const closed = cli(['close', '--root=' + root, '--json']);
  check('close before restore', closed.code === 0);
  // Missing/partial snapshots must not mutate config, uploads, gate, or state.
  const statePath = path.join(root, 'state', 'state.json');
  const savedState = fs.readFileSync(statePath, 'utf8');
  const incompleteState = JSON.parse(savedState);
  const recordedBackup = incompleteState.init.legacy_backup;
  const gateBefore = fs.readFileSync(path.join(root, 'public_html', 'index.php'));
  const configBefore = fs.readFileSync(path.join(root, 'shared', 'config.local.php'));
  incompleteState.init.complete = false;
  fs.writeFileSync(statePath, JSON.stringify(incompleteState));
  const incompleteRestore = cli(['restore-legacy', '--root=' + root, '--json']);
  check('restore refuses incomplete initialization without touching gate', incompleteRestore.code !== 0 &&
    fs.readFileSync(path.join(root, 'public_html', 'index.php')).equals(gateBefore), incompleteRestore.stdout);
  fs.writeFileSync(statePath, savedState);
  for (const missing of ['index.php', '.htaccess']) {
    const entry = path.join(recordedBackup, missing);
    const saved = entry + '.test-saved';
    fs.renameSync(entry, saved);
    const refused = cli(['restore-legacy', '--root=' + root, '--json']);
    check('restore refuses missing backup ' + missing, refused.code !== 0, refused.stdout);
    check('refused restore preserves gate and shared config for ' + missing,
      fs.readFileSync(path.join(root, 'public_html', 'index.php')).equals(gateBefore) &&
      fs.readFileSync(path.join(root, 'shared', 'config.local.php')).equals(configBefore) &&
      fs.existsSync(path.join(root, 'state', 'state.json')));
    fs.renameSync(saved, entry);
  }
  const displacedBackup = recordedBackup + '.test-saved';
  fs.renameSync(recordedBackup, displacedBackup);
  const unrelatedBackup = path.join(root, 'backup', 'legacy-public_html-99999999T999999Z');
  fs.mkdirSync(unrelatedBackup);
  fs.writeFileSync(path.join(unrelatedBackup, 'index.php'), 'unrelated');
  fs.writeFileSync(path.join(unrelatedBackup, '.htaccess'), 'unrelated');
  const missingBackup = cli(['restore-legacy', '--root=' + root, '--json']);
  check('restore refuses missing recorded backup even when another snapshot exists', missingBackup.code !== 0 &&
    fs.readFileSync(path.join(root, 'public_html', 'index.php')).equals(gateBefore) &&
    fs.readFileSync(path.join(root, 'shared', 'config.local.php')).equals(configBefore), missingBackup.stdout);
  fs.rmSync(unrelatedBackup, { recursive: true });
  fs.renameSync(displacedBackup, recordedBackup);
  const restore = cli(['restore-legacy', '--root=' + root, '--json']);
  check('restore-legacy succeeds', restore.code === 0 && restore.json && restore.json.result === 'restored-legacy', restore.stdout + restore.stderr);
  check('legacy config restored to app/config', fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')) && fs.readFileSync(path.join(root, 'app', 'config', 'config.local.php'), 'utf8') === legacyConfigBefore);
  check('shared config removed after restore', !fs.existsSync(path.join(root, 'shared', 'config.local.php')));
  check('legacy uploads restored', fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')) && fs.existsSync(path.join(root, 'public_html', 'uploads', 'nested', 'deep.txt')));
  check('legacy web root restored (index.php without gate, assets back)', fs.existsSync(path.join(root, 'public_html', 'index.php')) && !fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE') && fs.existsSync(path.join(root, 'public_html', 'assets', 'legacy.css')));
  check('release layout dirs removed', !fs.existsSync(path.join(root, 'releases')) && !fs.existsSync(path.join(root, 'state')));
  const statusAfterRestore = cli(['status', '--root=' + root, '--json']);
  check('status reports uninitialized after restore', statusAfterRestore.code === 0 && statusAfterRestore.json && statusAfterRestore.json.initialized === false);
  const reinit = cli(['init', '--root=' + root, '--legacy-drained-confirmed', '--drain-note=reinit', '--json']);
  check('re-init after restore succeeds', reinit.code === 0, reinit.stdout + reinit.stderr);
  check('site closed again after re-init', httpRequest(path.join(root, 'public_html'), '/').status === 503);
}

async function testRealApacheRules() {
  console.log('\n[test] real Apache httpd: gate/barrier .htaccess rules (dynamic route, static file, direct PHP, child rules, no mod_rewrite, .htaccess ignored)');
  if (!process.env.GISOO_TEST_APACHE_BIN) {
    console.log('  SKIP real Apache test (set GISOO_TEST_APACHE_BIN=/path/to/httpd to enable; support/apache-test.cjs)');
    return;
  }
  const res = spawnSync(process.execPath, [APACHE_TEST], {
    env: process.env,
    encoding: 'utf8',
    timeout: 300000,
    maxBuffer: 64 * 1024 * 1024,
  });
  const lines = String(res.stdout || '').split(/\r?\n/);
  let sawAny = false;
  for (const line of lines) {
    const m = line.match(/^\s+(PASS|FAIL) apache: (.*)$/);
    if (!m) continue;
    sawAny = true;
    const sep = m[2].indexOf(' — ');
    if (sep === -1) check('apache: ' + m[2], m[1] === 'PASS');
    else check('apache: ' + m[2].slice(0, sep), m[1] === 'PASS', m[2].slice(sep + 3));
  }
  for (const line of lines) {
    if (/^\s*apache modules:/.test(line)) console.log(line);
  }
  if (!sawAny) {
    check('real Apache test produced results', false, (res.stdout || '').slice(0, 600) + (res.stderr || '').slice(0, 600));
  }
  const summary = lines.find((l) => l.startsWith('APACHE TESTS:'));
  check('real Apache test suite exited cleanly', res.status === 0, 'exit=' + res.status + ' ' + (summary || '') + ' ' + String(res.stderr || '').slice(0, 400));
}

async function testSmokeCommand(registry, site, sha) {
  console.log('\n[test] smoke command over HTTP (CLI-only check)');
  const { root, docroot } = site;
  const server = http.createServer(async (req, res) => {
    try {
      const result = await httpRequestAsync(docroot, req.url, { method: req.method });
      const headers = {};
      for (const [k, v] of Object.entries(result.headers || {})) {
        headers[k] = Array.isArray(v) ? v.join(', ') : String(v);
      }
      res.writeHead(result.status, headers);
      res.end(Buffer.from(result.bodyB64 || '', 'base64'));
    } catch (e) {
      res.writeHead(500, { 'content-type': 'text/plain' });
      res.end('proxy error: ' + e.message);
    }
  });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  const port = server.address().port;
  try {
    const act = ensureActive(root, sha);
    if (act.code !== 0) throw new Error('could not activate for smoke test: ' + act.stdout + act.stderr);
    const smoke = await cliAsync(['smoke', '--url=http://127.0.0.1:' + port, '--root=' + root, '--json']);
    check('smoke command passes against live server (active, SHA pinned assets, health_ok)', smoke.code === 0 && smoke.json && smoke.json.result === 'ok' && smoke.json.local_serving === true, smoke.stdout + smoke.stderr);

    await cliAsync(['close', '--root=' + root, '--json']);
    const smokeClosed = await cliAsync(['smoke', '--url=http://127.0.0.1:' + port, '--root=' + root, '--json']);
    check('smoke command passes for closed state (expects 503)', smokeClosed.code === 0 && smokeClosed.json && smokeClosed.json.result === 'ok' && smokeClosed.json.home_http_status === 503, smokeClosed.stdout + smokeClosed.stderr);
  } finally {
    await new Promise((resolve) => server.close(resolve));
  }
}

// ---------------------------------------------------------------------------

(async () => {
  const started = Date.now();
  const registry = { commits: {}, trees: {} };
  try {
    await startProvenanceServer();
    await startWebServer();
    const site = await testInitBarrierFirst(registry);
    await testInitInterruptions(registry);
    await testWebServerProof(registry);
    await testEndpointBindingAndPreflight(registry);
    const { shaA } = await testSuccessfulDeploy(registry, site);
    await testProvenanceRejections(registry, site);
    const { shaAct } = await testHealthGate(registry, site, shaA);
    await testHealthWithoutProcOpen(registry);
    await testSchemaContractMatrix(registry);
    await testCombinedPrArtifact(registry);
    const { shaB } = await testConcurrentDeploys(registry, site, shaAct);
    const { shaC } = await testConcurrentRequestPinning(registry, site, shaB);
    await testFailedAndInterruptedDeploy(registry, site, shaC);
    await testArtifactSafety(registry);
    await testRestoreLegacyAndExtras(registry);
    await testRealApacheRules();
    await testSmokeCommand(registry, site, shaC);
  } catch (e) {
    failed++;
    failures.push('unexpected error: ' + (e && e.stack ? e.stack : e));
    console.error('\nUNEXPECTED ERROR:', e);
  } finally {
    if (provenanceServer) {
      try { provenanceServer.kill('SIGTERM'); } catch (e) { /* ignore */ }
    }
    if (webServer) {
      try { webServer.kill('SIGTERM'); } catch (e) { /* ignore */ }
    }
    try { fs.rmSync(tmpBase, { recursive: true, force: true }); } catch (e) { /* ignore */ }
  }
  const elapsed = ((Date.now() - started) / 1000).toFixed(1);
  console.log('\n=====================================================');
  console.log(`TOTAL: ${passed + failed} checks | PASS: ${passed} | FAIL: ${failed} | SKIP: ${skipped} | ${elapsed}s`);
  if (failures.length) {
    console.log('\nFAILURES:');
    for (const f of failures) console.log(' - ' + f);
  }
  if (skips.length) {
    console.log('\nSKIPPED:');
    for (const s of skips) console.log(' - ' + s);
  }
  process.exit(failed === 0 ? 0 : 1);
})();
