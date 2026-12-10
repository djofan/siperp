const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function apiConfiguration(installed) {
  const commit = 'f4360ac78873' + '0'.repeat(28);
  const id = '20261209041019-' + commit.slice(0, 12);
  const record = {id, commit, phase:'active', path:'/var/www/siperp-deploy/releases/'+id,
    webPort:3169,apiPort:8169,name:'siperp-release-'+id,createdAt:'2026-12-09T00:00:00Z'};
  const mod = {exports:{}};
  const output = [];
  const shim = name => name === 'node:fs' ? {
    existsSync: p => installed && p === '/etc/nginx/snippets/siperp-rapat-audio.conf',
    readFileSync: p => {assert.equal(p, '/var/www/siperp-deploy/registry.json');return JSON.stringify({version:1,active:id,previous:null,releases:[record]});},
  } : require(name);
  shim.main = mod;
  vm.runInNewContext(fs.readFileSync('ops/releases/routine.cjs','utf8'), {
    module:mod,require:shim,process:{argv:['node','routine.cjs','api-config',id]},
    console:{log:text=>output.push(text),error:text=>{throw Error(text);}},Buffer,
  });
  assert.equal(output.length,1);
  return output[0];
}

test('unconfigured servers keep their existing main FPM socket', () => {
  const config = apiConfiguration(false);
  assert.match(config,/fastcgi_pass unix:\/run\/php\/php8\.4-fpm\.sock;/);
  assert.doesNotMatch(config,/siperp-rapat-audio\.conf/);
  assert.match(config,/include fastcgi_params;/);
});

test('new releases inherit installed audio routing without changing other FastCGI settings', () => {
  const config = apiConfiguration(true);
  assert.match(config,/include \/etc\/nginx\/snippets\/siperp-rapat-audio\.conf;/);
  assert.doesNotMatch(config,/fastcgi_pass unix:/);
  assert.match(config,/fastcgi_param SCRIPT_FILENAME \$document_root\/index\.php;/);
  assert.match(config,/fastcgi_read_timeout 300s;/);
  assert.match(config,/client_max_body_size 60m;/);
});
