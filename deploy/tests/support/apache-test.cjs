#!/usr/bin/env node
/**
 * Real Apache httpd test for the deployed .htaccess rules.
 *
 * Runs only when a real Apache 2.4 binary is available:
 *   GISOO_TEST_APACHE_BIN=/usr/sbin/httpd node deploy/tests/support/apache-test.cjs
 *
 * Optional: GISOO_TEST_APACHE_ROOT (default: dirname(dirname(bin))) for the
 * ServerRoot containing modules/.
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
 *      PHP executes directly -- exactly what init's HTTP proof detects.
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
const MODULES = path.join(APACHE_ROOT, 'modules');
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

function httpGet(port, uri, timeoutMs = 25000) {
  return new Promise((resolve) => {
    const req = require('http').request(
      { host: '127.0.0.1', port, path: uri, method: 'GET', timeout: timeoutMs },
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

function writeConf(tmp, port, docroot, opts = {}) {
  const lines = [
    'ServerRoot "' + APACHE_ROOT + '"',
    'DefaultRuntimeDir ' + path.join(tmp, 'run'),
    'PidFile ' + path.join(tmp, 'run', 'httpd.pid'),
    'Listen 127.0.0.1:' + port,
    'ServerName localhost',
  ];
  const mods = ['unixd', 'authz_core', 'authz_host', 'dir', 'mime', 'log_config', 'alias', 'cgid', 'actions', 'env'];
  if (!opts.noRewrite) mods.push('rewrite');
  for (const m of mods) {
    const file = mod(m);
    if (file) lines.push('LoadModule ' + m + '_module "' + file + '"');
  }
  const types = path.join(APACHE_ROOT, 'conf', 'mime.types');
  lines.push(fs.existsSync(types) ? 'TypesConfig ' + types : 'AddType text/plain .txt');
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

function startApache(conf, tmp) {
  fs.mkdirSync(path.join(tmp, 'run'), { recursive: true });
  const res = spawnSync(APACHE_BIN, ['-f', conf, '-k', 'start'], { encoding: 'utf8', timeout: 15000 });
  return { ok: res.status === 0, output: (res.stdout || '') + (res.stderr || '') };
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

function writeGateFixture(docroot) {
  // A gate stand-in that emits the same status/marker as deploy/gate/index.php
  // for the closed state, plus a distinctive header so tests can tell the gate
  // handled the request.
  fs.writeFileSync(
    path.join(docroot, 'index.php'),
    "<?php\nhttp_response_code(503);\nheader('X-Gisoo-Gate: test');\nheader('Content-Type: text/html; charset=UTF-8');\n"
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
      const started = startApache(conf, tmp);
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
      const started = startApache(conf, tmp);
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
      const started = startApache(conf, tmp);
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
      const started = startApache(conf, tmp);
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
      const started2 = startApache(conf2, tmp);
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
      const started = startApache(conf, tmp);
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
