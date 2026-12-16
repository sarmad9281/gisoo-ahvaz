#!/usr/bin/env node
/**
 * Real Apache httpd test for the deployed .htaccess rules.
 *
 * Runs only when a real Apache 2.4 binary is available:
 *   GISOO_TEST_APACHE_BIN=/usr/sbin/httpd node deploy/tests/support/apache-test.cjs
 *
 * Optional: GISOO_TEST_APACHE_ROOT (default: dirname(dirname(bin))) for the
 * ServerRoot containing modules/. Module directories are discovered from the
 * usual layouts (ServerRoot/modules, Debian/Ubuntu /usr/lib/apache2/modules,
 * RHEL /usr/lib64/httpd/modules, /etc/httpd/modules, macOS libexec/apache2);
 * override with GISOO_TEST_APACHE_MODULES. When the binary has a shared MPM
 * (Debian/Ubuntu packages), the MPM module is loaded explicitly; compiled-in
 * modules reported by `httpd -l` are never loaded twice.
 *
 * Apache executes PHP through a CGI wrapper backed by @php-wasm/node
 * (support/php-cgi.cjs), so no system PHP is needed.
 *
 * Scenarios (each with its own httpd process and config):
 *   1. Gate rules: dynamic route -> gate, existing static file NOT served
 *      directly, other PHP denied, /.htaccess denied, ACME .well-known served
 *      directly, child directory with its own legacy-style .htaccess cannot
 *      take over.
 *   2. Barrier rules: every URL 503 (no PHP runs), ACME served.
 *   3. Child .htaccess with RewriteEngine Off (+ FilesMatch grant): documents
 *      the bypass init's preflight scan refuses.
 *   4. Review-documented edge cases: RewriteEngine Off alone serves static
 *      files raw; RewriteOptions IgnoreInherit same.
 *   5. mod_rewrite NOT loaded: gate rules fail closed (403), barrier fails
 *      closed (403).
 *   6. AllowOverride None (.htaccess ignored): legacy files served directly and
 *      PHP executes directly -- exactly what init's preflight proof detects.
 *   7. Preflight probe fixtures (legacy root + installed gate): the nonce token
 *      under .well-known is served directly, a child .htaccess RewriteRule is
 *      applied (existing probe file rewritten to a missing target -> 404), the
 *      legacy root rewrite reaches the front controller, and under the gate a
 *      random root path is answered 503 with the node's X-Gisoo-Instance header.
 *
 * Prints PASS/FAIL lines and exits non-zero on failure.
 */
'use strict';

const { spawnSync } = require('child_process');
const fs = require('fs');
const net = require('net');
const os = require('os');
const path = require('path');

const APACHE_BIN = process.env.GISOO_TEST_APACHE_BIN || '';
if (!APACHE_BIN || !fs.existsSync(APACHE_BIN)) {
  console.log('  SKIP apache tests (set GISOO_TEST_APACHE_BIN to an Apache 2.4 httpd binary)');
  process.exit(0);
}
const APACHE_ROOT = process.env.GISOO_TEST_APACHE_ROOT || path.dirname(path.dirname(APACHE_BIN));

function resolveModulesDir() {
  const candidates = [];
  if (process.env.GISOO_TEST_APACHE_MODULES) candidates.push(process.env.GISOO_TEST_APACHE_MODULES);
  candidates.push(path.join(APACHE_ROOT, 'modules'));
  // HTTPD_ROOT from `httpd -V` (e.g. /etc/apache2 on Debian, /etc/httpd on RHEL)
  const v = spawnSync(APACHE_BIN, ['-V'], { encoding: 'utf8', timeout: 10000 });
  const vOut = String((v && v.stdout) || '') + '\n' + String((v && v.stderr) || '');
  const rootMatch = vOut.match(/HTTPD_ROOT="([^"]+)"/);
  if (rootMatch) candidates.push(path.join(rootMatch[1], 'modules'));
  candidates.push(path.join(path.dirname(APACHE_BIN), '..', 'lib', 'apache2', 'modules'));
  candidates.push('/usr/lib/apache2/modules');
  candidates.push('/usr/lib64/httpd/modules');
  candidates.push('/usr/lib/httpd/modules');
  candidates.push('/etc/httpd/modules');
  candidates.push('/usr/libexec/apache2');
  for (const c of candidates) {
    const dir = path.resolve(c);
    try {
      if (fs.statSync(dir).isDirectory()
        && (fs.existsSync(path.join(dir, 'mod_rewrite.so')) || fs.existsSync(path.join(dir, 'mod_dir.so')))) {
        return dir;
      }
    } catch (e) { /* try the next candidate */ }
  }
  return path.join(APACHE_ROOT, 'modules');
}

const MODULES = resolveModulesDir();

// Modules compiled into the binary (`httpd -l`): never load a shared copy of
// those, and use them to tell static-MPM builds from shared-MPM packages.
const COMPILED = new Set();
{
  const l = spawnSync(APACHE_BIN, ['-l'], { encoding: 'utf8', timeout: 10000 });
  const out = String((l && l.stdout) || '') + '\n' + String((l && l.stderr) || '');
  const re = /\b(mod_[A-Za-z0-9_]+|[A-Za-z0-9_]+)\.c\b/g;
  let m;
  while ((m = re.exec(out)) !== null) COMPILED.add(m[1]);
}
const STATIC_MPM = ['mpm_prefork', 'mpm_event', 'mpm_worker', 'prefork', 'event', 'worker']
  .some((n) => COMPILED.has(n));

function isCompiled(name) {
  return COMPILED.has('mod_' + name) || COMPILED.has(name);
}

const REPO = path.resolve(__dirname, '..', '..', '..');
const GATE_HTACCESS = path.join(REPO, 'deploy', 'gate', '.htaccess');
const BARRIER_HTACCESS = path.join(REPO, 'deploy', 'gate', 'barrier.htaccess');
const PHP_CGI = path.join(__dirname, 'php-cgi.cjs');

let passed = 0;
let failed = 0;
const failures = [];

function check(name, cond, detail) {
  if (cond) {
    passed++;
    console.log('  PASS apache: ' + name);
  } else {
    failed++;
    failures.push(name + (detail ? ' — ' + detail : ''));
    console.log('  FAIL apache: ' + name + (detail ? ' — ' + detail : ''));
  }
}

function freePort() {
  return new Promise((resolve, reject) => {
    const srv = net.createServer();
    srv.listen(0, '127.0.0.1', () => {
      const port = srv.address().port;
      srv.close(() => resolve(port));
    });
    srv.on('error', reject);
  });
}

// httpd -k start returns as soon as the daemon parent is spawned; the listening
// socket appears slightly later. Wait until the port accepts connections so the
// first request never races the startup (was causing flaky status=0 failures).
function waitListening(port, timeoutMs = 10000) {
  const deadline = Date.now() + timeoutMs;
  return new Promise((resolve) => {
    const attempt = () => {
      const sock = net.connect({ host: '127.0.0.1', port });
      const retry = () => {
        try { sock.destroy(); } catch (e) { /* ignore */ }
        if (Date.now() >= deadline) resolve(false);
        else setTimeout(attempt, 50);
      };
      sock.setTimeout(1000, retry);
      sock.on('connect', () => { sock.destroy(); resolve(true); });
      sock.on('error', retry);
    };
    attempt();
  });
}

function httpGet(port, uri, timeoutMs = 25000) {
  return new Promise((resolve) => {
    const req = require('http').request(
      { host: '127.0.0.1', port, path: uri, method: 'GET', timeout: timeoutMs, agent: false },
      (res) => {
        const chunks = [];
        res.on('data', (c) => chunks.push(c));
        res.on('end', () => resolve({
          status: res.statusCode,
          headers: res.headers,
          body: Buffer.concat(chunks).toString('utf8'),
        }));
      }
    );
    req.on('timeout', () => { req.destroy(); resolve({ status: 0, headers: {}, body: '', error: 'timeout' }); });
    req.on('error', (e) => resolve({ status: 0, headers: {}, body: '', error: e.message }));
    req.end();
  });
}

function mod(name) {
  const file = path.join(MODULES, 'mod_' + name + '.so');
  return fs.existsSync(file) ? file : null;
}

function runDir(tmp, port) {
  return path.join(tmp, 'run-' + port);
}

function writeConf(tmp, port, docroot, opts = {}) {
  const lines = [
    'ServerRoot "' + APACHE_ROOT + '"',
    'DefaultRuntimeDir ' + runDir(tmp, port),
    'PidFile ' + path.join(runDir(tmp, port), 'httpd.pid'),
    'Listen 127.0.0.1:' + port,
    'ServerName localhost',
  ];
  // Package builds (Debian/Ubuntu/Fedora) ship the MPM as a shared module;
  // source builds usually compile it in. Debian's default is the threaded
  // event MPM, and mod_cgid is only supported with a threaded MPM.
  let mpm = STATIC_MPM ? 'static' : null;
  if (!STATIC_MPM) {
    for (const name of ['mpm_event', 'mpm_prefork', 'mpm_worker']) {
      const file = mod(name);
      if (file) {
        lines.push('LoadModule ' + name + '_module "' + file + '"');
        mpm = name;
        break;
      }
    }
  }
  const threaded = mpm === 'mpm_event' || mpm === 'mpm_worker';
  let cgiName;
  if (threaded) {
    cgiName = (!isCompiled('cgid') && mod('cgid')) ? 'cgid' : ((!isCompiled('cgi') && mod('cgi')) ? 'cgi' : null);
  } else {
    cgiName = (!isCompiled('cgi') && mod('cgi')) ? 'cgi' : ((!isCompiled('cgid') && mod('cgid')) ? 'cgid' : null);
  }
  const cgidActive = cgiName === 'cgid' || isCompiled('cgid');
  const mods = ['unixd', 'authz_core', 'authz_host', 'dir', 'mime', 'log_config', 'alias'];
  if (cgiName) mods.push(cgiName);
  mods.push('actions', 'env');
  if (!opts.noRewrite) mods.push('rewrite');
  for (const m of mods) {
    if (isCompiled(m)) continue;
    const file = mod(m);
    if (file) lines.push('LoadModule ' + m + '_module "' + file + '"');
  }
  if (cgidActive) {
    lines.push('ScriptSock "' + path.join(runDir(tmp, port), 'cgid.sock') + '"');
  }
  const types = [path.join(APACHE_ROOT, 'conf', 'mime.types'), '/etc/mime.types'].find((f) => fs.existsSync(f));
  lines.push(types ? 'TypesConfig ' + types : 'AddType text/plain .txt');
  lines.push('ErrorLog ' + path.join(tmp, 'error.log'));
  lines.push('LogLevel warn');
  lines.push('DirectoryIndex index.php index.html');
  lines.push('ScriptAlias /__gisoo_php_cgi/ "' + path.dirname(PHP_CGI) + '/"');
  lines.push('<Directory "' + path.dirname(PHP_CGI) + '">');
  lines.push('    Options +ExecCGI');
  lines.push('    AddHandler cgi-script .cjs');
  lines.push('    Require all granted');
  lines.push('</Directory>');
  lines.push('Action application/x-gisoo-php /__gisoo_php_cgi/php-cgi.cjs');
  lines.push('AddType application/x-gisoo-php .php');
  lines.push('DocumentRoot "' + docroot + '"');
  lines.push('<Directory "' + docroot + '">');
  lines.push('    AllowOverride ' + (opts.allowOverride || 'All'));
  lines.push('    Options FollowSymLinks');
  lines.push('    Require all granted');
  lines.push('</Directory>');
  const file = path.join(tmp, 'httpd-' + port + '.conf');
  fs.writeFileSync(file, lines.join('\n') + '\n');
  return file;
}

async function startApache(conf, tmp, port) {
  fs.mkdirSync(runDir(tmp, port), { recursive: true });
  const res = spawnSync(APACHE_BIN, ['-f', conf, '-k', 'start'], { encoding: 'utf8', timeout: 15000 });
  const ok = res.status === 0;
  if (ok) await waitListening(port);
  return { ok, output: (res.stdout || '') + (res.stderr || '') };
}

function stopApache(conf) {
  spawnSync(APACHE_BIN, ['-f', conf, '-k', 'stop'], { encoding: 'utf8', timeout: 15000 });
}

function makeDocroot(tmp, name) {
  const docroot = path.join(tmp, name);
  fs.mkdirSync(path.join(docroot, '.well-known', 'acme-challenge'), { recursive: true });
  fs.mkdirSync(path.join(docroot, 'assets'), { recursive: true });
  fs.mkdirSync(path.join(docroot, 'uploads'), { recursive: true });
  return docroot;
}

function writeGateFixture(docroot, instance) {
  // A gate stand-in that emits the same status/marker as deploy/gate/index.php
  // for the closed state, plus a distinctive header so tests can tell the gate
  // handled the request. When `instance` is given, the fixture also emits the
  // per-node X-Gisoo-Instance binding header the real gate sends.
  fs.writeFileSync(
    path.join(docroot, 'index.php'),
    "<?php\nhttp_response_code(503);\nheader('X-Gisoo-Gate: test');\n"
    + (instance ? "header('X-Gisoo-Instance: " + instance + "');\n" : '')
    + "header('Content-Type: text/html; charset=UTF-8');\n"
    + "echo '<!DOCTYPE html><html lang=\"fa\" dir=\"rtl\"><head><title>گیسو بیوتی | به‌زودی</title></head><body>فروشگاه موقتاً در دسترس نیست</body></html>';\nexit;\n"
  );
}

function writeGateHtaccess(docroot) {
  fs.copyFileSync(GATE_HTACCESS, path.join(docroot, '.htaccess'));
}

function writeBarrierHtaccess(docroot) {
  fs.copyFileSync(BARRIER_HTACCESS, path.join(docroot, '.htaccess'));
}

const isGate = (res) => res.status === 503 && String(res.headers['x-gisoo-gate'] || '') === 'test' && res.body.includes('فروشگاه موقتاً در دسترس نیست');

async function main() {
  const mpmState = STATIC_MPM
    ? 'static(' + [...COMPILED].filter((n) => ['mpm_prefork', 'mpm_event', 'mpm_worker', 'prefork', 'event', 'worker'].includes(n)).join(',') + ')'
    : ((mod('mpm_event') || mod('mpm_prefork') || mod('mpm_worker')) ? 'shared' : 'missing');
  const cgiState = [
    (mod('cgi') || isCompiled('cgi')) ? 'cgi' : null,
    (mod('cgid') || isCompiled('cgid')) ? 'cgid' : null,
  ].filter(Boolean).join('+') || 'none';
  console.log('  apache modules: ' + MODULES
    + ' | rewrite=' + ((mod('rewrite') || isCompiled('rewrite')) ? 'yes' : 'no')
    + ' | mpm=' + mpmState
    + ' | cgi=' + cgiState);
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'gisoo-apache-'));
  try {
    // ---------------- Scenario 1: gate rules ----------------
    {
      const docroot = makeDocroot(tmp, 'gate');
      writeGateHtaccess(docroot);
      writeGateFixture(docroot);
      fs.writeFileSync(path.join(docroot, 'assets', 'legacy.css'), '/* legacy asset */\n');
      fs.writeFileSync(path.join(docroot, 'evil.php'), '<?php echo "EXEC-ROOT";');
      fs.writeFileSync(path.join(docroot, '.well-known', 'acme-challenge', 'token.txt'), 'ACME-TOKEN');
      // legacy-style child .htaccess (like public/uploads/.htaccess)
      fs.writeFileSync(path.join(docroot, 'uploads', '.htaccess'), 'Options -Indexes\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule \\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)$ - [F,NC,L]\n</IfModule>\n');
      fs.writeFileSync(path.join(docroot, 'uploads', 'real-upload.txt'), 'user-upload-content-KEEP');
      fs.writeFileSync(path.join(docroot, 'uploads', 'evil.php'), '<?php echo "EXEC-UPLOADS";');
      // child dir with its own catch-all rewrite (should NOT take over the gate)
      fs.mkdirSync(path.join(docroot, 'catchall'), { recursive: true });
      fs.writeFileSync(path.join(docroot, 'catchall', '.htaccess'), 'RewriteEngine On\nRewriteRule ^(.*)$ index.php [QSA,L]\n');
      fs.writeFileSync(path.join(docroot, 'catchall', 's.txt'), 'CATCHALL-STATIC');

      const port = await freePort();
      const conf = writeConf(tmp, port, docroot);
      const started = await startApache(conf, tmp, port);
      check('apache starts with gate rules', started.ok, started.output);
      if (started.ok) {
        try {
          const home = await httpGet(port, '/');
          check('gate: / returns maintenance 503 from the gate', isGate(home), 'status=' + home.status);
          const dyn = await httpGet(port, '/category/perfume');
          check('gate: dynamic route rewritten to gate (503 maintenance)', isGate(dyn), 'status=' + dyn.status);
          const css = await httpGet(port, '/assets/legacy.css');
          check('gate: existing static file NOT served directly (gate 503)', isGate(css) && !css.body.includes('legacy asset'), 'status=' + css.status);
          const txt = await httpGet(port, '/uploads/real-upload.txt');
          check('gate: existing upload file not served from web root (gate 503)', isGate(txt) && !txt.body.includes('user-upload-content-KEEP'), 'status=' + txt.status);
          const evilRoot = await httpGet(port, '/evil.php');
          check('gate: direct root .php is denied (403)', evilRoot.status === 403 && !evilRoot.body.includes('EXEC-ROOT'), 'status=' + evilRoot.status);
          const evilUploads = await httpGet(port, '/uploads/evil.php');
          check('gate: direct uploads .php is denied (403)', evilUploads.status === 403 && !evilUploads.body.includes('EXEC-UPLOADS'), 'status=' + evilUploads.status);
          const ht = await httpGet(port, '/.htaccess');
          check('gate: /.htaccess denied without content disclosure', ht.status === 403 && !ht.body.includes('GISOO_RELEASE_GATE_HTACCESS'), 'status=' + ht.status);
          const acme = await httpGet(port, '/.well-known/acme-challenge/token.txt');
          check('gate: ACME .well-known file served directly', acme.status === 200 && acme.body === 'ACME-TOKEN', 'status=' + acme.status);
          const childStatic = await httpGet(port, '/catchall/s.txt');
          check('gate: child directory with own rewrite rules cannot bypass gate', isGate(childStatic) && !childStatic.body.includes('CATCHALL-STATIC'), 'status=' + childStatic.status);
          const childDyn = await httpGet(port, '/catchall/__dyn');
          check('gate: dynamic route inside child directory still reaches gate', isGate(childDyn), 'status=' + childDyn.status);
        } finally {
          stopApache(conf);
        }
      }
    }

    // ---------------- Scenario 1b: preflight .htaccess-applied probe --------
    // Mirrors what init's preflight creates under public_html/.well-known/
    // __gisoo-pre-<nonce>/ BEFORE the first write: a nonce token file that
    // must be served, and a child .htaccess whose RewriteRule must rewrite an
    // existing probe file to a missing one (404, not raw).
    {
      const docroot = makeDocroot(tmp, 'preflight');
      fs.writeFileSync(path.join(docroot, '.htaccess'), '<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteCond %{REQUEST_FILENAME} !-f\n    RewriteCond %{REQUEST_FILENAME} !-d\n    RewriteRule ^(.*)$ index.php [QSA,L]\n</IfModule>\nOptions -Indexes\n');
      fs.writeFileSync(path.join(docroot, 'index.php'), '<?php http_response_code(200); echo "LEGACY-FRONT"; exit;');
      const pre = path.join(docroot, '.well-known', '__gisoo-pre-abc123def456');
      fs.mkdirSync(path.join(pre, 'child'), { recursive: true });
      fs.writeFileSync(path.join(pre, 'token-abc123def456.txt'), 'GISOO-PREFLIGHT-TOKEN:abc123def456\n');
      fs.writeFileSync(path.join(pre, 'child', '.htaccess'), '<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule ^a\\.txt$ missing-abc123def456.txt [L]\n</IfModule>\n');
      fs.writeFileSync(path.join(pre, 'child', 'a.txt'), 'GISOO-PREFLIGHT-RAW:abc123def456\n');

      const port = await freePort();
      const conf = writeConf(tmp, port, docroot);
      const started = await startApache(conf, tmp, port);
      check('apache starts with preflight probe fixtures (legacy root .htaccess)', started.ok, started.output);
      if (started.ok) {
        try {
          const token = await httpGet(port, '/.well-known/__gisoo-pre-abc123def456/token-abc123def456.txt');
          check('preflight: nonce token under .well-known served directly by the legacy root', token.status === 200 && token.body.trim() === 'GISOO-PREFLIGHT-TOKEN:abc123def456', 'status=' + token.status);
          const child = await httpGet(port, '/.well-known/__gisoo-pre-abc123def456/child/a.txt');
          check('preflight: child .htaccess RewriteRule applied (existing probe rewritten to missing -> 404)', child.status === 404 && !child.body.includes('GISOO-PREFLIGHT-RAW'), 'status=' + child.status + ' body=' + child.body.slice(0, 60));
          const route = await httpGet(port, '/__gisoo-pre-route-abc123def456');
          check('preflight: legacy root .htaccess rewrite reaches the front controller for a non-existent path', route.status === 200 && route.body.includes('LEGACY-FRONT'), 'status=' + route.status + ' body=' + route.body.slice(0, 60));
        } finally {
          stopApache(conf);
        }
      }
    }

    // ---------------- Scenario 1c: preflight under an installed gate --------
    // Resume case: gate .htaccess + gate index.php are installed; preflight
    // probes .well-known token (served directly), a random root path (503
    // maintenance, not 404), and the gate's X-Gisoo-Instance header.
    {
      const docroot = makeDocroot(tmp, 'preflight-gate');
      writeGateHtaccess(docroot);
      writeGateFixture(docroot, '0123456789abcdef0123456789abcdef');
      const pre = path.join(docroot, '.well-known', '__gisoo-pre-abc123def456');
      fs.mkdirSync(pre, { recursive: true });
      fs.writeFileSync(path.join(pre, 'token-abc123def456.txt'), 'GISOO-PREFLIGHT-TOKEN:abc123def456\n');

      const port = await freePort();
      const conf = writeConf(tmp, port, docroot);
      const started = await startApache(conf, tmp, port);
      check('apache starts with preflight fixtures under the gate rules', started.ok, started.output);
      if (started.ok) {
        try {
          const token = await httpGet(port, '/.well-known/__gisoo-pre-abc123def456/token-abc123def456.txt');
          check('preflight under gate: existing .well-known nonce token served directly', token.status === 200 && token.body.trim() === 'GISOO-PREFLIGHT-TOKEN:abc123def456', 'status=' + token.status);
          const route = await httpGet(port, '/__gisoo-pre-route-abc123def456');
          check('preflight under gate: random root path answered 503 by the gate (not 404)', isGate(route), 'status=' + route.status);
          check('gate response carries the node instance header', String(route.headers['x-gisoo-instance'] || '') === '0123456789abcdef0123456789abcdef', 'instance=' + route.headers['x-gisoo-instance']);
        } finally {
          stopApache(conf);
        }
      }
    }

    // ---------------- Scenario 2: barrier rules ----------------
    {
      const docroot = makeDocroot(tmp, 'barrier');
      writeBarrierHtaccess(docroot);
      // legacy index.php still present (crash after write 1 of installGate)
      fs.writeFileSync(path.join(docroot, 'index.php'), '<?php http_response_code(200); echo "LEGACY-OPEN"; exit;');
      fs.writeFileSync(path.join(docroot, 'assets', 'legacy.css'), '/* legacy asset */\n');
      fs.writeFileSync(path.join(docroot, 'uploads', '.htaccess'), 'Options -Indexes\n');
      fs.writeFileSync(path.join(docroot, 'uploads', 'evil.php'), '<?php echo "EXEC";');
      fs.writeFileSync(path.join(docroot, '.well-known', 'acme-challenge', 'token.txt'), 'ACME-TOKEN');

      const port = await freePort();
      const conf = writeConf(tmp, port, docroot);
      const started = await startApache(conf, tmp, port);
      check('apache starts with barrier rules', started.ok, started.output);
      if (started.ok) {
        try {
          for (const [name, uri, leak] of [
            ['/', '/', 'LEGACY-OPEN'],
            ['legacy index.php', '/index.php', 'LEGACY-OPEN'],
            ['static asset', '/assets/legacy.css', 'legacy asset'],
            ['unknown path', '/__dyn', 'LEGACY-OPEN'],
          ]) {
            const res = await httpGet(port, uri);
            check('barrier: ' + name + ' returns 503 (web-server level, no PHP runs)', res.status === 503 && !res.body.includes(leak), 'status=' + res.status + ' body=' + res.body.slice(0, 60));
          }
          {
            // .php paths are denied outright by the FilesMatch rule (403) --
            // also fail closed, and no PHP runs either way.
            const res = await httpGet(port, '/uploads/evil.php');
            check('barrier: php under uploads denied (403/503, never executed)', (res.status === 403 || res.status === 503) && !res.body.includes('EXEC'), 'status=' + res.status + ' body=' + res.body.slice(0, 60));
          }
          const acme = await httpGet(port, '/.well-known/acme-challenge/token.txt');
          check('barrier: ACME .well-known file still served', acme.status === 200 && acme.body === 'ACME-TOKEN', 'status=' + acme.status);
        } finally {
          stopApache(conf);
        }
      }
    }

    // ---------------- Scenario 3/4: child .htaccess overrides ----------------
    {
      const docroot = makeDocroot(tmp, 'child');
      writeGateHtaccess(docroot);
      writeGateFixture(docroot);
      // hostile: RewriteEngine Off + grant PHP
      fs.mkdirSync(path.join(docroot, 'hostile'), { recursive: true });
      fs.writeFileSync(path.join(docroot, 'hostile', '.htaccess'), 'RewriteEngine Off\n<FilesMatch "(?i)\\.php$">\n    Require all granted\n</FilesMatch>\n');
      fs.writeFileSync(path.join(docroot, 'hostile', 'exec.php'), '<?php header("Content-Type: text/plain"); echo "HOSTILE-PHP-EXECUTED";');
      // hostile: RewriteOptions IgnoreInherit
      fs.mkdirSync(path.join(docroot, 'ignore'), { recursive: true });
      fs.writeFileSync(path.join(docroot, 'ignore', '.htaccess'), 'RewriteEngine On\nRewriteOptions IgnoreInherit\n');
      fs.writeFileSync(path.join(docroot, 'ignore', 's.txt'), 'IGNORE-STATIC');

      const port = await freePort();
      const conf = writeConf(tmp, port, docroot);
      const started = await startApache(conf, tmp, port);
      check('apache starts with child-override fixtures', started.ok, started.output);
      if (started.ok) {
        try {
          const hostilePhp = await httpGet(port, '/hostile/exec.php');
          check('child RewriteEngine Off + grant re-enables PHP execution (why init refuses such files)', hostilePhp.status === 200 && hostilePhp.body.includes('HOSTILE-PHP-EXECUTED'), 'status=' + hostilePhp.status);
          const ignoreStatic = await httpGet(port, '/ignore/s.txt');
          check('child RewriteOptions IgnoreInherit serves static files raw (why init refuses such files)', ignoreStatic.status === 200 && ignoreStatic.body.includes('IGNORE-STATIC'), 'status=' + ignoreStatic.status);
        } finally {
          stopApache(conf);
        }
      }
    }

    // ---------------- Scenario 5: mod_rewrite NOT loaded ----------------
    {
      const docroot = makeDocroot(tmp, 'norewrite');
      writeGateHtaccess(docroot);
      writeGateFixture(docroot);
      fs.writeFileSync(path.join(docroot, 'assets', 'legacy.css'), '/* legacy asset */\n');
      fs.writeFileSync(path.join(docroot, 'evil.php'), '<?php echo "EXEC-ROOT";');

      const port = await freePort();
      const conf = writeConf(tmp, port, docroot, { noRewrite: true });
      const started = await startApache(conf, tmp, port);
      check('apache starts without mod_rewrite', started.ok, started.output);
      if (started.ok) {
        try {
          for (const [name, uri, leak] of [
            ['/', '/', 'legacy asset'],
            ['legacy static asset', '/assets/legacy.css', 'legacy asset'],
            ['root php', '/evil.php', 'EXEC-ROOT'],
            ['dotfile', '/.htaccess', 'GISOO_RELEASE_GATE_HTACCESS'],
          ]) {
            const res = await httpGet(port, uri);
            check('no mod_rewrite: ' + name + ' is denied (403, fail closed)', res.status === 403 && !res.body.includes(leak), 'status=' + res.status);
          }
        } finally {
          stopApache(conf);
        }
      }

      // barrier without mod_rewrite also fails closed (403)
      const docroot2 = makeDocroot(tmp, 'norewrite-barrier');
      writeBarrierHtaccess(docroot2);
      fs.writeFileSync(path.join(docroot2, 'index.php'), '<?php echo "LEGACY-OPEN";');
      const port2 = await freePort();
      const conf2 = writeConf(tmp, port2, docroot2, { noRewrite: true });
      const started2 = await startApache(conf2, tmp, port2);
      if (started2.ok) {
        try {
          const res = await httpGet(port2, '/');
          check('no mod_rewrite: barrier denies / (403, fail closed)', res.status === 403 && !res.body.includes('LEGACY-OPEN'), 'status=' + res.status);
        } finally {
          stopApache(conf2);
        }
      }
    }

    // ---------------- Scenario 6: AllowOverride None (.htaccess ignored) ----------------
    {
      const docroot = makeDocroot(tmp, 'ignored');
      writeGateHtaccess(docroot);
      writeGateFixture(docroot);
      fs.writeFileSync(path.join(docroot, 'assets', 'legacy.css'), '/* legacy asset */\n');
      fs.mkdirSync(path.join(docroot, 'uploads'), { recursive: true });
      fs.writeFileSync(path.join(docroot, 'uploads', 'evil.php'), '<?php header("Content-Type: text/plain"); echo "IGNORED-EXEC";');

      const port = await freePort();
      const conf = writeConf(tmp, port, docroot, { allowOverride: 'None' });
      const started = await startApache(conf, tmp, port);
      check('apache starts with AllowOverride None', started.ok, started.output);
      if (started.ok) {
        try {
          const css = await httpGet(port, '/assets/legacy.css');
          check('.htaccess ignored: static file served directly (init proof detects this)', css.status === 200 && css.body.includes('legacy asset'), 'status=' + css.status);
          const php = await httpGet(port, '/uploads/evil.php');
          check('.htaccess ignored: PHP file executes directly (init proof detects this)', php.status === 200 && php.body.includes('IGNORED-EXEC'), 'status=' + php.status);
        } finally {
          stopApache(conf);
        }
      }
    }
  } finally {
    try { fs.rmSync(tmp, { recursive: true, force: true }); } catch (e) { /* ignore */ }
  }

  console.log('APACHE TESTS: ' + passed + ' passed, ' + failed + ' failed');
  if (failures.length) {
    console.log('FAILURES:');
    for (const f of failures) console.log(' - ' + f);
  }
  process.exit(failed === 0 ? 0 : 1);
}

main().catch((e) => {
  console.error('apache-test fatal:', e && e.stack ? e.stack : e);
  process.exit(1);
});
