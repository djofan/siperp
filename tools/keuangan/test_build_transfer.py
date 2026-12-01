import hashlib
import unittest
import tempfile
from pathlib import Path
from build_transfer import columns, legacy_fingerprint, write_checksums


class TransferExportTests(unittest.TestCase):
    def test_checksum_list_uses_unix_newlines_even_when_built_on_windows(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            payload = root / 'payload.jsonl'
            payload.write_bytes(b'{"id":"qa"}\n')
            write_checksums(root, [payload])
            content = (root / 'SHA256SUMS').read_bytes()
            self.assertNotIn(b'\r', content)
            self.assertEqual(content, (hashlib.sha256(payload.read_bytes()).hexdigest() + '  payload.jsonl\n').encode('ascii'))

    def test_allowlist_only_includes_finance_and_selected_core_accounts(self):
        spec = columns()
        self.assertEqual(len(spec), 10)
        self.assertTrue(all(table == 'users' or table.startswith('keuangan_') for table in spec))
        self.assertIn('password_hash', spec['users'])
        self.assertNotIn('password', spec['users'])
        self.assertNotIn('initialPassword', spec['users'])
        self.assertNotIn('remember_token', spec['users'])
        self.assertNotIn('module_access', spec)

    def test_fingerprint_matches_php_scalar_normalization_and_escaped_slashes(self):
        expected = b'{"id":"qa","name":"a\\/b","nil":null,"version":"1"}'
        self.assertEqual(legacy_fingerprint({'version': 1, 'name': 'a/b', 'nil': None, 'id': 'qa'}), hashlib.sha256(expected).hexdigest())

    def test_rule_fingerprint_binds_each_approver_without_changing_list_order(self):
        a = legacy_fingerprint({'id': 'qa'}, ['user-a', 'user-b'])
        self.assertNotEqual(a, legacy_fingerprint({'id': 'qa'}, ['user-a']))
        self.assertNotEqual(a, legacy_fingerprint({'id': 'qa'}, ['user-b', 'user-a']))


if __name__ == '__main__':
    unittest.main()
