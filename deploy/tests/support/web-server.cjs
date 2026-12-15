#!/usr/bin/env node
/**
 * Dev/test-only HTTP server stand-in for the host web server.
 *
 * Used by deploy/tests/run.cjs so that `deploy/release.php init` can prove the
 * barrier through real HTTP requests (curl in the CLI child process) without
 * needing Apache on the test machine. It reads the site's ACTUAL
 * public_html/.htaccess and child .htaccess files on every request and applies
 * the same decisions Apache does for the rules deployed by deploy/release.php:
 *
 *   - gate .htaccess (gisoo-gate-mode: gate):
 *       dotfiles (except .well-known) -> 403
 *       /index.php                    -> execute the gate
 *       any .php/.phtml/.phar/.cgi/... except /index.php -> 403
 *       existing file under /.well-known/ -> served statically
 *       everything else               -> execute public_html/index.php (gate),
 *                                        REQUEST_URI preserved
 *       child directory .htaccess that disables rewriting -> Apache would
 *       serve that directory directly; this server mirrors that so tests can
 *       assert init detects it (init refuses such files before touching disk).
 *   - barrier .htaccess (gisoo-gate-mode: barrier):
 *       existing file under /.well-known/ -> served statically
 *       everything else               -> 503 (rewrite-level, no PHP runs)
 *   - no GISOO marker (legacy web root or .htaccess ignored):
 *       static files served directly; .php files executed directly; missing
 *       paths -> 404 (the legacy catch-all rewrite to index.php is mirrored
 *       too when the file contains a RewriteRule ... index.php)
 *   - WEB_MODE_FILE contents:
 *       "normal"       behavior above (default)
 *       "no-rewrite"   mod_rewrite unavailable: gate/barrier .htaccess fall
 *                      back to their <IfModule !mod_rewrite.c> deny-all (403);
 *                      legacy .htaccess rewrite rules do nothing
 *       "ignore-htaccess" AllowOverride None: .htaccess files ignored entirely
 *
 * This is a simulation of Apache, not Apache itself. deploy/tests/run.cjs
 * additionally runs the same rules against a real Apache httpd when
 * GISOO_TEST_APACHE_BIN is set (see the Apache test section).
 *
 * Usage: node web-server.cjs <docroot> <portFile>
 *   Prints nothing; writes the listening port to <portFile> once ready.
 */
'use strict';

const fs = require('fs');
const http = require('http');
const path = require('path');

const { PHP } = require('@php-wasm/universal');
const { loadNodeRuntime, useHostFilesystem } = require('@php-wasm/node');

const initialDocroot = path.resolve(process.argv[2] || '');
const portFile = process.argv[3] || '';
const docrootFile = process.env.WEB_DOCROOT_FILE || '';
const modeFile = process.env.WEB_MODE_FILE || '';

// The test suite runs many independent sites sequentially through ONE server
// process; it switches the active docroot by writing to WEB_DOCROOT_FILE.
function currentDocroot() {
  if (docrootFile) {
    try {
      const d = fs.readFileSync(docrootFile, 'utf8').trim();
      if (d) return path.resolve(d);
    } catch (e) { /* fall back */ }
  }
  return initialDocroot;
}

function httpMode() {
  if (!modeFile) return 'normal';
  try {
    return fs.readFileSync(modeFile, 'utf8').trim() || 'normal';
  } catch (e) {
    return 'normal';
  }
}

// --- tiny PHP runner (one reused php-wasm instance; requests are serialized) ---
let phpPromise = null;
let queue = Promise.resolve();

async function getPhp() {
  if (!phpPromise) {
    phpPromise = (async () => {
      const runtimeId = await loadNodeRuntime('8.3', { emscriptenOptions: { processId: 1 } });
      const php = new PHP(runtimeId);
      useHostFilesystem(php);
      return php;
    })();
  }
  return phpPromise;
}

function runPhpSequential(scriptPath, req, docroot) {
  const job = queue.then(async () => {
    const php = await getPhp();
    const server = {};
    for (const [k, v] of Object.entries(req.headers || {})) {
      server['HTTP_' + k.toUpperCase().replace(/-/g, '_')] = Array.isArray(v) ? v.join(', ') : String(v);
    }
    const rel = '/' + path.relative(docroot, scriptPath).split(path.sep).join('/');
    server.REQUEST_URI = req.url;
    server.REQUEST_METHOD = req.method;
    server.QUERY_STRING = (req.url.split('?')[1] || '');
    server.SERVER_PROTOCOL = 'HTTP/1.1';
    server.REMOTE_ADDR = '127.0.0.1';
    server.SERVER_NAME = (req.headers.host || 'localhost').split(':')[0];
    server.HTTP_HOST = String(req.headers.host || 'localhost');
    server.SCRIPT_NAME = rel;
    server.PHP_SELF = rel;
    server.SCRIPT_FILENAME = scriptPath;
    server.DOCUMENT_ROOT = docroot;
    if (req.body && req.body.length) {
      server.CONTENT_LENGTH = String(req.body.length);
      if (req.headers['content-type']) server.CONTENT_TYPE = String(req.headers['content-type']);
    }
    const stream = await php.runStream({
      scriptPath,
      relativeUri: req.url,
      method: req.method,
      headers: req.headers || {},
      body: req.body && req.body.length ? new Uint8Array(req.body) : undefined,
      $_SERVER: server,
    });
    const [status, headers, stdoutBytes] = await Promise.all([
      stream.httpStatusCode,
      stream.headers,
      stream.stdoutBytes,
    ]);
    return {
      status: typeof status === 'number' && status > 0 ? status : 200,
      headers: headers || {},
      body: Buffer.from(stdoutBytes || []),
    };
  });
  queue = job.catch(() => {});
  return job;
}

// --- .htaccess model ---------------------------------------------------------

function readFileSafe(file) {
  try {
    return fs.readFileSync(file, 'utf8');
  } catch (e) {
    return null;
  }
}

function htaccessMode(content) {
  if (typeof content !== 'string' || content.indexOf('GISOO_RELEASE_GATE_HTACCESS') === -1) {
    return 'none';
  }
  const m = content.match(/^#\s*gisoo-gate-mode:\s*([a-z]+)\s*$/m);
  return m ? m[1] : 'gate';
}

const PHP_EXT = /\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)$/i;

function statFile(p) {
  try {
    const st = fs.statSync(p);
    return st.isFile() ? st : null;
  } catch (e) {
    return null;
  }
}

/**
 * Apache semantics for the deployed rules. Returns a response descriptor:
 *   { kind: 'file', path }            serve statically
 *   { kind: 'php', path }             execute that PHP file
 *   { kind: 'deny', status }          403/404/405 plain
 *   { kind: 'status', status, text }  fixed response (503 barrier)
 */
function resolveRequest(urlPath, docroot) {
  const mode = httpMode();

  // Path normalization like Apache (percent-decoded path, reject traversal).
  let decoded;
  try {
    decoded = decodeURIComponent(urlPath);
  } catch (e) {
    return { kind: 'deny', status: 400 };
  }
  if (decoded.indexOf('\0') !== -1 || decoded.indexOf('\\') !== -1) return { kind: 'deny', status: 400 };
  const segments = decoded.split('/');
  if (segments.some((s) => s === '..')) return { kind: 'deny', status: 400 };
  const rel = decoded.replace(/^\/+/, '');
  const target = path.join(docroot, rel);
  if (target !== docroot && !target.startsWith(docroot + path.sep)) return { kind: 'deny', status: 400 };

  const rootHt = readFileSafe(path.join(docroot, '.htaccess'));
  const modeHt = mode === 'ignore-htaccess' ? 'none' : htaccessMode(rootHt);

  // Child .htaccess that disables rewriting: Apache serves that subtree
  // directly. Mirror it so tests can prove init fails/refuses for such a tree.
  if (mode !== 'ignore-htaccess' && modeHt !== 'none') {
    let dir = target;
    let found = false;
    while (true) {
      try {
        if (fs.statSync(dir).isFile()) dir = path.dirname(dir);
      } catch (e) { /* keep */ }
      if (dir === docroot || !dir.startsWith(docroot)) break;
      const childHt = readFileSafe(path.join(dir, '.htaccess'));
      if (typeof childHt === 'string') {
        const clean = childHt.replace(/^\s*#.*$/gm, '');
        if (/\bRewriteEngine\s+Off\b/i.test(clean) || /\bRewriteOptions\b[^\r\n]*\bIgnoreInherit\b/i.test(clean)) {
          found = true;
          break;
        }
      }
      const parent = path.dirname(dir);
      if (parent === dir) break;
      dir = parent;
    }
    if (found) {
      const st = statFile(target);
      if (st) {
        if (PHP_EXT.test(target)) return { kind: 'php', path: target };
        return { kind: 'file', path: target };
      }
      if (fs.existsSync(target) && fs.statSync(target).isDirectory()) {
        const idx = path.join(target, 'index.php');
        if (statFile(idx)) return { kind: 'php', path: idx };
      }
      return { kind: 'deny', status: 404 };
    }
  }

  if (modeHt === 'barrier') {
    if (mode === 'no-rewrite') return { kind: 'deny', status: 403 };
    if (decoded.startsWith('/.well-known/')) {
      const st = statFile(target);
      if (st && !PHP_EXT.test(target)) return { kind: 'file', path: target };
      return { kind: 'deny', status: 404 };
    }
    return { kind: 'status', status: 503, text: 'Service Unavailable' };
  }

  if (modeHt === 'gate') {
    if (mode === 'no-rewrite') {
      // <IfModule !mod_rewrite.c> deny-all, but the FilesMatch authz rule still
      // lets nothing except index.php through... index.php cannot be routed to,
      // so every URL is 403.
      return { kind: 'deny', status: 403 };
    }
    // dotfiles (except .well-known) -> 403
    if (/(^|\/)\.(?!well-known(\/|$))/.test(decoded)) return { kind: 'deny', status: 403 };
    if (decoded === '/index.php') return { kind: 'php', path: path.join(docroot, 'index.php') };
    if (PHP_EXT.test(decoded)) return { kind: 'deny', status: 403 };
    if (decoded.startsWith('/.well-known/')) {
      const st = statFile(target);
      if (st) return { kind: 'file', path: target };
      // not an existing file: falls through to the gate (same as Apache)
    }
    return { kind: 'php', path: path.join(docroot, 'index.php') };
  }

  // No GISOO marker: legacy web root or .htaccess ignored.
  const legacyCatchAllNoCond = mode !== 'no-rewrite' && typeof rootHt === 'string'
    && /RewriteRule\s+\^\(\.\*\)\$\s+index\.php\b/i.test(rootHt)
    && !/RewriteCond\s+%\{REQUEST_FILENAME\}\s+!-f/i.test(rootHt);
  if (legacyCatchAllNoCond && !PHP_EXT.test(target) && decoded !== '/index.php') {
    const legacyIndex = path.join(docroot, 'index.php');
    if (statFile(legacyIndex)) return { kind: 'php', path: legacyIndex };
  }
  const st = statFile(target);
  if (st) {
    if (PHP_EXT.test(target)) return { kind: 'php', path: target };
    return { kind: 'file', path: target };
  }
  if (fs.existsSync(target) && fs.statSync(target).isDirectory()) {
    const idx = path.join(target, 'index.php');
    if (statFile(idx)) return { kind: 'php', path: idx };
    return { kind: 'deny', status: 403 };
  }
  // Legacy catch-all rewrite (public/.htaccess): only if rewriting is on.
  if (mode !== 'no-rewrite' && typeof rootHt === 'string' && /RewriteRule\s+\^\(\.\*\)\$\s+index\.php\b/i.test(rootHt)) {
    return { kind: 'php', path: path.join(docroot, 'index.php') };
  }
  return { kind: 'deny', status: 404 };
}

const server = http.createServer((req, res) => {
  const chunks = [];
  req.on('data', (c) => chunks.push(c));
  req.on('end', async () => {
    try {
      const urlPath = (req.url || '/').split('?')[0] || '/';
      const docroot = currentDocroot();
      const decision = resolveRequest(urlPath, docroot);
      if (decision.kind === 'deny') {
        res.writeHead(decision.status, { 'content-type': 'text/plain' });
        res.end(decision.status === 403 ? 'Forbidden' : decision.status === 404 ? 'Not Found' : 'Bad Request');
        return;
      }
      if (decision.kind === 'status') {
        res.writeHead(decision.status, { 'content-type': 'text/plain' });
        res.end(decision.text);
        return;
      }
      if (decision.kind === 'file') {
        const body = fs.readFileSync(decision.path);
        res.writeHead(200, {
          'content-type': 'application/octet-stream',
          'content-length': String(body.length),
        });
        res.end(req.method === 'HEAD' ? undefined : body);
        return;
      }
      const result = await runPhpSequential(decision.path, {
        url: req.url || '/',
        method: req.method || 'GET',
        headers: req.headers,
        body: Buffer.concat(chunks),
      }, docroot);
      const headers = {};
      for (const [k, v] of Object.entries(result.headers || {})) {
        if (k.toLowerCase() === 'transfer-encoding' || k.toLowerCase() === 'connection') continue;
        headers[k] = Array.isArray(v) ? v.join(', ') : String(v);
      }
      res.writeHead(result.status, headers);
      res.end(req.method === 'HEAD' ? undefined : result.body);
    } catch (e) {
      res.writeHead(500, { 'content-type': 'text/plain' });
      res.end('web-server error: ' + (e && e.message ? e.message : String(e)));
    }
  });
});

server.listen(0, '127.0.0.1', () => {
  if (portFile) fs.writeFileSync(portFile, String(server.address().port));
  process.stdout.write('web-server listening ' + server.address().port + '\n');
});

process.on('SIGTERM', () => process.exit(0));
process.on('SIGINT', () => process.exit(0));
