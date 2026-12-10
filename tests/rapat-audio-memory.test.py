"""Pure policy/rollback tests: no live FPM, Nginx, services, or database."""
import importlib.util
from pathlib import Path
import re
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('audio_memory', ROOT/'ops/rapat/audio-memory.py')
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)


class AudioMemoryPolicyTest(unittest.TestCase):
    def target(self, method, uri):
        key = method+':'+uri
        return 'audio' if any(re.search(p, key) for p in [m.UPLOAD, m.PLAY]) else 'normal'

    def test_only_audio_upload_and_playback_select_isolated_pool(self):
        uid = '12345678-1234-1234-1234-123456789abc'
        for method, uri in [('POST',f'/api/v1/rapat/meetings/{uid}/media'),
                            ('POST',f'/api/v1/rapat/meetings/{uid}/media/?x=1'),
                            ('GET',f'/api/v1/rapat/media/{uid}'),
                            ('HEAD',f'/api/v1/rapat/media/{uid}?download=1')]:
            self.assertEqual(self.target(method, uri), 'audio')
        for method, uri in [('GET','/api/v1/keuangan/overview'),('GET','/api/v1/health'),
                            ('GET','/api/v1/lazsip/campaigns'),('GET','/api/v1/academy/participants'),
                            ('GET',f'/api/v1/rapat/meetings/{uid}'),('POST',f'/api/v1/rapat/meetings/{uid}/transcribe'),
                            ('DELETE',f'/api/v1/rapat/media/{uid}'),('POST',f'/api/v1/rapat/media/{uid}'),
                            ('GET',f'/api/v1/rapat/media/{uid}/anything'),
                            ('GET',f'/api/v1/keuangan?next=/api/v1/rapat/media/{uid}')]:
            self.assertEqual(self.target(method, uri), 'normal')

    def test_pool_is_private_on_demand_and_single_child_with_fixed_memory(self):
        c = m.pool_config('siperp_rapat_audio', m.AUDIO_SOCKET, 'www-data', 'www-data', 'www-data', '256M')
        for line in ['pm = ondemand','pm.max_children = 1','php_admin_value[memory_limit] = 256M',
                     'listen.mode = 0660','process.priority = 10','request_terminate_timeout = 300s']:
            self.assertIn(line, c)
        self.assertNotIn('127.0.0.1:', c)
        with self.assertRaises(RuntimeError):m.pool_config('unsafe\n[www]', '/tmp/sock', 'www-data', 'www-data', 'www-data', '256M')

    def test_generator_update_is_minimal_optional_and_idempotent(self):
        source='before\n        '+m.PASS+'\nafter'
        result=m.patch_generator(source)
        self.assertEqual(result,'before\n        '+m.EXPRESSION+'\nafter')
        self.assertEqual(m.patch_generator(result), result)
        self.assertIn("fs.existsSync('/etc/nginx/snippets/siperp-rapat-audio.conf')", result)
        with self.assertRaises(RuntimeError):m.patch_generator('different upstream')
        with self.assertRaises(RuntimeError):m.patch_generator(source+'\n'+m.PASS)

    def test_api_patch_preserves_all_other_configuration_and_rejects_wrong_root(self):
        rid='20261209041019-f4360ac78873'
        text=f'root /var/www/siperp-deploy/releases/{rid}/api/public;\nlocation = /index.php {{\n {m.PASS}\n}}\n'
        result=m.patch_api(text,rid)
        self.assertEqual(result,text.replace(m.PASS,m.INCLUDE))
        self.assertEqual(m.patch_api(result,rid),result)
        with self.assertRaises(RuntimeError):m.patch_api(text,'20261209041019-000000000000')
        with self.assertRaises(RuntimeError):m.patch_api(text.replace(m.PASS,'fastcgi_pass unix:/custom.sock;'),rid)

    def test_rollback_restores_exact_bytes_and_removes_only_new_managed_file(self):
        base=ROOT/'.tmp-uat';base.mkdir(exist_ok=True)
        with tempfile.TemporaryDirectory(prefix='rapat-memory-test-',dir=base) as d:
            directory=Path(d)
            self.assertTrue(directory.resolve().is_relative_to(base.resolve()))
            old,new=directory/'old.conf',directory/'new.conf'
            old.write_bytes(b'changed');new.write_bytes(b'new')
            op=m.Operation.__new__(m.Operation)
            op.changed=True;op.nginx_reloaded=False;op.fpm_reloaded=False
            op.backups=[(old,b'original\n',0o644,0,0),(new,None,None,None,None)]
            with patch.object(m,'atomic',side_effect=lambda p,data,*args:p.write_bytes(data)):
                op.rollback()
            self.assertEqual(old.read_bytes(),b'original\n');self.assertFalse(new.exists())


if __name__=='__main__':unittest.main()
