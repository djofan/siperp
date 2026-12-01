"""Build a private SFTP bundle from the audited local SQLite copy, read-only."""
import argparse
import hashlib
import json
import re
import sqlite3
import tarfile
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]


def checksum(path):
    with path.open('rb') as handle:
        return hashlib.file_digest(handle, 'sha256').hexdigest()


def write_checksums(output, files):
    # write_text translates LF to CRLF on Windows unless newline is explicit.
    # GNU sha256sum treats a trailing CR as part of the filename.
    body = ''.join(checksum(path) + '  ' + path.name + '\n' for path in files)
    (output / 'SHA256SUMS').write_bytes(body.encode('ascii'))


def columns():
    source = (REPO / 'api/app/Modules/Keuangan/Services/FinanceTransfer.php').read_text(encoding='utf-8')
    block = source.split('public const COLUMNS = [', 1)[1].split('];', 1)[0]
    result = dict(re.findall(r"'([a-z_]+)'\s*=>\s*'([a-z_,]+)'", block))
    if len(result) != 10 or next(iter(result)) != 'users':
        raise ValueError('Unexpected transfer allowlist')
    return {table: fields.split(',') for table, fields in result.items()}


def legacy_fingerprint(row, approvers=None):
    values = {key: None if value is None else str(value) for key, value in row.items()}
    if approvers is not None:
        values['approvers'] = approvers
    payload = json.dumps(values, sort_keys=True, ensure_ascii=False, separators=(',', ':'))
    # Match PHP JSON_UNESCAPED_UNICODE, which still escapes slashes and line separators.
    payload = payload.replace('/', '\\/').replace('\u2028', '\\u2028').replace('\u2029', '\\u2029')
    return hashlib.sha256(payload.encode()).hexdigest()


def build(database, output):
    specs = columns()
    if output.exists():
        raise ValueError('Output exists; use a fresh private directory')
    db = sqlite3.connect(database.resolve().as_uri() + '?mode=ro', uri=True)
    db.row_factory = sqlite3.Row
    db.execute('PRAGMA query_only=ON')
    if db.execute('PRAGMA quick_check').fetchone()[0] != 'ok' or db.execute('PRAGMA foreign_key_check').fetchall():
        raise ValueError('Source integrity failed')
    audit = json.loads((database.parent / 'import-verification.final.json').read_text(encoding='utf-8'))
    smoke = json.loads((database.parent / 'import-smoke-and-idempotency.final.json').read_text(encoding='utf-8'))
    if not audit.get('passed') or not smoke.get('passed'):
        raise ValueError('Audited local source required')
    users = db.execute('SELECT id,code,is_active,is_superadmin FROM users ORDER BY code').fetchall()
    if len(users) != 3 or [row['code'] for row in users] != ['SIP-1', 'SIP-2', 'SIP-3']:
        raise ValueError('Expected exactly three dedicated accounts')
    expected_roles = {'SIP-1': 'finance_admin', 'SIP-2': 'treasurer', 'SIP-3': 'approver'}
    for user in users:
        grants = db.execute('SELECT a.role,m.slug FROM module_access a JOIN modules m ON m.id=a.module_id WHERE a.user_id=?', (user['id'],)).fetchall()
        if not user['is_active'] or user['is_superadmin'] or len(grants) != 1 or grants[0]['slug'] != 'keuangan' or grants[0]['role'] != expected_roles[user['code']]:
            raise ValueError('Account scope mismatch')
    targets = {'sources': 'keuangan_sources', 'categories': 'keuangan_categories', 'approval_settings': 'keuangan_approval_rules', 'expenses': 'keuangan_expenses', 'approval': 'keuangan_approvals'}
    checked = 0
    for link in db.execute('SELECT legacy_table,target_id,target_hash FROM keuangan_legacy_links'):
        table = targets[link['legacy_table']]
        row = db.execute('SELECT * FROM ' + table + ' WHERE id=?', (link['target_id'],)).fetchone()
        if row is None:
            raise ValueError('Missing source row')
        approvers = None
        if link['legacy_table'] == 'approval_settings':
            approvers = [r[0] for r in db.execute('SELECT user_id FROM keuangan_rule_approvers WHERE rule_id=? ORDER BY user_id', (link['target_id'],))]
        if legacy_fingerprint(dict(row), approvers) != link['target_hash']:
            raise ValueError('Source changed since audited import')
        checked += 1
    if checked != audit['legacyLinks']:
        raise ValueError('Source provenance count changed')
    output.mkdir(parents=True, mode=0o700)
    manifest = {'format': 'keuangan-transfer-v1', 'sourceVerificationSha256': checksum(database.parent / 'import-verification.final.json'), 'tables': {}}
    for table, fields in specs.items():
        order = 'rule_id,user_id' if table == 'keuangan_rule_approvers' else 'id'
        file = output / (table + '.jsonl')
        count = 0
        with file.open('x', encoding='utf-8', newline='\n') as handle:
            for row in db.execute('SELECT ' + ','.join(fields) + ' FROM ' + table + ' ORDER BY ' + order):
                record = dict(row)
                if table == 'users' and not re.fullmatch(r'\$2[aby]\$\d{2}\$[./A-Za-z0-9]{53}', record['password_hash']):
                    raise ValueError('Source credential hash format not supported')
                handle.write(json.dumps(record, ensure_ascii=False, separators=(',', ':')) + '\n')
                count += 1
        manifest['tables'][table] = {'count': count, 'sha256': checksum(file)}
    db.close()
    (output / 'manifest.json').write_bytes(json.dumps(manifest, indent=2).encode('utf-8'))
    for source, name in [
        ('api/app/Modules/Keuangan/Services/FinanceTransfer.php', 'FinanceTransfer.php'),
        ('api/tools/transfer-keuangan.php', 'transfer-keuangan.php'),
        ('ops/keuangan-transfer/run.sh', 'run.sh'),
    ]:
        # Normalize tool line endings for Ubuntu; payload JSONL already uses LF.
        (output / name).write_bytes((REPO / source).read_bytes().replace(b'\r\n', b'\n'))
    files = sorted(path for path in output.iterdir() if path.is_file())
    write_checksums(output, files)
    archive = output.with_suffix('.tar.gz')
    if archive.exists():
        raise ValueError('Archive exists; refusing overwrite')
    with tarfile.open(archive, 'w:gz') as tar:
        for path in sorted(output.iterdir()):
            info = tar.gettarinfo(str(path), arcname=output.name + '/' + path.name)
            info.uid = info.gid = 0
            info.uname = info.gname = 'root'
            info.mode = 0o700 if path.name == 'run.sh' else 0o600
            with path.open('rb') as handle:
                tar.addfile(info, handle)
    return {'archive': str(archive), 'archiveSha256': checksum(archive), 'private': True,
            'plaintextPasswordsIncluded': False, 'checkedSourceRows': checked,
            'counts': {table: metadata['count'] for table, metadata in manifest['tables'].items()}}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('database', type=Path)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    try:
        print(json.dumps(build(args.database, args.output)))
    except (ValueError, OSError, sqlite3.Error):
        raise SystemExit('Transfer package preparation failed; no source data changed. Use a fresh private output directory.')
