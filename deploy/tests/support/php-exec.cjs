#!/usr/bin/env node
/**
 * Dev/test-only PHP runner powered by @php-wasm/node.
 *
 * Modes:
 *   node php-exec.cjs cli <script.php> [args...]
 *       Runs a PHP CLI script against the real host filesystem (via php-wasm
 *       host mount). stdout/stderr pass through; exit code is the PHP exit code.
 *
 *   node php-exec.cjs http <docroot>
 *       Runs a single HTTP-like request against <docroot>/index.php using the
 *       CGI superglobals from env: HTTP_METHOD, HTTP_URI, HTTP_HEADERS (JSON),
 *       HTTP_BODY_B64. Prints a JSON object {status, headers, bodyB64, stderr,
 *       exitCode} on stdout.
 *
 * Not part of the deployed application; never shipped in release artifacts.
 */
'use strict';

const path = require('path');
const { PHP, sandboxedSpawnHandlerFactory } = require('@php-wasm/universal');
const { loadNodeRuntime, useHostFilesystem } = require('@php-wasm/node');

const mode = process.argv[2];

/**
 * Normalise a PHP CLI argv whose command is a version-suffixed PHP binary
 * (for example /usr/bin/php8.5 or php8.3 on a host with several PHP builds)
 * to the plain `php` command the php-wasm spawn handler understands.
 *
 * The release tooling resolves the host PHP CLI the way a real host would
 * (PHP_BINARY, then PATH) and version-suffixed binaries are legitimate there,
 * so the wasm test harness must accept them too instead of exiting 127.
 */
function normalisePhpArgv(argv) {
  if (!Array.isArray(argv) || argv.length === 0) return argv;
  const base = String(argv[0] ?? '').split('/').pop();
  if (base !== 'php' && /^php[0-9]+(\.[0-9]+)*$/i.test(base)) {
    return ['php', ...argv.slice(1)];
  }
  return argv;
}

async function makePhp(processId) {
  const runtimeId = await loadNodeRuntime('8.3', { emscriptenOptions: { processId } });
  const php = new PHP(runtimeId);
  useHostFilesystem(php);
  return php;
}

async function runCli() {
  const script = path.resolve(process.argv[3]);
  const args = process.argv.slice(4);
  const php = await makePhp(1);
  // Provide a PHP spawn handler so the release tool can run its isolated PHP
  // CLI child process (capability ping, gate barrier probe, health probe)
  // exactly as it would on a host with a real PHP CLI binary.
  let childSeq = 1;
  const sandboxedSpawn = sandboxedSpawnHandlerFactory(async () => {
    // A fresh wasm PHP instance per spawn: php-wasm children keep the argv of
    // their first run, so reusing one would replay stale arguments/output.
    childSeq++;
    const childPhp = await makePhp(childSeq);
    return { php: childPhp, reap: () => {} };
  });
  await php.setSpawnHandler((command, args = [], options = {}) => {
    if (Array.isArray(command)) {
      return sandboxedSpawn(normalisePhpArgv(command), args, options);
    }
    if (typeof command === 'string') {
      // Only rewrite the first token of a shell string; keep the rest verbatim
      // (arguments may contain spaces and quotes).
      const m = command.match(/^(\s*)(\S*\/)?(php[0-9]+(?:\.[0-9]+)*)(?=\s|$)/i);
      if (m) {
        return sandboxedSpawn(m[1] + 'php' + command.slice(m[0].length), args, options);
      }
    }
    return sandboxedSpawn(command, args, options);
  });
  // Honest simulation of a shared host with process functions disabled:
  // PHP itself is started with disable_functions, so function_exists('proc_open')
  // is false for the whole CLI run (same as php.ini disable_functions on a host).
  const phpArgs = ['php'];
  if (process.env.GISOO_TEST_DISABLE_PROC_OPEN === '1') {
    phpArgs.push('-d', 'disable_functions=proc_open,exec,shell_exec,system,passthru,popen');
  }
  phpArgs.push(script, ...args);
  let out;
  try {
    out = await php.cli(phpArgs, { env: { ...process.env } });
  } catch (e) {
    console.error('php-exec(cli) failed to start:', e && e.message ? e.message : e);
    process.exit(70);
  }
  const [stdout, stderr, code] = await Promise.all([
    out.stdoutText,
    out.stderrText,
    out.exitCode,
  ]);
  if (stdout) process.stdout.write(stdout);
  if (stderr) process.stderr.write(stderr);
  process.exit(code);
}

async function runHttp() {
  const docroot = process.argv[3];
  if (!docroot) {
    console.error('php-exec(http): missing docroot');
    process.exit(2);
  }
  const method = process.env.HTTP_METHOD || 'GET';
  const uri = process.env.HTTP_URI || '/';
  let headers = {};
  if (process.env.HTTP_HEADERS) {
    try { headers = JSON.parse(process.env.HTTP_HEADERS); } catch (e) { headers = {}; }
  }
  const body = process.env.HTTP_BODY_B64 ? Buffer.from(process.env.HTTP_BODY_B64, 'base64') : null;

  const php = await makePhp(1);
  const server = {};
  if (!headers.host) headers.host = 'test.local';
  for (const [k, v] of Object.entries(headers)) {
    server['HTTP_' + k.toUpperCase().replace(/-/g, '_')] = String(v);
  }
  server.REQUEST_URI = uri;
  server.REQUEST_METHOD = method;
  server.SERVER_PROTOCOL = 'HTTP/1.1';
  server.REMOTE_ADDR = '127.0.0.1';

  let response;
  try {
    const stream = await php.runStream({
      scriptPath: path.join(__dirname, 'cgi-bin.php'),
      relativeUri: uri,
      method,
      headers,
      body: body && body.length ? new Uint8Array(body) : undefined,
      env: { ...process.env, TEST_DOCROOT: docroot },
      $_SERVER: server,
    });
    const [status, respHeaders, stdoutBytes, stderr, exitCode] = await Promise.all([
      stream.httpStatusCode,
      stream.headers,
      stream.stdoutBytes,
      stream.stderrText,
      stream.exitCode,
    ]);
    response = {
      status,
      headers: respHeaders || {},
      bodyB64: Buffer.from(stdoutBytes || []).toString('base64'),
      stderr: stderr || '',
      exitCode,
    };
  } catch (e) {
    response = {
      status: 0,
      headers: {},
      bodyB64: '',
      error: e && e.message ? e.message : String(e),
      exitCode: 1,
    };
  }
  process.stdout.write(JSON.stringify(response));
  process.exit(0);
}

(async () => {
  if (mode === 'cli') {
    await runCli();
  } else if (mode === 'http') {
    await runHttp();
  } else {
    console.error('usage: php-exec.cjs cli <script> [args] | http <docroot>');
    process.exit(2);
  }
})().catch((e) => {
  console.error('php-exec fatal:', e && e.stack ? e.stack : e);
  process.exit(71);
});
