const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');

const root = path.resolve(__dirname, '..');
const base = path.join(root, '.tmp-uat');
const bash = process.platform === 'win32' ? 'C:/Program Files/Git/bin/bash.exe' : 'bash';
const gate = fs.readFileSync(path.join(root, 'ops/rapat/install-audio-memory.sh'), 'utf8')
  .split(/\r?\n/).find(line => line.includes('sha256sum -c'));
assert.ok(gate, 'Use the actual installer checksum gate.');

for (const ending of ['\n', '\r\n']) {
  for (const tampered of [false, true]) {
    test(`checksum gate handles ${JSON.stringify(ending)} and ${tampered ? 'rejects changed bytes' : 'preserves payload bytes'}`, () => {
      fs.mkdirSync(base, {recursive:true});
      const dir = fs.mkdtempSync(path.join(base, 'rapat-checksum-test-'));
      try {
        const bytes = Buffer.from([0, 255, 13, 10, 127, 13, 42]);
        const sum = crypto.createHash('sha256').update(bytes).digest('hex');
        fs.writeFileSync(path.join(dir, 'payload.bin'), tampered ? Buffer.concat([bytes, Buffer.from([1])]) : bytes);
        fs.writeFileSync(path.join(dir, 'SHA256SUMS'), `${sum}  payload.bin${ending}`);
        const result = spawnSync(bash, ['-c', `set -Eeuo pipefail\n${gate}`], {cwd:dir,encoding:'utf8',timeout:10000});
        assert.ifError(result.error);
        if (tampered) assert.notEqual(result.status, 0);
        else {
          assert.equal(result.status, 0, result.stderr);
          assert.deepEqual(fs.readFileSync(path.join(dir, 'payload.bin')), bytes);
        }
      } finally {
        const resolved = path.resolve(dir);
        assert.ok(resolved.startsWith(path.resolve(base) + path.sep));
        fs.rmSync(resolved, {recursive:true,force:true});
      }
    });
  }
}
