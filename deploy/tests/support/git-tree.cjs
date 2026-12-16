'use strict';

/**
 * Test-only helper: compute real git blob/tree SHAs for a set of files, exactly
 * like `git hash-object` / `git write-tree` would, so the provenance test server
 * can present a genuine Git Data API commit-tree listing.
 *
 * Not part of the deployed application; never shipped in release artifacts.
 */

const crypto = require('crypto');

function blobSha(buf) {
  const header = Buffer.from('blob ' + buf.length + '\0', 'utf8');
  return crypto.createHash('sha1').update(Buffer.concat([header, buf])).digest('hex');
}

function treeShaFromEntries(entries) {
  const parts = [];
  for (const e of entries) {
    parts.push(Buffer.from(e.mode + ' ' + e.name + '\0', 'utf8'));
    parts.push(Buffer.from(e.sha, 'hex'));
  }
  const content = Buffer.concat(parts);
  const header = Buffer.from('tree ' + content.length + '\0', 'utf8');
  return crypto.createHash('sha1').update(Buffer.concat([header, content])).digest('hex');
}

/**
 * @param {Array<{path: string, content: Buffer}>} files paths relative to repo root
 * @returns {{rootTreeSha: string, listing: Array<{path: string, mode: string, type: string, sha: string}>}}
 */
function buildCommitTree(files) {
  const root = { dirs: new Map(), files: new Map() };
  for (const f of files) {
    const parts = f.path.split('/');
    let node = root;
    for (let i = 0; i < parts.length - 1; i++) {
      if (!node.dirs.has(parts[i])) node.dirs.set(parts[i], { dirs: new Map(), files: new Map() });
      node = node.dirs.get(parts[i]);
    }
    node.files.set(parts[parts.length - 1], f.content);
  }
  const listing = [];

  function walk(node, prefix) {
    const entries = [];
    for (const [name, buf] of node.files.entries()) {
      const sha = blobSha(buf);
      const rel = prefix ? prefix + '/' + name : name;
      entries.push({ mode: '100644', name, sha, type: 'blob' });
      listing.push({ path: rel, mode: '100644', type: 'blob', sha });
    }
    for (const [name, child] of node.dirs.entries()) {
      const { sha, isEmpty } = walk(child, prefix ? prefix + '/' + name : name);
      if (isEmpty) continue; // git does not store empty directories
      // Git hashes tree entries with mode "40000" (no leading zero) but the
      // Git Data API reports tree modes as "040000".
      entries.push({ mode: '40000', name, sha, type: 'tree' });
      listing.push({ path: prefix ? prefix + '/' + name : name, mode: '040000', type: 'tree', sha });
    }
    if (entries.length === 0 && prefix === '') {
      return { sha: treeShaFromEntries([]), isEmpty: true };
    }
    entries.sort((a, b) => {
      const ka = a.name + (a.type === 'tree' ? '/' : '');
      const kb = b.name + (b.type === 'tree' ? '/' : '');
      return ka < kb ? -1 : ka > kb ? 1 : 0;
    });
    return { sha: treeShaFromEntries(entries), isEmpty: entries.length === 0 };
  }

  const { sha } = walk(root, '');
  return { rootTreeSha: sha, listing };
}

module.exports = { blobSha, treeShaFromEntries, buildCommitTree };
