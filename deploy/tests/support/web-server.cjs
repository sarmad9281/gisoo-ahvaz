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
 * Parse the mod_rewrite subset used by this repo and its test fixtures.
 * Returns { engine: true|false|null, options: Set, rules: [{conds, pattern,
 * subst, flags}] }. Comments are stripped first; <IfModule mod_rewrite.c>
 * blocks are modeled as active when mod_rewrite is loaded (the caller decides
 * that with WEB_MODE_FILE=no-rewrite).
 */
function parseHtaccess(content) {
  const clean = String(content).replace(/^\s*#.*$/gm, '');
  const out = { engine: null, options: new Set(), rules: [] };
  const lines = clean.split(/\r?\n/);
  for (let i = 0; i < lines.length; i++) {
    const line = lines[i].trim();
    if (!line) continue;
    let m;
    if ((m = line.match(/^RewriteEngine\s+(On|Off)\b/i))) {
      out.engine = /^on$/i.test(m[1]);
      continue;
    }
    if ((m = line.match(/^RewriteOptions\b(.*)$/i))) {
      const opts = m[1].toLowerCase();
      if (/\binheritdownbefore\b/.test(opts)) out.options.add('inheritDownBefore');
      else if (/\binheritdown\b/.test(opts)) out.options.add('inheritDown');
      if (/\binheritbefore\b/.test(opts)) out.options.add('inheritBefore');
      else if (/\binherit\b/.test(opts)) out.options.add('inherit');
      if (/\bignoreinherit\b/.test(opts)) out.options.add('ignoreInherit');
      continue;
    }
    if ((m = line.match(/^RewriteCond\s+(\S+)\s+(\S+)\s*$/i))) {
      out._pendingConds = out._pendingConds || [];
      out._pendingConds.push({ test: m[1], pattern: m[2] });
      continue;
    }
    if ((m = line.match(/^RewriteRule\s+(\S+)\s+(\S+)(?:\s+\[([^\]]*)\])?/i))) {
      out.rules.push({
        conds: out._pendingConds || [],
        pattern: m[1],
        subst: m[2],
        flags: (m[3] || '').toLowerCase(),
      });
      out._pendingConds = [];
      continue;
    }
    if (/^RewriteRule\b/i.test(line)) out._pendingConds = [];
  }
  delete out._pendingConds;
  return out;
}

function condMatches(cond, target) {
  const t = cond.test.toUpperCase();
  let ok = false;
  if (t === '%{REQUEST_FILENAME}') {
    const p = cond.pattern;
    if (p === '-f' || p === '-s') ok = !!statFile(target);
    else if (p === '!-f' || p === '!-s') ok = !statFile(target);
    else if (p === '-d') { try { ok = fs.statSync(target).isDirectory(); } catch (e) { ok = false; } }
    else if (p === '!-d') { try { ok = !fs.statSync(target).isDirectory(); } catch (e) { ok = true; } }
    else return false;
    return ok;
  }
  return false;
}

/**
 * Apache semantics for the deployed rules + the .htaccess files test fixtures
 * write into child directories. Returns a response descriptor:
 *   { kind: 'file', path }            serve statically
 *   { kind: 'php', path }             execute that PHP file
 *   { kind: 'deny', status }          403/404/400 plain
 *   { kind: 'status', status, text }  fixed response (barrier 503 / R=503)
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

  const ignoreHtaccess = mode === 'ignore-htaccess';
  const rawRootHt = ignoreHtaccess ? null : readFileSafe(path.join(docroot, '.htaccess'));
  const rootMode = htaccessMode(rawRootHt);

  const plain = () => {
    const st = statFile(target);
    if (st) return PHP_EXT.test(target) ? { kind: 'php', path: target } : { kind: 'file', path: target };
    try {
      if (fs.statSync(target).isDirectory()) {
        const idx = path.join(target, 'index.php');
        if (statFile(idx)) return { kind: 'php', path: idx };
        return { kind: 'deny', status: 403 };
      }
    } catch (e) { /* missing */ }
    return null;
  };

  // ---- per-directory .htaccess chain (docroot .. target dir) --------------
  const files = [];
  if (typeof rawRootHt === 'string') files.push({ dir: docroot, parsed: parseHtaccess(rawRootHt) });
  if (!ignoreHtaccess) {
    let dir = target;
    try { if (fs.statSync(dir).isFile()) dir = path.dirname(dir); } catch (e) { /* keep */ }
    const chain = [];
    while (dir !== docroot && dir.startsWith(docroot + path.sep)) {
      chain.unshift(dir);
      dir = path.dirname(dir);
    }
    for (const d of chain) {
      const ht = readFileSafe(path.join(d, '.htaccess'));
      if (typeof ht === 'string') files.push({ dir: d, parsed: parseHtaccess(ht) });
    }
  }

  // A child .htaccess that disables rewriting: Apache serves that subtree
  // directly (verified on Apache 2.4 in the apache test). Mirror it so init's
  // preflight refusal and proofs can be tested.
  const childDisabled = files.some((f) => f.dir !== docroot
    && (f.parsed.engine === false || f.parsed.options.has('ignoreInherit')));
  if (childDisabled) {
    const p = plain();
    if (p) return p;
    return { kind: 'deny', status: 404 };
  }

  // ---- effective rewrite configuration (deepest .htaccess merged with parents)
  const rootParsed = files.length && files[0].dir === docroot ? files[0].parsed : null;
  const last = files.length ? files[files.length - 1].parsed : null;
  let engineSet = false;
  let engine = false;
  for (const f of files) {
    if (f.parsed.engine !== null) { engineSet = true; engine = f.parsed.engine; }
  }
  let rules = [];
  if (last) {
    const parentRules = rootParsed && files.length > 1 ? rootParsed.rules : [];
    const lastRules = last.rules;
    if (last.options.has('inheritBefore')) rules = parentRules.concat(lastRules);
    else if (last.options.has('inherit')) rules = lastRules.concat(parentRules);
    else if (rootParsed && rootParsed.options.has('inheritDownBefore') && !last.options.has('ignoreInherit')) rules = parentRules.concat(lastRules);
    else if (rootParsed && rootParsed.options.has('inheritDown') && !last.options.has('ignoreInherit')) rules = lastRules.concat(parentRules);
    else rules = lastRules;
  }
  const modRewrite = mode !== 'no-rewrite';

  // Gate/barrier .htaccess without mod_rewrite: their <IfModule !mod_rewrite.c>
  // block denies everything (403).
  if (!modRewrite && (rootMode === 'gate' || rootMode === 'barrier')) {
    return { kind: 'deny', status: 403 };
  }

  if (modRewrite && engineSet && engine && rules.length > 0) {
    // Evaluate the merged rules. Conditions and patterns are matched against
    // the path relative to the deepest .htaccess directory (Apache per-dir).
    const deepestDir = files.length ? files[files.length - 1].dir : docroot;
    const dprefix = path.relative(docroot, deepestDir).split(path.sep).join('/');
    let uri = decoded.replace(/^\/+/, '');
    if (dprefix !== '' && (uri === dprefix || uri.startsWith(dprefix + '/'))) {
      uri = uri === dprefix ? '' : uri.slice(dprefix.length + 1);
    }
    let result = null;
    let rewritten = null;
    for (const r of rules) {
      let condOk = true;
      for (const c of r.conds) {
        if (!condMatches(c, target)) { condOk = false; break; }
      }
      if (!condOk) continue;
      let re;
      try { re = new RegExp(r.pattern, 'i'); } catch (e) { continue; }
      if (!re.test(uri)) continue;
      const rm = r.flags.match(/\br=(\d{3})\b/);
      if (rm) {
        const code = Number(rm[1]);
        return { kind: 'status', status: code, text: code === 503 ? 'Service Unavailable' : 'Error' };
      }
      if (r.subst === '-') {
        if (/(^|,|\s)f(,|\s|$)/.test(r.flags)) return { kind: 'deny', status: 403 };
        if (/(^|,|\s)l(,|\s|$)/.test(r.flags)) { result = { kind: 'stop' }; break; }
        continue; // no flag: rule matched, do nothing, keep evaluating
      }
      rewritten = r.subst;
      if (/(^|,|\s)l(,|\s|$)/.test(r.flags)) break;
    }
    if (result && result.kind === 'stop') {
      const p = plain();
      if (p) return p;
      return { kind: 'deny', status: 404 };
    }
    if (rewritten !== null) {
      const sub = rewritten.replace(/\?.*$/, '');
      const newTarget = sub.startsWith('/')
        ? path.join(docroot, sub.replace(/^\/+/, ''))
        : path.join(deepestDir, sub);
      if (newTarget === path.join(docroot, 'index.php')) {
        if (statFile(newTarget)) return { kind: 'php', path: newTarget };
        return { kind: 'deny', status: 404 };
      }
      const st = statFile(newTarget);
      if (st) return PHP_EXT.test(newTarget) ? { kind: 'php', path: newTarget } : { kind: 'file', path: newTarget };
      try {
        if (fs.statSync(newTarget).isDirectory()) {
          const idx = path.join(newTarget, 'index.php');
          if (statFile(idx)) return { kind: 'php', path: idx };
        }
      } catch (e) { /* missing */ }
      return { kind: 'deny', status: 404 };
    }
    // No rule matched -> normal static/PHP handling (existing file wins).
    const p = plain();
    if (p) return p;
    return { kind: 'deny', status: 404 };
  }

  // Rewriting not active (no .htaccess, .htaccess ignored, no rewrite rules,
  // engine off): plain serving. PHP executes directly; missing paths 404.
  const p = plain();
  if (p) return p;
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
