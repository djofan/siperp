'use client';

import { useState, type FormEvent } from 'react';
import { useRouter } from 'next/navigation';
import { Check, Save, UserRound } from 'lucide-react';
import { ChangePassword } from '@/modules/core/ChangePassword';
import s from '../styles/profile.module.css';

export function FinanceProfile({initialName, code}: {initialName: string; code: string}) {
  const router = useRouter();
  const [name, setName] = useState(initialName);
  const [savedName, setSavedName] = useState(initialName);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy) return;
    const trimmed = name.trim();
    if (!trimmed) { setError('Nama wajib diisi.'); setSuccess(''); return; }
    setBusy(true); setError(''); setSuccess('');
    try {
      const response = await fetch('/api/auth/profile', {method: 'PATCH', credentials: 'same-origin',
        headers: {'Content-Type': 'application/json', Accept: 'application/json'}, body: JSON.stringify({name: trimmed})});
      const body = await response.json().catch(() => null);
      if (!response.ok) throw new Error(response.status === 422 ? 'Periksa nama Anda. Gunakan 1–191 karakter.' : response.status === 429 ? 'Terlalu banyak perubahan. Tunggu sebentar lalu coba lagi.' : response.status === 401 ? 'Sesi Anda sudah berakhir. Silakan masuk kembali.' : 'Nama belum berhasil disimpan. Coba kembali.');
      if (typeof body?.data?.name !== 'string') throw new Error('Nama belum dapat dikonfirmasi. Muat ulang halaman sebelum mencoba kembali.');
      setName(body.data.name); setSavedName(body.data.name); setSuccess('Nama berhasil diperbarui.');
      router.refresh();
    } catch (e) { setError(e instanceof Error ? e.message : 'Tidak dapat terhubung. Isian Anda tetap tersedia.'); }
    finally { setBusy(false); }
  }

  return <div className={s.page}>
    <header className={s.heading}><p className="finance-kicker">AKUN SAYA</p><h1>Profil akun</h1><p>Kelola nama dan password akun SIPERP yang Anda gunakan.</p></header>
    <section className={s.identity} aria-label="Akun yang sedang digunakan"><span className={s.avatar} aria-hidden="true">{savedName.trim().split(/\s+/).slice(0,2).map(part => part[0]).join('').toUpperCase()}</span><div><strong>{savedName}</strong><span>Kode akun <b>{code}</b></span></div><span className={s.accountTag}><Check size={14}/> Akun Anda</span></section>
    <form className={s.profileForm} onSubmit={save}>
      <div className={s.sectionTitle}><span className={s.icon}><UserRound size={22}/></span><div><h2>Data profil</h2><p>Nama ini juga digunakan pada akun SIPERP Anda di modul lainnya.</p></div></div>
      <label htmlFor="finance-profile-name">Nama lengkap</label>
      <input id="finance-profile-name" name="name" autoComplete="name" required maxLength={191} value={name}
        disabled={busy} aria-invalid={!!error} aria-describedby={error ? 'finance-profile-error' : undefined}
        onChange={e => {setName(e.target.value); setSuccess(''); setError('');}}/>
      {error && <p id="finance-profile-error" className={s.error} role="alert">{error}</p>}
      {success && <p className={s.success} role="status">{success}</p>}
      <footer><p>Kode akun dan hak akses tetap dikelola oleh pengelola.</p><button type="submit" disabled={busy || name.trim() === savedName}><Save size={16}/>{busy ? 'Menyimpan…' : 'Simpan nama'}</button></footer>
    </form>
    <section className={s.security} aria-label="Keamanan akun"><ChangePassword initiallyOpen/></section>
  </div>;
}
