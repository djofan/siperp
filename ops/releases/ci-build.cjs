const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

function run(command, args, options = {}) {
  const result = spawnSync(command, args, { stdio: 'inherit', ...options });
  if (result.status !== 0) throw new Error('CI release command failed.');
  return result.stdout;
}

function publicEnv(values) {
  return Object.fromEntries(Object.entries(values).filter(([key]) =>
    /^NEXT_PUBLIC_[A-Z0-9_]+$/.test(key) ||
    ['SITE_URL', 'SEO_INDEXING_ENABLED', 'GOOGLE_SITE_VERIFICATION', 'BING_SITE_VERIFICATION'].includes(key)
  ).sort(([a], [b]) => a.localeCompare(b)));
}

function manifest(bundle, commit) {
  const data = JSON.parse(run('tar', ['-xOzf', bundle, 'ci-release.json'], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] }));
  if (!/^[a-f0-9]{40}$/.test(commit) || data.commit !== commit ||
      !/^\d{14}-[a-f0-9]{12}$/.test(data.id) || !data.id.endsWith(commit.slice(0, 12)) ||
      !Number.isInteger(data.port) || data.port < 8101 || data.port > 8999) {
    throw new Error('Unexpected CI release metadata.');
  }
  return data;
}

const [action, ...args] = process.argv.slice(2);
try {
  if (action === 'build') {
    const commit = process.env.GITHUB_SHA;
    const port = Number(process.env.CI_API_PORT);
    const supplied = JSON.parse(process.env.CI_PUBLIC_ENV || '{}');
    const env = publicEnv(supplied);
    if (!/^[a-f0-9]{40}$/.test(commit) || !Number.isInteger(port) || port < 8101 || port > 8999 ||
        Object.keys(supplied).length !== Object.keys(env).length ||
        Object.values(env).some(value => typeof value !== 'string')) throw new Error('Invalid build inputs.');
    const id = new Date().toISOString().slice(0, 19).replace(/\D/g, '') + '-' + commit.slice(0, 12);
    run('npm', ['run', 'build'], {
      env: { PATH: process.env.PATH, HOME: process.env.HOME, CI: 'true', NEXT_TELEMETRY_DISABLED: '1',
        ...env, NEXT_DEPLOYMENT_ID: id, LARAVEL_API_URL: `http://127.0.0.1:${port}/api/v1` },
    });
    fs.writeFileSync('ci-release.json', JSON.stringify({ id, commit, port, env, node: process.versions.node.split('.')[0] }));
    run('tar', ['--exclude=.next/cache', '--exclude=.next/diagnostics', '-czf', 'bundle.tar.gz', 'ci-release.json', '.next']);
  } else if (action === 'inspect') {
    const data = manifest(...args);
    console.log(`${data.id}\t${data.port}`);
  } else if (action === 'install') {
    const [bundle, dir, commit, id, port] = args;
    const data = manifest(bundle, commit);
    const configPath = path.join(dir, 'ecosystem.release.json');
    const config = JSON.parse(fs.readFileSync(configPath, 'utf8'));
    const env = config.apps[0].env;
    const effective = JSON.parse(run('sudo', ['-H', '-u', 'siperp', '--', '/usr/bin/node', '-e',
      `const publicEnv = ${publicEnv.toString()};
       Object.assign(process.env, JSON.parse(require('node:fs').readFileSync(0, 'utf8')));
       require('@next/env').loadEnvConfig(process.cwd(), false, {info(){},error(){}});
       console.log(JSON.stringify(publicEnv(process.env)));`],
    { cwd: dir, input: JSON.stringify(publicEnv(env)), encoding: 'utf8', stdio: ['pipe', 'pipe', 'inherit'] }));
    if (data.id !== id || String(data.port) !== port || data.node !== process.versions.node.split('.')[0] ||
        JSON.stringify(publicEnv(data.env)) !== JSON.stringify(publicEnv(effective))) {
      throw new Error('CI build settings differ from VPS candidate.');
    }
    const fd = fs.openSync(bundle, 'r');
    try {
      run('sudo', ['-H', '-u', 'siperp', '--', 'tar', '--no-same-owner', '--no-same-permissions', '-xz', '-C', dir, '.next'],
        { stdio: [fd, 'inherit', 'inherit'] });
    } finally { fs.closeSync(fd); }
    // Use the key embedded by CI, even if Next loads a different key from dotenv.
    const actions = JSON.parse(fs.readFileSync(path.join(dir, '.next/server/server-reference-manifest.json'), 'utf8'));
    if (typeof actions.encryptionKey !== 'string' ||
        ![16, 24, 32].includes(Buffer.from(actions.encryptionKey, 'base64').length)) {
      throw new Error('CI build is missing its Server Actions key.');
    }
    env.NEXT_SERVER_ACTIONS_ENCRYPTION_KEY = actions.encryptionKey;
    fs.writeFileSync(configPath, JSON.stringify(config, null, 2) + '\n');
  } else {
    throw new Error('Unknown CI release operation.');
  }
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
}
