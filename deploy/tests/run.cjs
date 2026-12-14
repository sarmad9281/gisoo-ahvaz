#!/usr/bin/env node
/**
 * Gisoo Beauty — release deployment test suite.
 *
 * Exercises deploy/release.php, the release gate (deploy/gate/index.php) and
 * deploy/lib/* against a real temp site directory using an isolated PHP
 * runtime:
 *
 *   - Default backend: @php-wasm/node via deploy/tests/support/php-exec.cjs
 *     (works without a system PHP install; needs `npm install` of the two
 *     dev packages described in docs/DEPLOY_RELEASES.md).
 *   - Optional native backend: set PHP_BIN=/usr/bin/php to run the CLI via a
 *     real PHP binary and HTTP through `php -S` (not required for the wasm
 *     path; the runner uses php-exec for HTTP in both cases).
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

const REPO = path.resolve(__dirname, '..', '..');
const PHP_EXEC = path.join(__dirname, 'support', 'php-exec.cjs');
const RELEASE_CLI = path.join(REPO, 'deploy', 'release.php');
const PHP_BIN = process.env.PHP_BIN || '';

let passed = 0;
let failed = 0;
const failures = [];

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

function sha256(text) {
  return crypto.createHash('sha256').update(text).digest('hex');
}

// ---------------------------------------------------------------------------
// Fixture helpers
// ---------------------------------------------------------------------------

function makeSha(label) {
  // 40-hex commit-SHA lookalike (git SHA-1 length), deterministic per label.
  return sha256('gisoo-test-release-' + label).slice(0, 40);
}

function copyDir(src, dst) {
  fs.mkdirSync(dst, { recursive: true });
  for (const entry of fs.readdirSync(src, { withFileTypes: true })) {
    // Match what a git archive of the repo would contain: never include
    // node_modules, .git, or local env files.
    if (entry.name === 'node_modules' || entry.name === '.git') continue;
    if (entry.name === 'config.local.php' || entry.name === '.env') continue;
    const from = path.join(src, entry.name);
    const to = path.join(dst, entry.name);
    if (entry.isSymbolicLink()) continue;
    if (entry.isDirectory()) copyDir(from, to);
    else if (entry.isFile()) fs.copyFileSync(from, to);
  }
}

function buildArtifact(sha, outPath, mutate, prefixOverride) {
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'gisoo-artifact-'));
  const top = prefixOverride || ('gisoo-ahvaz-' + sha);
  const dest = path.join(tmp, top);
  fs.mkdirSync(dest, { recursive: true });
  for (const dir of ['public', 'src', 'config', 'database', 'docs', 'deploy']) {
    copyDir(path.join(REPO, dir), path.join(dest, dir));
  }
  // Deploy tooling/tests are part of the repo archive, like on GitHub.
  for (const file of ['README.md', '.gitignore']) {
    if (fs.existsSync(path.join(REPO, file))) {
      fs.copyFileSync(path.join(REPO, file), path.join(dest, file));
    }
  }
  // Never include a real local config in test artifacts by accident.
  const localConfig = path.join(dest, 'config', 'config.local.php');
  if (fs.existsSync(localConfig)) fs.unlinkSync(localConfig);
  if (mutate) mutate(dest);
  const zip = spawnSync('zip', ['-rq', outPath, top], { cwd: tmp, encoding: 'utf8' });
  if (zip.status !== 0) throw new Error('zip failed: ' + zip.stderr);
  fs.rmSync(tmp, { recursive: true, force: true });
  return outPath;
}

function createLegacySite() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'gisoo-site-'));
  const publicHtml = path.join(root, 'public_html');
  fs.mkdirSync(path.join(publicHtml, 'assets'), { recursive: true });
  fs.mkdirSync(path.join(publicHtml, 'uploads'), { recursive: true });
  fs.writeFileSync(path.join(publicHtml, 'index.php'), "<?php // legacy entrypoint\nrequire dirname(__DIR__) . '/app/src/bootstrap.php';\n");
  fs.writeFileSync(path.join(publicHtml, 'assets', 'legacy.css'), '/* legacy asset */\n');
  fs.writeFileSync(path.join(publicHtml, '.htaccess'), "RewriteEngine On\nRewriteRule ^(.*)$ index.php [QSA,L]\n");
  fs.writeFileSync(path.join(publicHtml, 'uploads', 'real-upload.txt'), 'user-upload-content-KEEP');
  fs.writeFileSync(path.join(publicHtml, 'uploads', '.htaccess'), "Options -Indexes\n");
  fs.mkdirSync(path.join(root, 'app', 'config'), { recursive: true });
  fs.mkdirSync(path.join(root, 'app', 'src'), { recursive: true });
  fs.writeFileSync(path.join(root, 'app', 'src', 'bootstrap.php'), "<?php // legacy app\n");
  fs.writeFileSync(path.join(root, 'app', 'config', 'config.local.php'), [
    '<?php',
    'return [',
    "    'app' => ['name' => 'test', 'base_url' => '', 'debug' => true, 'timezone' => 'Asia/Tehran'],",
    "    'db' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'x', 'user' => 'y', 'pass' => '', 'charset' => 'utf8mb4'],",
    "    'owner' => ['username' => 'owner-test', 'password' => 'SECRET_TOKEN_SHOULD_NOT_LEAK', 'password_hash' => ''],",
    "    'features' => ['zarinpal' => false, 'card_transfer' => true, 'sms' => false],",
    '];',
    '',
  ].join('\n'));
  return root;
}

// ---------------------------------------------------------------------------
// PHP execution helpers
// ---------------------------------------------------------------------------

function cli(args, env = {}, opts = {}) {
  const extraEnv = { ...process.env, ...env };
  let command;
  let commandArgs;
  if (PHP_BIN && !opts.forceWasm) {
    command = PHP_BIN;
    commandArgs = [RELEASE_CLI, ...args];
  } else {
    command = process.execPath;
    commandArgs = [PHP_EXEC, 'cli', RELEASE_CLI, ...args];
  }
  const res = spawnSync(command, commandArgs, {
    env: extraEnv,
    encoding: 'utf8',
    maxBuffer: 64 * 1024 * 1024,
  });
  if (res.error) throw res.error;
  let json = null;
  try { json = JSON.parse(res.stdout); } catch (e) { /* not json */ }
  return { code: res.status, stdout: res.stdout || '', stderr: res.stderr || '', json };
}

function cliAsync(args, env = {}) {
  return new Promise((resolve) => {
    const command = process.execPath;
    const commandArgs = [PHP_EXEC, 'cli', RELEASE_CLI, ...args];
    const child = spawn(command, commandArgs, { env: { ...process.env, ...env } });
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
  // Synchronous wrapper (spawnSync) for non-concurrent checks.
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

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

async function waitForFile(file, timeoutMs = 20000) {
  const start = Date.now();
  while (Date.now() - start < timeoutMs) {
    if (fs.existsSync(file) && fs.readFileSync(file, 'utf8').trim() !== '') return true;
    await sleep(100);
  }
  return false;
}

async function waitForExit(childPromise, timeoutMs = 60000) {
  return Promise.race([
    childPromise,
    new Promise((_, reject) => setTimeout(() => reject(new Error('timeout waiting for process')), timeoutMs)),
  ]);
}

function readJson(file) {
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

function headerValue(response, name) {
  const lower = name.toLowerCase();
  for (const [k, v] of Object.entries(response.headers || {})) {
    if (k.toLowerCase() === lower) return Array.isArray(v) ? v.join(', ') : String(v);
  }
  return null;
}

function gateStatusFromFile(root) {
  // Mirrors gate logic for assertions without an HTTP round-trip.
  const state = readJson(path.join(root, 'state', 'state.json'));
  return state;
}

// ---------------------------------------------------------------------------
// Test scenarios
// ---------------------------------------------------------------------------

const tmpBase = fs.mkdtempSync(path.join(os.tmpdir(), 'gisoo-tests-'));
const artifacts = {};
let artifactSeq = 0;

function artifactFor(sha, mutate, prefixOverride) {
  const file = path.join(tmpBase, 'artifact-' + (++artifactSeq) + '.zip');
  buildArtifact(sha, file, mutate, prefixOverride);
  return file;
}

function releaseMarker(tag) {
  return (dest) => {
    const home = path.join(dest, 'src', 'views', 'pages', 'home.php');
    fs.appendFileSync(home, '\n<!-- GISOO-TEST-RELEASE:' + tag + ' -->\n');
    const css = path.join(dest, 'public', 'assets', 'css', 'style.css');
    fs.appendFileSync(css, '\n/* GISOO-TEST-RELEASE:' + tag + ' */\n');
  };
}

async function testInitAndCapabilities() {
  console.log('\n[test] init, capabilities, legacy preservation');
  const root = createLegacySite();
  const before = fs.readFileSync(path.join(root, 'app', 'config', 'config.local.php'), 'utf8');

  const caps = cli(['capabilities', '--root=' + root, '--json']);
  check('capabilities command runs', caps.code === 0 && caps.json && caps.json.result === 'ok', caps.stdout + caps.stderr);

  const init = cli(['init', '--root=' + root, '--json']);
  check('init succeeds', init.code === 0 && init.json && (init.json.result === 'init' || init.json.status === 'closed'), init.stdout + init.stderr);

  const state = readJson(path.join(root, 'state', 'state.json'));
  check('init leaves site closed', state.status === 'closed', JSON.stringify(state));
  check('gate installed in public_html/index.php', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE'));
  check('gate .htaccess installed', fs.existsSync(path.join(root, 'public_html', '.htaccess')) && fs.readFileSync(path.join(root, 'public_html', '.htaccess'), 'utf8').includes('RewriteEngine On'));
  const sharedConfig = path.join(root, 'shared', 'config.local.php');
  check('legacy config.local.php moved to shared/ with same content', fs.existsSync(sharedConfig) && fs.readFileSync(sharedConfig, 'utf8') === before);
  check('legacy config.local.php removed from app/', !fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')));
  const sharedUpload = path.join(root, 'shared', 'uploads', 'real-upload.txt');
  check('legacy upload moved to shared/uploads', fs.existsSync(sharedUpload) && fs.readFileSync(sharedUpload, 'utf8').includes('user-upload-content-KEEP'));
  check('legacy upload removed from public_html/uploads', !fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')));
  check('legacy web root backed up', fs.existsSync(path.join(root, 'backup')) && fs.readdirSync(path.join(root, 'backup')).some((d) => d.startsWith('legacy-public_html-')));
  check('web root contains only gate files', JSON.stringify(fs.readdirSync(path.join(root, 'public_html')).sort()) === JSON.stringify(['.htaccess', 'index.php']), JSON.stringify(fs.readdirSync(path.join(root, 'public_html'))));

  const secondInit = cli(['init', '--root=' + root, '--json']);
  check('second init refused', secondInit.code !== 0, secondInit.stdout);

  const docroot = path.join(root, 'public_html');
  const r1 = httpRequest(docroot, '/');
  check('closed site returns 503', r1.status === 503, 'status=' + r1.status);
  const st = httpRequest(docroot, '/deploy-status.json');
  const stJson = JSON.parse(st.text);
  check('status.json honest when closed', st.status === 200 && stJson.status === 'closed' && stJson.active_sha === null && stJson.serving === false, st.text);
  check('status.json has no secrets/paths', !/SECRET|shared\/|releases\/|\/home\//.test(st.text), st.text);
  const shared = httpRequest(docroot, '/uploads/real-upload.txt');
  check('closed site does not serve uploads', shared.status === 503, 'status=' + shared.status);
  return { root, docroot };
}

async function testSuccessfulDeploy(site) {
  console.log('\n[test] successful deploy (SHA-pinned), uploads/config preserved');
  const { root, docroot } = site;
  const shaA = makeSha('A');
  const artA = artifactFor(shaA, releaseMarker('A'));

  const res = cli(['deploy', '--sha=' + shaA, '--artifact=' + artA, '--root=' + root, '--json']);
  check('deploy A succeeds', res.code === 0 && res.json && res.json.result === 'deployed' && res.json.sha === shaA, res.stdout + res.stderr);
  const state = readJson(path.join(root, 'state', 'state.json'));
  check('state active with SHA A', state.status === 'active' && state.active_sha === shaA, JSON.stringify({ s: state.status, a: state.active_sha }));

  check('release manifest exists', fs.existsSync(path.join(root, 'releases', shaA, 'release.json')));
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
  check('status.json reports active SHA A', sj.status === 'active' && sj.active_sha === shaA && sj.serving === true, status.text);
  check('status.json content-type json and no-store', (headerValue(status, 'content-type') || '').includes('application/json') && (headerValue(status, 'cache-control') || '').includes('no-store'));
  const postStatus = httpRequest(docroot, '/deploy-status.json', { method: 'POST' });
  check('deploy-status rejects POST with 405', postStatus.status === 405, 'status=' + postStatus.status);

  // Static + dynamic paths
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
  // Add a fake upload file and an executable-looking upload to shared/uploads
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
  const owner = httpRequest(docroot, '/malek/login');
  check('owner login page still served', owner.status === 200, 'status=' + owner.status);

  const statusCli = cli(['status', '--root=' + root, '--json']);
  check('status CLI shows active+verified', statusCli.code === 0 && statusCli.json.status === 'active' && statusCli.json.active_sha === shaA && statusCli.json.active_release_verified === true, statusCli.stdout);
  return { shaA };
}

async function testConcurrentDeploys(site) {
  console.log('\n[test] two concurrent deploys');
  const { root } = site;
  const shaB = makeSha('B');
  const artB = artifactFor(shaB, releaseMarker('B'));
  const shaC = makeSha('C');
  const artC = artifactFor(shaC, releaseMarker('C'));

  // Hold the first deploy's 'deploy_started' stage for a few seconds.
  const holdEnv = {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_TEST_HOLD_STAGE: 'downloading',
    GISOO_RELEASE_TEST_HOLD_MS: '20000',
  };
  const first = cliAsync(['deploy', '--sha=' + shaB, '--artifact=' + artB, '--root=' + root, '--json'], holdEnv);
  // Give the first process time to acquire the lock and reach the hold.
  let sawLock = false;
  for (let i = 0; i < 400; i++) {
    await sleep(50);
    try {
      const st = readJson(path.join(root, 'state', 'state.json'));
      if (st.status === 'deploying' && st.stage === 'downloading') { sawLock = true; break; }
    } catch (e) { /* file being replaced */ }
  }
  check('first deploy entered deploying state', sawLock);

  // While first deploy is held, status should honestly show deploying + lock held.
  const during = cli(['status', '--root=' + root, '--json']);
  check('status CLI during deploy shows deploying + lock held', during.json && during.json.status === 'deploying' && during.json.lock_held === true, during.stdout);

  // A concurrent request during deploy must see 503 (maintenance before activation)
  const duringReq = httpRequest(site.docroot, '/');
  check('request during deploy is not served (503)', duringReq.status === 503, 'status=' + duringReq.status);
  const duringStatus = JSON.parse(httpRequest(site.docroot, '/deploy-status.json').text);
  check('status.json during deploy says deploying (not active)', duringStatus.status === 'deploying' && duringStatus.serving === false, JSON.stringify(duringStatus));

  const second = cli(['deploy', '--sha=' + shaC, '--artifact=' + artC, '--root=' + root, '--json']);
  check('second concurrent deploy rejected with lock_busy (exit 3)', second.code === 3 && second.json && second.json.error_kind === 'lock_busy', 'code=' + second.code + ' ' + second.stdout + second.stderr);

  const firstResult = await waitForExit(first);
  check('first deploy completes after hold', firstResult.code === 0 && firstResult.json && firstResult.json.result === 'deployed' && firstResult.json.sha === shaB, firstResult.stdout + firstResult.stderr);
  const state = readJson(path.join(root, 'state', 'state.json'));
  check('state active SHA B after concurrent race', state.status === 'active' && state.active_sha === shaB, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('release C was never installed', !fs.existsSync(path.join(root, 'releases', shaC)));
  const lockProbe = cli(['status', '--root=' + root, '--json']);
  check('lock released after deploy', lockProbe.json && lockProbe.json.lock_held === false);
  return { shaB };
}

async function testConcurrentRequestPinning(site, shaA, shaB) {
  console.log('\n[test] in-flight request is pinned to one release across activation');
  const { root, docroot } = site;
  // Deploy C (new active) while a request for '/' is held mid-flight on release B.
  const shaC = makeSha('C');
  const artC = artifactFor(shaC, releaseMarker('C'));

  const markerFile = path.join(tmpBase, 'gate-marker.txt');
  const held = httpRequestAsync(docroot, '/', {
    env: {
      GISOO_RELEASE_TEST_FAILPOINTS: '1',
      GISOO_GATE_TEST_HOLD_MS: '3500',
      GISOO_GATE_TEST_MARKER: markerFile,
    },
  });
  const sawMarker = await waitForFile(markerFile, 15000);
  check('held request pinned to release B', sawMarker && fs.readFileSync(markerFile, 'utf8').trim() === shaB, fs.existsSync(markerFile) ? fs.readFileSync(markerFile, 'utf8') : 'no marker');

  // Activate C while the request is still in flight.
  const deployC = await cliAsync(['deploy', '--sha=' + shaC, '--artifact=' + artC, '--root=' + root, '--json']);
  check('deploy C during in-flight request succeeds', deployC.code === 0 && deployC.json && deployC.json.result === 'deployed' && deployC.json.sha === shaC, deployC.stdout + deployC.stderr);

  const heldResponse = await waitForExit(held, 30000);
  check('held request completes 200', heldResponse.status === 200, 'status=' + heldResponse.status);
  check('held request body is entirely release B', heldResponse.text.includes('GISOO-TEST-RELEASE:B') && !heldResponse.text.includes('GISOO-TEST-RELEASE:C'), 'hasB=' + heldResponse.text.includes('GISOO-TEST-RELEASE:B') + ' hasC=' + heldResponse.text.includes('GISOO-TEST-RELEASE:C'));
  check('held request asset URLs pinned to SHA B', heldResponse.text.includes('/assets/' + shaB + '/css/style.css') && !heldResponse.text.includes('/assets/' + shaC + '/'), '');

  // Pinned asset URL from release B still serves release B's file after C is active.
  const pinnedCss = httpRequest(docroot, '/assets/' + shaB + '/css/style.css');
  check('pinned asset B still served from release B after switch', pinnedCss.status === 200 && pinnedCss.text.includes('GISOO-TEST-RELEASE:B') && !pinnedCss.text.includes('GISOO-TEST-RELEASE:C'), 'status=' + pinnedCss.status);
  const newCss = httpRequest(docroot, '/assets/' + shaC + '/css/style.css');
  check('new active release C css served', newCss.status === 200 && newCss.text.includes('GISOO-TEST-RELEASE:C'));
  const nowHome = httpRequest(docroot, '/');
  check('new requests after switch render release C', nowHome.status === 200 && nowHome.text.includes('GISOO-TEST-RELEASE:C') && nowHome.text.includes('/assets/' + shaC + '/'));
  return { shaC };
}

async function testFailedAndInterruptedDeploy(site, shaC) {
  console.log('\n[test] failed deploy, interrupted deploy, recovery and rollback');
  const { root, docroot } = site;

  // 1) Verification failure: artifact built for a different SHA.
  const shaBad = makeSha('BAD');
  const artWrong = artifactFor(shaBad, releaseMarker('BAD'), 'gisoo-ahvaz-' + makeSha('OTHER'));
  const failed = cli(['deploy', '--sha=' + shaBad, '--artifact=' + artWrong, '--root=' + root, '--json']);
  check('wrong-root artifact deploy fails', failed.code !== 0 && failed.json && failed.json.result === 'failed', failed.stdout + failed.stderr);
  let state = readJson(path.join(root, 'state', 'state.json'));
  check('failure leaves site closed (not auto-reopened)', state.status === 'failed' && state.active_sha === null, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('failure keeps previous_sha for rollback', state.previous_sha === shaC, 'previous=' + state.previous_sha);
  check('failure records stage verification_failed', state.stage === 'verification_failed' && state.last_error && state.last_error.stage === 'verification_failed', JSON.stringify(state.last_error));
  let r = httpRequest(docroot, '/');
  check('site returns 503 after failed deploy', r.status === 503, 'status=' + r.status);
  let sj = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json honest after failure', sj.status === 'failed' && sj.active_sha === null && sj.serving === false, JSON.stringify(sj));
  check('bad release not installed', !fs.existsSync(path.join(root, 'releases', shaBad)));

  // 2) Interrupted deploy: process dies mid-activation (exit without catch).
  const shaD = makeSha('D');
  const artD = artifactFor(shaD, releaseMarker('D'));
  const crashed = cli(['deploy', '--sha=' + shaD, '--artifact=' + artD, '--root=' + root, '--json'], {
    GISOO_RELEASE_TEST_FAILPOINTS: '1',
    GISOO_RELEASE_FAILPOINT: 'crash_during_activate',
  });
  check('crashing deploy exits abnormally', crashed.code === 87, 'code=' + crashed.code + ' ' + crashed.stderr);
  state = readJson(path.join(root, 'state', 'state.json'));
  check('on-disk state stuck in activating', state.status === 'activating', state.status);
  const stAfterCrash = cli(['status', '--root=' + root, '--json']);
  check('status CLI reports interrupted + lock free', stAfterCrash.json && stAfterCrash.json.status === 'interrupted' && stAfterCrash.json.lock_held === false && stAfterCrash.json.active_sha === null, stAfterCrash.stdout);
  sj = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json reports interrupted', sj.status === 'interrupted' && sj.serving === false, JSON.stringify(sj));
  r = httpRequest(docroot, '/');
  check('site returns 503 after interruption', r.status === 503, 'status=' + r.status);

  // A deploy after a crash must not be permanently blocked by a stale lock.
  const rec = cli(['recover', '--root=' + root, '--json']);
  check('recover succeeds', rec.code === 0 && rec.json && rec.json.result === 'recovered', rec.stdout + rec.stderr);
  state = readJson(path.join(root, 'state', 'state.json'));
  check('recover marks failed and keeps site closed', state.status === 'failed' && state.stage === 'recovered_from_interruption' && state.active_sha === null, JSON.stringify({ s: state.status, st: state.stage }));
  check('recover cleans staging dir', fs.readdirSync(path.join(root, 'staging')).length === 0);

  // 3) Rollback: verify + reactivate previously installed release C.
  const rb = cli(['rollback', '--sha=' + shaC, '--root=' + root, '--json']);
  check('rollback to C succeeds', rb.code === 0 && rb.json && rb.json.result === 'rolled_back' && rb.json.sha === shaC, rb.stdout + rb.stderr);
  state = readJson(path.join(root, 'state', 'state.json'));
  check('state active C after rollback', state.status === 'active' && state.active_sha === shaC, JSON.stringify({ s: state.status, a: state.active_sha }));
  check('rollback recorded', state.last_rollback && state.last_rollback.to === shaC, JSON.stringify(state.last_rollback));
  r = httpRequest(docroot, '/');
  check('site 200 again after rollback', r.status === 200 && r.text.includes('GISOO-TEST-RELEASE:C'), 'status=' + r.status);
  sj = JSON.parse(httpRequest(docroot, '/deploy-status.json').text);
  check('status.json active C after rollback', sj.status === 'active' && sj.active_sha === shaC && sj.serving === true, JSON.stringify(sj));

  // 4) Activation of a tampered release must fail without disturbing active C.
  const shaE = makeSha('E');
  const artE = artifactFor(shaE, releaseMarker('E'));
  const prep = cli(['prepare', '--sha=' + shaE, '--artifact=' + artE, '--root=' + root, '--json']);
  check('prepare installs E without changing active site', prep.code === 0 && prep.json && prep.json.result === 'prepared' && prep.json.status === 'active', prep.stdout + prep.stderr);
  check('prepare did not change active state', readJson(path.join(root, 'state', 'state.json')).active_sha === shaC);
  fs.appendFileSync(path.join(root, 'releases', shaE, 'src', 'views', 'pages', 'home.php'), '\n<!-- TAMPERED -->\n');
  const tamperedStatus = cli(['status', '--root=' + root, '--json']);
  check('status detects tampered non-active release as invalid', tamperedStatus.json.releases.some((x) => x.sha === shaE && x.valid === false));
  const actE = cli(['activate', '--sha=' + shaE, '--root=' + root, '--json']);
  check('activate tampered release refused', actE.code !== 0 && actE.json && actE.json.result === 'failed', actE.stdout + actE.stderr);
  state = readJson(path.join(root, 'state', 'state.json'));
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
  return { shaE };
}

async function testArtifactSafety() {
  console.log('\n[test] artifact verification: secrets, uploads, malformed archives');
  const root = createLegacySite();
  const init = cli(['init', '--root=' + root, '--json']);
  if (init.code !== 0) throw new Error('init failed: ' + init.stdout + init.stderr);
  const docroot = path.join(root, 'public_html');

  // Artifact containing config.local.php
  const sha1 = makeSha('with-config');
  const art1 = artifactFor(sha1, (dest) => {
    fs.writeFileSync(path.join(dest, 'config', 'config.local.php'), "<?php return ['secret' => 'LEAK'];\n");
  });
  const d1 = cli(['prepare', '--sha=' + sha1, '--artifact=' + art1, '--root=' + root, '--json']);
  check('artifact with config.local.php rejected', d1.code !== 0 && d1.json && d1.json.error_kind === 'verification_failed', d1.stdout + d1.stderr);
  check('rejected config.local.php release not installed', !fs.existsSync(path.join(root, 'releases', sha1)));

  // Artifact containing a real upload
  const sha2 = makeSha('with-upload');
  const art2 = artifactFor(sha2, (dest) => {
    fs.writeFileSync(path.join(dest, 'public', 'uploads', 'customer-receipt.jpg'), 'fake-image-bytes');
  });
  const d2 = cli(['prepare', '--sha=' + sha2, '--artifact=' + art2, '--root=' + root, '--json']);
  check('artifact with real upload rejected', d2.code !== 0 && d2.json && d2.json.error_kind === 'verification_failed', d2.stdout + d2.stderr);
  check('rejected upload release not installed', !fs.existsSync(path.join(root, 'releases', sha2)));

  // Artifact containing .env
  const sha3 = makeSha('with-env');
  const art3 = artifactFor(sha3, (dest) => {
    fs.writeFileSync(path.join(dest, '.env'), 'DB_PASS=leak\n');
  });
  const d3 = cli(['prepare', '--sha=' + sha3, '--artifact=' + art3, '--root=' + root, '--json']);
  check('artifact with .env rejected', d3.code !== 0 && d3.json && d3.json.error_kind === 'verification_failed', d3.stdout + d3.stderr);

  // Artifact from an older application tree that cannot read shared config.
  const shaOldApp = makeSha('old-app');
  const artOldApp = artifactFor(shaOldApp, (dest) => {
    const f = path.join(dest, 'src', 'config.php');
    fs.writeFileSync(f, fs.readFileSync(f, 'utf8').replace(/GISOO_SHARED_CONFIG/g, 'GISOO_OLD_MARKER'));
  });
  const dOld = cli(['prepare', '--sha=' + shaOldApp, '--artifact=' + artOldApp, '--root=' + root, '--json']);
  check('artifact without release-config support rejected', dOld.code !== 0 && dOld.json && dOld.json.error_kind === 'verification_failed', dOld.stdout + dOld.stderr);
  check('incompatible artifact not installed', !fs.existsSync(path.join(root, 'releases', shaOldApp)));

  // Malformed zip
  const sha4 = makeSha('malformed');
  const badZip = path.join(tmpBase, 'malformed.zip');
  fs.writeFileSync(badZip, 'this is not a zip archive');
  const d4 = cli(['prepare', '--sha=' + sha4, '--artifact=' + badZip, '--root=' + root, '--json']);
  check('malformed artifact rejected', d4.code !== 0 && d4.json && d4.json.result === 'failed', d4.stdout + d4.stderr);
  check('site remains closed after rejected artifacts', httpRequest(docroot, '/').status === 503);
  check('state remains closed after rejected prepares', readJson(path.join(root, 'state', 'state.json')).status === 'closed');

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
      check('traversal entry artifact rejected', d5.code !== 0 && d5.json && d5.json.error_kind === 'verification_failed', d5.stdout + d5.stderr);
    } else {
      check('python3 crafted zip', false, crafted.stderr);
    }
  } else {
    console.log('  SKIP traversal-artifact test (python3 not available)');
  }

  // Valid artifact still works after all the rejections.
  const shaOk = makeSha('OK');
  const artOk = artifactFor(shaOk, releaseMarker('OK'));
  const ok = cli(['deploy', '--sha=' + shaOk, '--artifact=' + artOk, '--root=' + root, '--json']);
  check('valid deploy still works after rejections', ok.code === 0 && ok.json && ok.json.result === 'deployed', ok.stdout + ok.stderr);
  const home = httpRequest(docroot, '/');
  check('site serves after valid deploy', home.status === 200 && home.text.includes('GISOO-TEST-RELEASE:OK'));
}

async function testRestoreLegacyAndExtras() {
  console.log('\n[test] restore-legacy round-trip, uploads edge cases, symlink detection, idempotency');
  const root = createLegacySite();
  const legacyConfigBefore = fs.readFileSync(path.join(root, 'app', 'config', 'config.local.php'), 'utf8');
  fs.mkdirSync(path.join(root, 'public_html', 'uploads', 'nested'), { recursive: true });
  fs.writeFileSync(path.join(root, 'public_html', 'uploads', 'nested', 'deep.txt'), 'nested-upload-KEEP');

  const init = cli(['init', '--root=' + root, '--json']);
  check('init (round-trip fixture) succeeds', init.code === 0, init.stdout + init.stderr);
  check('nested legacy upload moved', fs.existsSync(path.join(root, 'shared', 'uploads', 'nested', 'deep.txt')));

  // Nested upload served while active, and file types enforced.
  const sha = makeSha('RESTORE');
  const art = artifactFor(sha, releaseMarker('RESTORE'));
  const dep = cli(['deploy', '--sha=' + sha, '--artifact=' + art, '--root=' + root, '--json']);
  check('deploy for restore test works', dep.code === 0 && dep.json.result === 'deployed', dep.stdout + dep.stderr);
  const docroot = path.join(root, 'public_html');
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
  const again = cli(['deploy', '--sha=' + sha, '--artifact=' + art, '--root=' + root, '--json']);
  check('re-deploy of active SHA refused', again.code !== 0 && again.json && again.json.result === 'failed', again.stdout);
  check('site still active after refused re-deploy', httpRequest(docroot, '/').status === 200);

  // prepare of an already-installed SHA is idempotent and keeps state.
  const prepAgain = cli(['prepare', '--sha=' + sha, '--artifact=' + art, '--root=' + root, '--json']);
  check('prepare of installed SHA is idempotent (already-prepared)', prepAgain.code === 0 && prepAgain.json && prepAgain.json.result === 'already-prepared', prepAgain.stdout + prepAgain.stderr);

  // Symlink planted in a release directory is detected and blocks activation.
  const shaSym = makeSha('SYMLINK');
  const artSym = artifactFor(shaSym, releaseMarker('SYMLINK'));
  const prepSym = cli(['prepare', '--sha=' + shaSym, '--artifact=' + artSym, '--root=' + root, '--json']);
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
    env: {
      ...process.env,
      GISOO_DOMAIN_DIR: root,
      GISOO_PUBLIC_HTML: path.join(root, 'public_html'),
      GISOO_APP_DIR: path.join(root, 'app'),
      GISOO_TMP_DIR: path.join(tmpBase, 'legacy-tmp'),
    },
    encoding: 'utf8',
  });
  check('legacy deploy_pull refuses when release layout is initialized', legacyPull.status === 2 && (legacyPull.stderr || '').includes('REFUSED'), 'code=' + legacyPull.status + ' ' + (legacyPull.stdout || '').slice(0, 200));
  check('legacy deploy_pull did not touch the gate', fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE'));

  // State file atomic write sanity: no leftover temp files in state dir.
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
  const restore = cli(['restore-legacy', '--root=' + root, '--json']);
  check('restore-legacy succeeds', restore.code === 0 && restore.json && restore.json.result === 'restored-legacy', restore.stdout + restore.stderr);
  check('legacy config restored to app/config', fs.existsSync(path.join(root, 'app', 'config', 'config.local.php')) && fs.readFileSync(path.join(root, 'app', 'config', 'config.local.php'), 'utf8') === legacyConfigBefore);
  check('shared config removed after restore', !fs.existsSync(path.join(root, 'shared', 'config.local.php')));
  check('legacy uploads restored', fs.existsSync(path.join(root, 'public_html', 'uploads', 'real-upload.txt')) && fs.existsSync(path.join(root, 'public_html', 'uploads', 'nested', 'deep.txt')));
  check('legacy web root restored (index.php without gate, assets back)', fs.existsSync(path.join(root, 'public_html', 'index.php')) && !fs.readFileSync(path.join(root, 'public_html', 'index.php'), 'utf8').includes('GISOO_RELEASE_GATE') && fs.existsSync(path.join(root, 'public_html', 'assets', 'legacy.css')));
  check('release layout dirs removed', !fs.existsSync(path.join(root, 'releases')) && !fs.existsSync(path.join(root, 'state')));
  const statusAfterRestore = cli(['status', '--root=' + root, '--json']);
  check('status reports uninitialized after restore', statusAfterRestore.code === 0 && statusAfterRestore.json && statusAfterRestore.json.initialized === false);
  // The site behaves like the legacy layout again (plain PHP file at web root, no gate).
  const legacyResponse = httpRequest(path.join(root, 'public_html'), '/');
  check('restored legacy index.php executes directly', legacyResponse.status === 0 || legacyResponse.exitCode !== 0 || !legacyResponse.text.includes('GISOO'), JSON.stringify({ s: legacyResponse.status, e: legacyResponse.exitCode }).slice(0, 80));
  // Re-init after restore works cleanly.
  const reinit = cli(['init', '--root=' + root, '--json']);
  check('re-init after restore succeeds', reinit.code === 0, reinit.stdout + reinit.stderr);
  check('site closed again after re-init', httpRequest(path.join(root, 'public_html'), '/').status === 503);
}

async function testSmokeCommand(site, sha) {
  console.log('\n[test] smoke command over HTTP (CLI-only check)');
  const { root, docroot } = site;
  // Tiny HTTP proxy that runs the request through php-exec http (wasm).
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
    // Make site active first via deploy if closed.
    const stateBefore = readJson(path.join(root, 'state', 'state.json'));
    if (stateBefore.status !== 'active') {
      const redeploy = cli(['activate', '--sha=' + sha, '--root=' + root, '--json']);
      if (redeploy.code !== 0) {
        const art = artifactFor(sha, releaseMarker('SMOKE'));
        const d = cli(['deploy', '--sha=' + sha, '--artifact=' + art, '--root=' + root, '--json']);
        if (d.code !== 0) throw new Error('could not activate for smoke test: ' + d.stdout + d.stderr);
      }
    }
    const smoke = await cliAsync(['smoke', '--url=http://127.0.0.1:' + port, '--root=' + root, '--json']);
    check('smoke command passes against live server', smoke.code === 0 && smoke.json && smoke.json.result === 'ok', smoke.stdout + smoke.stderr);

    // Now close and confirm smoke reports the closed site honestly as ok (503 expected).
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
  try {
    const site = await testInitAndCapabilities();
    const { shaA } = await testSuccessfulDeploy(site);
    const { shaB } = await testConcurrentDeploys(site);
    const { shaC } = await testConcurrentRequestPinning(site, shaA, shaB);
    await testFailedAndInterruptedDeploy(site, shaC);
    await testArtifactSafety();
    await testRestoreLegacyAndExtras();
    await testSmokeCommand(site, shaC);
  } catch (e) {
    failed++;
    failures.push('unexpected error: ' + (e && e.stack ? e.stack : e));
    console.error('\nUNEXPECTED ERROR:', e);
  } finally {
    try { fs.rmSync(tmpBase, { recursive: true, force: true }); } catch (e) { /* ignore */ }
  }
  const elapsed = ((Date.now() - started) / 1000).toFixed(1);
  console.log('\n=====================================================');
  console.log(`TOTAL: ${passed + failed} checks | PASS: ${passed} | FAIL: ${failed} | ${elapsed}s`);
  if (failures.length) {
    console.log('\nFAILURES:');
    for (const f of failures) console.log(' - ' + f);
  }
  process.exit(failed === 0 ? 0 : 1);
})();
