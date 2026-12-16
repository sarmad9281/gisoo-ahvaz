#!/usr/bin/env node
/**
 * Dev/test-only CGI wrapper: lets a REAL Apache execute .php files using the
 * php-wasm runtime (no system PHP needed).
 *
 * Apache is configured in the test harness with:
 *   ScriptAlias /__gisoo_php_cgi/ "<this directory>/"
 *   <Directory ".../support/"> Options +ExecCGI; AddHandler cgi-script .cjs
 *   Action application/x-gisoo-php /__gisoo_php_cgi/php-cgi.cjs
 *   AddType application/x-gisoo-php .php
 *
 * For every request Apache runs this script as a CGI process; it loads the
 * target .php file (PATH_TRANSLATED) through @php-wasm/node against the real
 * host filesystem and writes a CGI response. This is test tooling only — it is
 * never copied into release artifacts.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { PHP } = require('@php-wasm/universal');
const { loadNodeRuntime, useHostFilesystem } = require('@php-wasm/node');

function readStdin() {
  return new Promise((resolve) => {
    const chunks = [];
    process.stdin.on('data', (c) => chunks.push(c));
    process.stdin.on('end', () => resolve(Buffer.concat(chunks)));
    process.stdin.on('error', () => resolve(Buffer.concat(chunks)));
  });
}

async function main() {
  const env = process.env;
  const target = env.PATH_TRANSLATED || env.SCRIPT_FILENAME || '';
  if (!target || !fs.existsSync(target)) {
    process.stdout.write('Status: 404\r\nContent-Type: text/plain\r\n\r\nCGI target missing\n');
    return;
  }
  const method = (env.REQUEST_METHOD || 'GET').toUpperCase();
  const docroot = env.DOCUMENT_ROOT || path.dirname(target);
  const rel = '/' + path.relative(docroot, target).split(path.sep).join('/');

  const server = {
    REQUEST_URI: env.REQUEST_URI || '/',
    REQUEST_METHOD: method,
    QUERY_STRING: env.QUERY_STRING || '',
    SERVER_PROTOCOL: env.SERVER_PROTOCOL || 'HTTP/1.1',
    SERVER_NAME: env.SERVER_NAME || 'localhost',
    SERVER_PORT: env.SERVER_PORT || '80',
    REMOTE_ADDR: env.REMOTE_ADDR || '127.0.0.1',
    GATEWAY_INTERFACE: 'CGI/1.1',
    SCRIPT_NAME: rel,
    PHP_SELF: rel,
    SCRIPT_FILENAME: target,
    DOCUMENT_ROOT: docroot,
    PATH_INFO: env.PATH_INFO || '',
    CONTENT_TYPE: env.CONTENT_TYPE || '',
    CONTENT_LENGTH: env.CONTENT_LENGTH || '',
  };
  if (env.HTTPS && env.HTTPS !== 'off') server.HTTPS = env.HTTPS;
  for (const [k, v] of Object.entries(env)) {
    if (k.startsWith('HTTP_')) server[k] = v;
  }

  let bodyBytes;
  const len = parseInt(env.CONTENT_LENGTH || '0', 10);
  if (Number.isFinite(len) && len > 0) bodyBytes = new Uint8Array(await readStdin());

  const runtimeId = await loadNodeRuntime('8.3', { emscriptenOptions: { processId: process.pid } });
  const php = new PHP(runtimeId);
  useHostFilesystem(php);

  const headers = {};
  for (const [k, v] of Object.entries(env)) {
    if (k.startsWith('HTTP_')) {
      const name = k.slice(5).toLowerCase().replace(/_/g, '-');
      headers[name] = v;
    }
  }
  if (env.CONTENT_TYPE) headers['content-type'] = env.CONTENT_TYPE;

  let res;
  try {
    res = await php.run({
      scriptPath: target,
      relativeUri: env.REQUEST_URI || '/',
      method,
      headers,
      body: bodyBytes,
      $_SERVER: server,
    });
  } catch (e) {
    process.stderr.write('php-cgi wrapper error: ' + (e && e.stack ? e.stack : e) + '\n');
    process.stdout.write('Status: 500\r\nContent-Type: text/plain\r\n\r\nCGI wrapper error\n');
    return;
  }

  let out = '';
  const status = res.httpStatusCode || 200;
  if (status !== 200) out += 'Status: ' + status + '\r\n';
  for (const [name, value] of Object.entries(res.headers || {})) {
    if (name.toLowerCase() === 'status') continue;
    const values = Array.isArray(value) ? value : [value];
    for (const v of values) out += name + ': ' + v + '\r\n';
  }
  out += '\r\n';
  process.stdout.write(out);
  if (method !== 'HEAD') {
    const body = res.bytes instanceof Uint8Array ? Buffer.from(res.bytes) : Buffer.from(res.text || '', 'utf8');
    process.stdout.write(body);
  }
}

// php-wasm keeps Node's event loop alive after a request (lazy handles), so a
// CGI process that just returns would never exit and Apache would wait for
// EOF until its timeout. Flush stdout, then exit explicitly.
function finish() {
  process.stdout.write('', () => process.exit(0));
  setTimeout(() => process.exit(0), 1500).unref();
}

main().then(finish).catch((e) => {
  process.stderr.write('php-cgi wrapper fatal: ' + (e && e.stack ? e.stack : e) + '\n');
  process.stdout.write('Status: 500\r\nContent-Type: text/plain\r\n\r\nCGI wrapper fatal\n', () => process.exit(0));
});
