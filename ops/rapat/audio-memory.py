#!/usr/bin/env python3
"""Install an isolated, one-child PHP-FPM pool for Rapat audio HTTP requests.

No migrations, environment edits, worker changes, or recording reads/writes.
Real PHP-FPM/Nginx probes run on loopback before changing production routing.
"""
try:
    import fcntl
    import grp
except ImportError:  # Pure policy tests also run on Windows; installer is Linux-only.
    fcntl = grp = None
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import signal
import socket
import stat
import subprocess
import sys
import tempfile
import time
import urllib.request

BASE = Path('/var/www/siperp-deploy')
POOL = Path('/etc/php/8.4/fpm/pool.d/zz-siperp-rapat-audio.conf')
MAP = Path('/etc/nginx/conf.d/00-siperp-rapat-audio.conf')
SNIPPET = Path('/etc/nginx/snippets/siperp-rapat-audio.conf')
GENERATOR = Path('/usr/local/lib/siperp-release/routine.cjs')
MAIN_SOCKET = '/run/php/php8.4-fpm.sock'
AUDIO_SOCKET = '/run/php/siperp-rapat-audio.sock'
MARKER = '# SIPERP managed isolated Rapat audio memory v1'
PASS = 'fastcgi_pass unix:/run/php/php8.4-fpm.sock;'
INCLUDE = 'include /etc/nginx/snippets/siperp-rapat-audio.conf;'
EXPRESSION = "${fs.existsSync('/etc/nginx/snippets/siperp-rapat-audio.conf') ? '" + INCLUDE + "' : '" + PASS + "'}"
UUID = '[0-9a-fA-F-]{36}'
UPLOAD = '^POST:/api/v1/rapat/meetings/' + UUID + '/media/?([?].*)?$'
PLAY = '^(GET|HEAD):/api/v1/rapat/media/' + UUID + '/?([?].*)?$'


def pool_config(name, sock, user, group, owner, memory):
    for value in [name, user, group, owner]:
        if not re.fullmatch('[a-z_][a-z0-9_-]*', value):
            raise RuntimeError('Unexpected pool identity')
    return f'''{MARKER}
[{name}]
user = {user}
group = {group}
listen = {sock}
listen.owner = {owner}
listen.group = {group}
listen.mode = 0660
pm = ondemand
pm.max_children = 1
pm.process_idle_timeout = 10s
pm.max_requests = 20
process.priority = 10
request_terminate_timeout = 300s
security.limit_extensions = .php
php_admin_value[memory_limit] = {memory}
'''


def map_config(normal=MAIN_SOCKET, audio=AUDIO_SOCKET):
    return f'''{MARKER}
map "$request_method:$request_uri" $siperp_rapat_audio_socket {{
    default "unix:{normal}";
    "~{UPLOAD}" "unix:{audio}";
    "~{PLAY}" "unix:{audio}";
}}
'''


def patch_generator(source):
    if EXPRESSION in source:
        return source
    if source.count(PASS) != 1 or str(SNIPPET) in source:
        raise RuntimeError('Release generator differs; no blind replacement allowed')
    return source.replace(PASS, EXPRESSION, 1)


def patch_api(source, release):
    if f'root {BASE.as_posix()}/releases/{release}/api/public;' not in source or 'location = /index.php {' not in source:
        raise RuntimeError('API configuration root/location differs')
    if source.count(INCLUDE) == 1 and PASS not in source:
        return source
    if source.count(PASS) != 1 or str(SNIPPET) in source:
        raise RuntimeError('API upstream differs; no blind replacement allowed')
    return source.replace(PASS, INCLUDE, 1)


def atomic(path, data, mode, uid=0, gid=0):
    if path.is_symlink():
        raise RuntimeError('Refusing symlink destination')
    fd, name = tempfile.mkstemp(prefix='.siperp-rapat-', dir=path.parent)
    try:
        with os.fdopen(fd, 'wb') as stream:
            stream.write(data); stream.flush(); os.fsync(stream.fileno())
        os.chmod(name, mode); os.chown(name, uid, gid)
        os.replace(name, path)
    finally:
        if os.path.exists(name): os.unlink(name)


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None


class Operation:
    def __init__(self):
        self.work = Path(tempfile.mkdtemp(prefix='siperp-rapat-memory.', dir='/root'))
        self.probe = None
        self.children = []
        self.backups = []
        self.changed = False
        self.fpm_reloaded = False
        self.nginx_reloaded = False
        self.log = (self.work / 'operation-private.log').open('ab')

    def run(self, args, check=True):
        p = subprocess.run(args, stdout=self.log, stderr=subprocess.STDOUT, timeout=45)
        if check and p.returncode:
            raise RuntimeError('Command failed: ' + args[0])
        return p.returncode

    def health(self):
        raw = subprocess.check_output(['curl', '-fsS', '--max-time', '15', 'https://erp.lazsip.or.id/api/health'], stderr=self.log)
        data = json.loads(raw)['data']
        if data.get('status') != 'ok' or data.get('database', {}).get('status') != 'connected':
            raise RuntimeError('ERP health/database check failed')
        print('ERP_HEALTH_OK: database connected', flush=True)

    def backup(self, path):
        if path.is_symlink(): raise RuntimeError('Refusing managed symlink')
        if path.exists():
            s = path.stat()
            if s.st_uid != 0 or s.st_mode & 0o022:
                raise RuntimeError('Managed file must be root-owned and not group/world writable')
            data = path.read_bytes()
            self.backups.append((path, data, stat.S_IMODE(s.st_mode), s.st_uid, s.st_gid))
            (self.work / ('backup-' + str(len(self.backups)))).write_bytes(data)
        else: self.backups.append((path, None, None, None, None))

    def stop_probes(self):
        for p in reversed(self.children):
            if p.poll() is None:
                p.send_signal(signal.SIGQUIT)
                try: p.wait(timeout=10)
                except subprocess.TimeoutExpired: raise RuntimeError('Private probe process still exiting')
        self.children = []

    def probe_nginx(self, normal, audio, user):
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0)); port = s.getsockname()[1]
        conf = self.probe / 'nginx.conf'
        conf.write_text(f'''user {user};
worker_processes 1;
pid {self.probe}/nginx.pid;
error_log {self.probe}/nginx-error.log;
events {{ worker_connections 32; }}
http {{
access_log off;
{map_config(normal, audio)}
server {{ listen 127.0.0.1:{port};
location / {{
include /etc/nginx/fastcgi_params;
fastcgi_param SCRIPT_FILENAME {self.probe}/probe.php;
fastcgi_pass $siperp_rapat_audio_socket;
}}
}}
}}
''')
        self.run(['nginx', '-t', '-p', str(self.probe)+'/', '-c', str(conf)])
        p = subprocess.Popen(['nginx', '-p', str(self.probe)+'/', '-c', str(conf), '-g', 'daemon off;'], stdout=self.log, stderr=self.log)
        self.children.append(p)
        return port

    def cases(self, port, normal_limit):
        uid = '12345678-1234-1234-1234-123456789abc'
        tests = [('GET', '/api/v1/health', normal_limit),
                 ('POST', f'/api/v1/rapat/meetings/{uid}/media', '256M'),
                 ('GET', '/api/v1/keuangan/overview', normal_limit),
                 ('GET', f'/api/v1/rapat/media/{uid}?play=1', '256M'),
                 ('HEAD', f'/api/v1/rapat/media/{uid}', '256M'),
                 ('GET', '/api/v1/lazsip/campaigns', normal_limit),
                 ('GET', f'/api/v1/rapat/meetings/{uid}', normal_limit),
                 ('DELETE', f'/api/v1/rapat/media/{uid}', normal_limit)]
        opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
        for method, path, wanted in tests:
            for attempt in range(30):
                try:
                    req = urllib.request.Request(f'http://127.0.0.1:{port}{path}', method=method, data=b'' if method=='POST' else None)
                    with opener.open(req, timeout=5) as response:
                        actual = response.headers.get('X-Siperp-Probe-Memory')
                    break
                except OSError:
                    if attempt == 29: raise
                    time.sleep(.2)
            if actual != wanted:
                raise RuntimeError('FPM isolation probe failed: ' + method + ' ' + path)
        print('FPM_ISOLATION_PROBE_OK: audio 256M; other routes '+normal_limit, flush=True)

    def apply(self):
        if os.geteuid() != 0: raise RuntimeError('Run as root')
        if (BASE/'attention-required').exists(): raise RuntimeError('Release manager requires attention first')
        reg = json.loads((BASE/'registry.json').read_text())
        active = reg['active']
        if not re.fullmatch(r'[0-9]{14}-[a-f0-9]{12}', active) or (BASE/'current').resolve() != BASE/'releases'/active:
            raise RuntimeError('Active release pointer differs')
        self.run(['nginx', '-t']); self.run(['/usr/sbin/php-fpm8.4', '-t']); self.health()
        config = Path('/etc/php/8.4/fpm/pool.d/www.conf').read_text()
        def pool_value(key):
            matches = re.findall(r'^\s*'+re.escape(key)+r'\s*=\s*([^;\n]+)', config, re.M)
            if len(matches) != 1: raise RuntimeError('Unknown baseline pool '+key)
            return matches[0].strip()
        user, group = pool_value('user'), pool_value('group')
        if user != 'www-data' or group != 'www-data' or pool_value('listen') != MAIN_SOCKET:
            raise RuntimeError('Unexpected baseline FPM user/group/socket')
        if re.search(r'^\s*php_(admin_)?value\[memory_limit\]', config, re.M):
            raise RuntimeError('Baseline pool has a memory override; inspect before applying')
        info = subprocess.check_output(['/usr/sbin/php-fpm8.4', '-i'], stderr=self.log, text=True)
        normal = re.search(r'^memory_limit\s*=>\s*(\S+)', info, re.M)
        if not normal or normal.group(1) != '128M': raise RuntimeError('Baseline memory changed since review')
        limits = subprocess.check_output(['systemctl','show','siperp-rapat-worker.service','-p','ActiveState','-p','MemoryMax','-p','CPUQuotaPerSecUSec'], text=True)
        if 'ActiveState=active' not in limits or 'MemoryMax=2147483648' not in limits or 'CPUQuotaPerSecUSec=1s' not in limits:
            raise RuntimeError('Worker resource settings differ from reviewed values')
        if 'memory_limit=256M' not in Path('/usr/local/lib/siperp-rapat/run-worker.sh').read_text():
            raise RuntimeError('Worker PHP memory differs from review')
        available = int(re.search(r'^MemAvailable:\s+(\d+)', Path('/proc/meminfo').read_text(), re.M).group(1))*1024
        if available < 1024**3: raise RuntimeError('Insufficient memory headroom for isolated configuration probes')
        protected = [BASE/'registry.json', Path('/var/www/siperp/api/.env'), Path('/etc/nginx/conf.d/siperp-release-routing.conf'),
                     Path('/etc/nginx/sites-available/siperp-web'), Path('/etc/cron.d/siperp-scheduler'),
                     Path('/etc/systemd/system/siperp-rapat-worker.service'), Path('/usr/local/lib/siperp-rapat/worker.php'),
                     Path('/usr/local/lib/siperp-rapat/run-worker.sh')]
        protected += list(Path('/etc/systemd/system/siperp-rapat-worker.service.d').glob('*.conf'))
        before = {str(p):digest(p) for p in protected}
        plans = {POOL:pool_config('siperp_rapat_audio', AUDIO_SOCKET, user, group, user, '256M'),
                 MAP:map_config(), SNIPPET:MARKER+'\nfastcgi_pass $siperp_rapat_audio_socket;\n',
                 GENERATOR:patch_generator(GENERATOR.read_text())}
        for p in [POOL, MAP, SNIPPET]:
            if p.exists() and p.read_text() != plans[p]: raise RuntimeError('Managed destination already has different content')
        if Path(AUDIO_SOCKET).exists() and not POOL.exists(): raise RuntimeError('Audio socket collision')
        for p in POOL.parent.glob('*.conf'):
            if p != POOL and re.search(r'^\s*\[siperp_rapat_audio\]', p.read_text(), re.M):
                raise RuntimeError('Audio pool name collision')
        selected = []
        for record in reg['releases']:
            if record['phase'] not in ['active', 'retained', 'ready']: continue
            rid = record['id']
            if not re.fullmatch(r'[0-9]{14}-[a-f0-9]{12}', rid): raise RuntimeError('Invalid release ID')
            file = Path('/etc/nginx/conf.d')/('siperp-candidate-api.conf' if record['webPort']==3101 else f'siperp-api-{rid}.conf')
            if file.exists():
                plans[file] = patch_api(file.read_text(), rid); selected.append(rid)
        if not all(r in selected for r in [active, reg.get('previous')] if r): raise RuntimeError('Active/rollback API configuration missing')
        for p in plans:
            if not p.parent.is_dir(): raise RuntimeError('Configuration parent directory missing')
            self.backup(p)
        (self.work/'backups.json').write_text(json.dumps([
            {'path':str(p),'backup_file':('backup-'+str(i)) if data is not None else None,
             'mode':mode,'uid':uid,'gid':gid,'sha256':hashlib.sha256(data).hexdigest() if data is not None else None}
            for i,(p,data,mode,uid,gid) in enumerate(self.backups,1)],indent=2))
        (self.work/'plan.json').write_text(json.dumps({'active':active,'rollback':reg.get('previous'),'api_configs':selected,'worker':'unchanged','main_php':'128M','audio_php':'256M','max_audio_children':1},indent=2))
        self.probe = Path(tempfile.mkdtemp(prefix='siperp-rapat-memory-', dir='/run'))
        os.chmod(self.probe, 0o750); os.chown(self.probe, 0, grp.getgrnam(group).gr_gid)
        script = self.probe/'probe.php'
        script.write_text("<?php header('X-Siperp-Probe-Memory: '.ini_get('memory_limit')); header('Content-Type: application/json'); echo json_encode(['memory_limit'=>ini_get('memory_limit')]);")
        os.chmod(script, 0o640); os.chown(script, 0, grp.getgrnam(group).gr_gid)
        normal_sock, audio_sock = str(self.probe/'normal.sock'), str(self.probe/'audio.sock')
        stage = self.probe/'fpm.conf'
        stage.write_text(f'[global]\npid={self.probe}/fpm.pid\nerror_log={self.probe}/fpm-error.log\ndaemonize=no\n'+
                         pool_config('probe_normal', normal_sock, user, group, user, '128M')+
                         pool_config('probe_audio', audio_sock, user, group, user, '256M'))
        self.run(['/usr/sbin/php-fpm8.4', '-t', '-y', str(stage)])
        fpm = subprocess.Popen(['/usr/sbin/php-fpm8.4', '-F', '-y', str(stage)], stdout=self.log, stderr=self.log)
        self.children.append(fpm)
        port = self.probe_nginx(normal_sock, audio_sock, user)
        self.cases(port, '128M'); self.stop_probes()
        for p, content in plans.items():
            old = next(x for x in self.backups if x[0] == p)
            self.changed = True
            atomic(p, content.encode(), old[2] or 0o644, old[3] or 0, old[4] or 0)
        self.run(['node', '--check', str(GENERATOR)])
        self.run(['/usr/sbin/php-fpm8.4', '-t']); self.run(['nginx', '-t'])
        self.fpm_reloaded = True
        self.run(['systemctl', 'reload', 'php8.4-fpm'])
        for _ in range(60):
            if Path(AUDIO_SOCKET).exists(): break
            time.sleep(.25)
        else: raise RuntimeError('Audio FPM socket did not become ready')
        port = self.probe_nginx(MAIN_SOCKET, AUDIO_SOCKET, user)
        self.cases(port, '128M'); self.stop_probes()
        self.nginx_reloaded = True
        self.run(['systemctl', 'reload', 'nginx'])
        self.health(); self.run(['systemctl','is-active','--quiet','siperp-rapat-worker.service'])
        if {str(p):digest(p) for p in protected} != before: raise RuntimeError('Protected configuration changed')
        if (BASE/'current').resolve() != BASE/'releases'/active: raise RuntimeError('Release pointer changed')
        (self.work/'result.json').write_text(json.dumps({'status':'RAPAT_AUDIO_MEMORY_READY','audio_php':'256M','main_php':'128M','audio_concurrency':1,'worker_unchanged':True,'data_operations':'none','config_files':[str(p) for p in plans]},indent=2))
        print('RAPAT_AUDIO_MEMORY_READY: audio PHP 256M / one child; other modules 128M; worker unchanged.',flush=True)
        print('PRIVATE_BACKUP: '+str(self.work),flush=True)

    def rollback(self):
        if not self.changed: return
        ok = True
        for path, data, mode, uid, gid in reversed(self.backups):
            try:
                if data is None:
                    if path.exists(): path.unlink()
                else: atomic(path, data, mode, uid, gid)
            except Exception: ok = False
        if self.nginx_reloaded:
            ok = self.run(['nginx','-t'],False)==0 and ok
            if ok: ok = self.run(['systemctl','reload','nginx'],False)==0 and ok
        if self.fpm_reloaded:
            ok = self.run(['/usr/sbin/php-fpm8.4','-t'],False)==0 and ok
            if ok: ok = self.run(['systemctl','reload','php8.4-fpm'],False)==0 and ok
        print('RAPAT_MEMORY_CONFIG_RESTORED' if ok else 'RAPAT_MEMORY_RESTORE_NEEDS_ATTENTION',flush=True)

    def close(self):
        stopped = False
        try:
            self.stop_probes()
            stopped = True
        finally:
            if stopped and self.probe and self.probe.parent == Path('/run') and self.probe.name.startswith('siperp-rapat-memory-') and not self.probe.is_symlink():
                shutil.rmtree(self.probe)
            self.log.close()


def main():
    if fcntl is None: raise SystemExit('Installer requires Linux')
    if os.geteuid()!=0: raise SystemExit('Run as root')
    with open('/run/lock/siperp-release.lock','a') as lock:
        try: fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError: raise SystemExit('Deployment operation in progress; retry later')
        op=Operation()
        print('PRIVATE_MEMORY_OPERATION: '+str(op.work),flush=True)
        try: op.apply()
        except Exception as error:
            print('RAPAT_MEMORY_STOPPED: '+str(error),flush=True)
            try: op.rollback()
            except Exception: print('RAPAT_MEMORY_RESTORE_NEEDS_ATTENTION',flush=True)
            print('Inspect private logs: '+str(op.work),flush=True)
            raise SystemExit(1)
        finally: op.close()


if __name__=='__main__': main()
