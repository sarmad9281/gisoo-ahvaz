#!/usr/bin/env node
/**
 * Test-only stand-in for the GitHub Git Data API used by artifact provenance.
 *
 * Runs as a separate process so it can answer requests while the test runner is
 * blocked in spawnSync(). It serves a registry file that the test runner writes
 * synchronously:
 *
 *   {
 *     "commits": { "<commit-sha>": "<root-tree-sha>" },
 *     "trees":   { "<tree-sha>": { "sha": "...", "truncated": false, "tree": [ ... ] } }
 *   }
 *
 * Usage: node provenance-server.cjs <registry.json> <port-file>
 * Writes the chosen port to <port-file> once listening. Not part of the
 * deployed application; never shipped in release artifacts.
 */
'use strict';

const fs = require('fs');
const http = require('http');

const registryFile = process.argv[2];
const portFile = process.argv[3];
if (!registryFile || !portFile) {
  console.error('usage: provenance-server.cjs <registry.json> <port-file>');
  process.exit(2);
}

// Failures can be injected per registry to test fail-closed behaviour:
// "fail": "404" | "500" | "invalid-json" | "truncated" | "bad-tree-sha"
function loadRegistry() {
  try {
    return JSON.parse(fs.readFileSync(registryFile, 'utf8'));
  } catch (e) {
    return { commits: {}, trees: {} };
  }
}

function send(res, status, body, contentType) {
  const payload = typeof body === 'string' ? body : JSON.stringify(body);
  res.writeHead(status, { 'content-type': contentType || 'application/json; charset=utf-8' });
  res.end(payload);
}

const server = http.createServer((req, res) => {
  const url = new URL(req.url, 'http://127.0.0.1');
  const pathname = url.pathname;
  const reg = loadRegistry();

  if (reg.fail === '500') {
    send(res, 500, { message: 'injected failure' });
    return;
  }
  if (reg.fail === 'invalid-json') {
    send(res, 200, '<html>not json</html>', 'text/html');
    return;
  }

  const commitMatch = /^\/repos\/[^/]+\/[^/]+\/git\/commits\/([^/]+)$/.exec(pathname);
  if (commitMatch) {
    const sha = decodeURIComponent(commitMatch[1]);
    if (reg.fail === '404' || !reg.commits || !Object.prototype.hasOwnProperty.call(reg.commits, sha)) {
      send(res, 404, { message: 'Not Found' });
      return;
    }
    send(res, 200, { sha, tree: { sha: reg.commits[sha] } });
    return;
  }

  const treeMatch = /^\/repos\/[^/]+\/[^/]+\/git\/trees\/([^/]+)$/.exec(pathname);
  if (treeMatch) {
    const sha = decodeURIComponent(treeMatch[1]);
    if (reg.fail === '404' || !reg.trees || !Object.prototype.hasOwnProperty.call(reg.trees, sha)) {
      send(res, 404, { message: 'Not Found' });
      return;
    }
    const tree = JSON.parse(JSON.stringify(reg.trees[sha]));
    if (reg.fail === 'truncated') {
      tree.truncated = true;
    }
    if (reg.fail === 'bad-tree-sha') {
      tree.sha = '0'.repeat(40);
    }
    send(res, 200, tree);
    return;
  }

  send(res, 404, { message: 'Not Found' });
});

server.listen(0, '127.0.0.1', () => {
  fs.writeFileSync(portFile, String(server.address().port));
});

process.on('SIGTERM', () => {
  server.close(() => process.exit(0));
});
