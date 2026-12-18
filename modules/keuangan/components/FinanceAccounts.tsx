'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { describeApiProblem } from '@/lib/api-problem';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Eye, EyeOff, KeyRound, Search, ShieldCheck, UsersRound, X } from 'lucide-react';
import type { FinanceAccount, FinanceAccountPage } from '@/contracts/modules/keuangan';
import s from '../styles/accounts.module.css';

export function FinanceAccounts({ data, search }: { data: FinanceAccountPage; search: string }) {
  const router = useRouter();
  const dialog = useRef<HTMLDialogElement>(null);
  const [updated, setUpdated] = useState<{ source: FinanceAccountPage; account: FinanceAccount } | null>(null);
  const rows = updated?.source === data ? data.items.map(row => row.id === updated.account.id ? updated.account : row) : data.items;
  const [selected, setSelected] = useState<FinanceAccount | null>(null);
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [visible, setVisible] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  useEffect(() => {
    if (selected && !dialog.current?.open) dialog.current?.showModal();
    else if (!selected && dialog.current?.open) dialog.current.close();
  }, [selected]);

  function closeEditor() {
    if (busy) return;
    setSelected(null); setCode(''); setPassword(''); setConfirmation(''); setVisible(false); setError('');
  }
  function openEditor(account: FinanceAccount) {
    setCode(account.code); setPassword(''); setConfirmation(''); setVisible(false);
    setError(''); setSuccess(''); setSelected(account);
  }
  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selected?.canEdit || !selected.version || data.readOnly || busy) return;
    const normalized = code.trim().toUpperCase();
    if (!/^[A-Z0-9][A-Z0-9_-]{2,31}$/.test(normalized)) {
      setError('Gunakan kode akun 3–32 huruf, angka, tanda hubung atau garis bawah.'); return;
    }
    if (password && (password.length < 12 || new TextEncoder().encode(password).length > 72)) {
      setError('Password baru minimal 12 karakter dan maksimal 72 byte.'); return;
    }
    if (password !== confirmation) { setError('Konfirmasi password belum cocok.'); return; }
    setBusy(true); setError(''); setSuccess('');
    try {
      const response = await fetch('/api/keuangan/accounts/' + encodeURIComponent(selected.id), {
        method: 'PATCH', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          version: selected.version, code: normalized,
          ...(password ? { password, password_confirmation: confirmation } : {}),
        }),
      });
      const body = await response.json().catch(() => null);
      if (!response.ok) throw new Error(describeApiProblem(body, response.status, 'Akun belum berhasil diperbarui.'));
      const account = body?.data?.account as FinanceAccount | undefined;
      if (account?.id !== selected.id || typeof account.code !== 'string' || typeof account.version !== 'string') {
        throw new Error('Hasil penyimpanan belum dapat dipastikan. Muat ulang daftar sebelum mencoba lagi.');
      }
      setUpdated({ source: data, account });
      setSelected(null); setCode(''); setPassword(''); setConfirmation(''); setVisible(false);
      setSuccess('Akun ' + account.name + ' berhasil diperbarui. Pengguna perlu masuk kembali.');
      router.refresh();
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'Akun belum berhasil diperbarui.');
    } finally { setBusy(false); }
  }
  const pageUrl = (page: number) => '/admin/keuangan/akun?' + new URLSearchParams({ search, page: String(page) });
  const unchanged = !!selected && code.trim().toUpperCase() === selected.code && !password;

  return <div className={s.page}>
    <header className={s.heading}>
      <div><p className="finance-kicker">PENGELOLAAN AKSES</p><h1>Daftar akun Keuangan</h1><p>Kelola ID login dan password akun khusus Keuangan.</p></div>
      <span className={s.superadmin}><ShieldCheck size={16}/> Khusus Superadmin</span>
    </header>
    <section className={s.summary}><span className={s.icon}><UsersRound size={23}/></span>
      <div><strong>{data.total.toLocaleString('id-ID')} akun</strong><p>Password lama tetap dirahasiakan. Perubahan hanya diterapkan pada akun yang Anda pilih.</p></div>
    </section>
    <form action="/admin/keuangan/akun" method="get" className={s.search}>
      <label htmlFor="finance-account-search">Cari akun</label>
      <div><Search size={18}/><input id="finance-account-search" name="search" maxLength={100} defaultValue={search} placeholder="Nama atau ID login…"/><button type="submit" className="finance-button">Cari</button>{search && <Link href="/admin/keuangan/akun">Reset</Link>}</div>
    </form>
    {success && <p className={s.success} role="status">{success}</p>}
    {data.readOnly && <p className="finance-warning">Daftar hanya dapat dilihat karena modul Keuangan belum aktif.</p>}
    <div className={s.tableWrap}><table>
      <caption className={s.srOnly}>Akun yang memiliki akses modul Keuangan</caption>
      <thead><tr><th scope="col">Nama akun</th><th scope="col">ID login</th><th scope="col">Peran</th><th scope="col">Status</th><th scope="col">Pengaturan akun</th></tr></thead>
      <tbody>{rows.map(account => <tr key={account.id}>
        <td><strong>{account.name}</strong></td><td><code>{account.code}</code></td>
        <td>{account.roleLabel}</td><td><span className={account.active ? s.active : s.inactive}>{account.active ? 'Aktif' : 'Nonaktif'}</span></td>
        <td>{account.canEdit && !data.readOnly ? <button type="button" className={s.edit} onClick={() => openEditor(account)} aria-label={'Ubah ID atau password ' + account.name}><KeyRound size={15}/> Ubah ID / password</button> :
          <span className={s.restriction}>{account.restriction ?? 'Tidak dapat diubah melalui halaman ini.'}</span>}</td>
      </tr>)}{!rows.length && <tr><td colSpan={5} className={s.empty}>Belum ada akun Keuangan yang cocok dengan pencarian.</td></tr>}</tbody>
    </table></div>
    <footer className={s.pagination}><span>Halaman {data.page} dari {data.pages}</span><nav aria-label="Halaman daftar akun">{data.page > 1 && <Link href={pageUrl(data.page - 1)}>← Sebelumnya</Link>}{data.page < data.pages && <Link href={pageUrl(data.page + 1)}>Berikutnya →</Link>}</nav></footer>
    <dialog ref={dialog} className={s.dialog} aria-labelledby="finance-account-editor-title" aria-describedby="finance-account-editor-description"
      onCancel={event => { event.preventDefault(); closeEditor(); }} onClose={closeEditor}>
      {selected && <form onSubmit={save}>
        <header className={s.dialogHeader}><span className={s.icon}><KeyRound size={22}/></span><div><h2 id="finance-account-editor-title">Ubah ID / password</h2><p>{selected.name} · {selected.roleLabel}</p></div><button type="button" aria-label="Tutup pengaturan akun" disabled={busy} onClick={closeEditor}><X size={20}/></button></header>
        <p id="finance-account-editor-description" className={s.description}>ID internal dan riwayat pengajuan tetap sama. Pengguna akan keluar dari seluruh perangkat setelah perubahan disimpan.</p>
        <fieldset disabled={busy}>
          <label htmlFor="finance-account-code">ID login / kode akun</label>
          <input id="finance-account-code" name="code" required minLength={3} maxLength={32} autoComplete="off" autoCapitalize="characters" spellCheck={false} value={code} onChange={event => setCode(event.target.value)}/>
          <small>3–32 karakter. Boleh huruf saja, misalnya Admin atau Bendahara; angka dan tanda tidak wajib. Huruf besar/kecil dianggap sama. ID login lama tidak berlaku setelah ID diubah.</small>
          <label htmlFor="finance-account-password">Password baru <span>(opsional)</span></label>
          <div className={s.passwordField}><input id="finance-account-password" name="password" type={visible ? 'text' : 'password'} autoComplete="new-password" minLength={12} maxLength={72} value={password} onChange={event => setPassword(event.target.value)}/><button type="button" onClick={() => setVisible(value => !value)} aria-label={visible ? 'Sembunyikan password baru' : 'Tampilkan password baru'} aria-pressed={visible}>{visible ? <EyeOff size={18}/> : <Eye size={18}/>}</button></div>
          <small>Kosongkan untuk mempertahankan password. Password baru minimal 12 karakter, maksimal 72 byte.</small>
          <label htmlFor="finance-account-confirmation">Konfirmasi password baru</label>
          <input id="finance-account-confirmation" name="password_confirmation" type={visible ? 'text' : 'password'} autoComplete="new-password" required={!!password} maxLength={72} value={confirmation} onChange={event => setConfirmation(event.target.value)}/>
        </fieldset>
        {error && <p className={s.error} role="alert">{error}</p>}
        <footer className={s.dialogFooter}><button type="button" className={s.cancel} onClick={closeEditor} disabled={busy}>Batal</button><button type="submit" className="finance-button" disabled={busy || unchanged}>{busy ? 'Menyimpan…' : 'Simpan perubahan'}</button></footer>
      </form>}
    </dialog>
  </div>;
}
