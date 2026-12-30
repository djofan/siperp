'use client';

import { useEffect, useRef, useState, type FormEvent } from 'react';
import Link from 'next/link';
import { ArrowLeft, ArrowUpRight, Calculator, CheckCheck, ChevronRight, CircleDollarSign, Clock3, Download, FileText, LayoutDashboard, Plus, Search, Settings, SlidersHorizontal, Users, Wallet, X } from 'lucide-react';
import type { Income, Muzakki, Overview, Page, Reference, ReferenceKind, ZakatCalculation } from '@/contracts/modules/sipzakat';
import { request } from '../api/client';
import s from '../workspace.module.css';
import ZakatCalculator from './ZakatCalculator';

type Tab = 'dashboard' | 'muzakki' | 'incomes' | 'reports' | 'settings' | 'calculator';
type Draft = Record<string, string>;
const statusLabels: Record<Income['status'], string> = { paid: 'Lunas', waiting: 'Menunggu', cancelled: 'Dibatalkan', invalid: 'Tidak valid' };
const money = (amount: string) => `Rp ${BigInt(amount || '0').toLocaleString('id-ID')}`;
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
const date = (value: string | null) => value ? new Intl.DateTimeFormat('id-ID', {dateStyle: 'medium', timeZone: 'Asia/Jakarta'}).format(new Date(`${value.slice(0,10)}T00:00:00+07:00`)) : '—';
const tabs = [ ['dashboard', 'Dashboard', LayoutDashboard], ['muzakki', 'Data muzakki', Users], ['incomes', 'Penerimaan', CircleDollarSign], ['calculator', 'Kalkulator zakat', Calculator], ['reports', 'Laporan', FileText], ['settings', 'Data referensi', Settings] ] as const;
const descriptions: Record<Tab, string> = {
  dashboard: 'Pantau penerimaan dan layanan muzakki dalam satu tempat.',
  muzakki: 'Kelola identitas, kontak, dan catatan muzakki.',
  incomes: 'Catat penerimaan, periksa status, dan cetak bukti.',
  reports: 'Tinjau penerimaan sesuai periode dan unduh laporan Excel.',
  settings: 'Atur pilihan yang digunakan saat mencatat data.',
  calculator: 'Hitung zakat dan lanjutkan ke pencatatan penerimaan.',
};

export default function Workspace({initialOverview, initialReferences, receivingOfficers}: {initialOverview: Overview; initialReferences: Reference[]; receivingOfficers: string[]}) {
  const [tab, setTab] = useState<Tab>('dashboard');
  const [overview, setOverview] = useState(initialOverview);
  const [references, setReferences] = useState(initialReferences);
  const [donors, setDonors] = useState<Page<Muzakki> | null>(null);
  const [incomes, setIncomes] = useState<Page<Income> | null>(null);
  const [page, setPage] = useState(1);
  const [query, setQuery] = useState('');
  const [search, setSearch] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [fund, setFund] = useState('');
  const [status, setStatus] = useState('');
  const [revision, setRevision] = useState(0);
  const [loading, setLoading] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [editing, setEditing] = useState<Income | Muzakki | null>(null);
  const [formType, setFormType] = useState<'muzakki' | 'income' | 'reference'>('muzakki');
  const [donorSearch, setDonorSearch] = useState('');
  const [donorChoices, setDonorChoices] = useState<Muzakki[]>([]);
  const dialog = useRef<HTMLDialogElement>(null);
  const filter = new URLSearchParams();
  if (query) filter.set('q', query);
  if (from) filter.set('filter[from]', from);
  if (to) filter.set('filter[to]', to);
  if (fund) filter.set('filter[fundTypeId]', fund);
  if (status) filter.set('filter[status]', status);
  const filterString = filter.toString();
  const options = (kind: ReferenceKind) => references.filter(r => r.kind === kind);
  const name = (kind: ReferenceKind, id: string | null) => references.find(r => r.kind === kind && r.id === id)?.name ?? '—';

  useEffect(() => {
    const abort = new AbortController();
    if (tab === 'calculator') { setLoading(false); return () => abort.abort(); }
    setLoading(true);
    setError('');
    async function load() {
      try {
        const data = await request<Overview>(`overview?${filterString}`, {signal: abort.signal});
        if (!abort.signal.aborted) setOverview(data);
        if (tab === 'muzakki') {
          const result = await request<Page<Muzakki>>(`muzakkis?q=${encodeURIComponent(query)}&page=${page}`, {signal: abort.signal}, false);
          if (!abort.signal.aborted) setDonors(result);
        } else if (tab !== 'settings') {
          const result = await request<Page<Income>>(`incomes?${filterString}&page=${page}`, {signal: abort.signal}, false);
          if (!abort.signal.aborted) setIncomes(result);
        }
      } catch (e) { if (!abort.signal.aborted) setError(e instanceof Error ? e.message : 'Data belum dapat dimuat.'); }
      finally { if (!abort.signal.aborted) setLoading(false); }
    }
    void load();
    return () => abort.abort();
  }, [tab, page, query, filterString, revision]);

  useEffect(() => {
    if (!draft) { dialog.current?.close(); return; }
    dialog.current?.showModal();
  }, [draft]);

  useEffect(() => {
    if (!draft || formType !== 'income') return;
    const abort = new AbortController();
    const timer = setTimeout(() => { void request<Page<Muzakki>>(`muzakkis?q=${encodeURIComponent(donorSearch)}&per_page=100`, {signal: abort.signal}, false).then(result => setDonorChoices(result.data)).catch(() => { if (!abort.signal.aborted) setNotice('Daftar muzakki belum dimuat. Periksa koneksi atau coba cari kembali.'); }); }, 250);
    return () => { clearTimeout(timer); abort.abort(); };
  }, [donorSearch, formType, draft]);

  function switchTab(next: Tab) { setTab(next); setPage(1); setSearch(''); setQuery(''); setError(''); }
  function open(type: typeof formType, row?: Income | Muzakki, defaults?: Draft) {
    setFormType(type); setEditing(row ?? null); setNotice(''); setDonorSearch('');
    const values: Draft = { requestId: crypto.randomUUID(), reason: '' };
    if (type === 'income') Object.assign(values, {muzakkiId: '', fundTypeId: options('fund_types')[0]?.id ?? '', programId: '', amount: '', baseAmount: '', ratePercent: '', date: today(), status: 'paid', notes: '', receivingOfficerName: row ? '' : receivingOfficers[0] ?? ''});
    if (type === 'reference') Object.assign(values, {kind: 'programs', name: ''});
    if (row) for (const [key, value] of Object.entries(row)) if (value !== null) values[key] = String(value);
    setDraft({...values, ...defaults});
  }
  function change(key: string, value: string) { setDraft(current => current ? {...current, [key]: value} : null); }
  function close() { if (!busy) { setDraft(null); setEditing(null); setNotice(''); } }
  async function save(event: FormEvent) {
    event.preventDefault(); if (!draft) return;
    setBusy(true); setNotice('');
    const nullable = (v: string | undefined) => v?.trim() || null;
    const payload: Record<string, unknown> = { requestId: draft.requestId };
    if (editing) Object.assign(payload, {version: editing.version, reason: draft.reason});
    if (formType === 'muzakki') {
      payload.name = draft.name;
      payload.typeId = nullable(draft.typeId);
      for (const key of ['phone', 'email', 'address', 'gender', 'nik', 'npwp', 'npwz', 'birthPlace', 'birthDate', 'jobId', 'institutionId', 'provinceId', 'regencyId', 'districtId', 'haulDate', 'notes']) payload[key] = nullable(draft[key]);
    } else if (formType === 'income') Object.assign(payload, {muzakkiId: draft.muzakkiId, fundTypeId: draft.fundTypeId, programId: nullable(draft.programId), amount: draft.amount, baseAmount: nullable(draft.baseAmount), ratePercent: nullable(draft.ratePercent), date: draft.date, status: draft.status, notes: nullable(draft.notes), ...(!editing || !('receivingOfficerName' in editing) || draft.receivingOfficerName !== (editing.receivingOfficerName ?? '') ? {receivingOfficerName: nullable(draft.receivingOfficerName)} : {})});
    else Object.assign(payload, {kind: draft.kind, name: draft.name});
    try {
      const path = formType === 'muzakki' ? 'muzakkis' : formType === 'income' ? 'incomes' : 'references';
      await request(`${path}${editing ? `/${encodeURIComponent(editing.id)}` : ''}`, {method: editing ? 'PATCH' : 'POST', body: JSON.stringify(payload)});
      setDraft(null); setEditing(null); setRevision(value => value + 1); setNotice('Data berhasil disimpan.');
      if (formType === 'reference') setReferences((await request<{items: Reference[]}>('references')).items);
    } catch (e) { setNotice(e instanceof Error ? e.message : 'Belum berhasil menyimpan. Isian tetap tersedia.'); }
    finally { setBusy(false); }
  }

  async function exportExcel() {
    setBusy(true); setNotice('');
    try {
      const all: Income[] = [];
      for (let n = 1; ; n++) {
        const result = await request<Page<Income>>(`incomes?${filterString}&per_page=100&page=${n}`, {}, false);
        if (result.meta.total > 20000) throw new Error('Pilih rentang tanggal yang lebih kecil; maksimal 20.000 penerimaan per unduhan.');
        all.push(...result.data);
        if (n >= result.meta.last_page) break;
      }
      const {Workbook} = await import('exceljs');
      const book = new Workbook(); const sheet = book.addWorksheet('Penerimaan');
      sheet.columns = [ {header: 'Tanggal', key: 'date', width: 16}, {header: 'Kode bukti', key: 'code', width: 42}, {header: 'Muzakki', key: 'donor', width: 32}, {header: 'Jenis dana', key: 'fund', width: 20}, {header: 'Program', key: 'program', width: 34}, {header: 'Nominal (Rp)', key: 'amount', width: 22}, {header: 'Status', key: 'status', width: 18}, {header: 'Petugas penerima', key: 'officer', width: 26}, {header: 'Keterangan', key: 'notes', width: 48} ];
      for (const row of all) sheet.addRow({date: row.date, code: row.code, donor: row.muzakkiName ?? '', fund: name('fund_types', row.fundTypeId), program: name('programs', row.programId), amount: Number(row.amount), status: statusLabels[row.status], officer: row.receivingOfficerName ?? '', notes: row.notes ?? ''});
      sheet.views = [{state: 'frozen', ySplit: 1}]; sheet.autoFilter = `A1:I${Math.max(1, sheet.rowCount)}`;
      sheet.getRow(1).font = {bold: true, color: {argb: 'FFFFFFFF'}};
      sheet.getRow(1).fill = {type: 'pattern', pattern: 'solid', fgColor: {argb: 'FF123E46'}};
      sheet.getRow(1).height = 28; sheet.getColumn('amount').numFmt = '#,##0';
      sheet.eachRow((row, index) => { if (index > 1) { row.alignment = {vertical: 'top', wrapText: true}; if (index % 2 === 0) row.fill = {type: 'pattern', pattern: 'solid', fgColor: {argb: 'FFF0F5F5'}}; } });
      const bytes = await book.xlsx.writeBuffer(); const url = URL.createObjectURL(new Blob([bytes], {type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'}));
      const link = document.createElement('a'); link.href = url; link.download = `sip-zakat-penerimaan-${today()}.xlsx`; link.click(); setTimeout(() => URL.revokeObjectURL(url), 1000);
      setNotice('Laporan diunduh sesuai filter. Hanya status Lunas dihitung sebagai dana diterima.');
    } catch (e) { setNotice(e instanceof Error ? e.message : 'Laporan belum dapat diunduh.'); }
    finally { setBusy(false); }
  }
  const pagination = tab === 'muzakki' ? donors?.meta : incomes?.meta;
  const activeFilters = !!(query || (tab !== 'muzakki' && (from || to || fund || status)));
  const tabTitle = tabs.find(([id]) => id === tab)?.[1];
  const metrics = [
    {label: 'Muzakki aktif', value: String(overview.muzakkiCount), hint: 'Seluruh data muzakki', Icon: Users},
    {label: 'Total penerimaan', value: String(overview.incomeCount), hint: 'Sesuai filter yang dipilih', Icon: FileText},
    {label: 'Dana diterima', value: money(overview.paidAmount), hint: 'Penerimaan berstatus Lunas', Icon: Wallet},
    {label: 'Menunggu pembayaran', value: String(overview.waitingCount), hint: 'Perlu pemeriksaan pembayaran', Icon: Clock3},
  ];
  const field = (key: string, label: string, type = 'text', required = false) => <label key={key}>{label}{required ? ' *' : ''}<input type={type} required={required} value={draft?.[key] ?? ''} onChange={event => change(key, event.target.value)}/></label>;
  const select = (key: string, label: string, kind: ReferenceKind, required = false) => <label>{label}{required ? ' *' : ''}<select required={required} value={draft?.[key] ?? ''} onChange={event => change(key, event.target.value)}><option value="">Pilih {label.toLowerCase()}</option>{options(kind).map(row => <option key={row.id} value={row.id}>{row.name}</option>)}</select></label>;

  return <div className={s.workspace}>
    <aside className={s.sidebar}>
      <Link className={s.brand} href="/admin/sipzakat"><span><CircleDollarSign size={26}/></span><div>SIP Zakat<small>Penerimaan & layanan muzakki</small></div></Link>
      <div className={s.navigation}><p className={s.navLabel}>RUANG KERJA</p><nav aria-label="Navigasi SIP Zakat">{tabs.filter(([id]) => id !== 'settings' || overview.canManage).map(([id, label, Icon]) => <button key={id} aria-current={tab === id ? 'page' : undefined} onClick={() => switchTab(id)}><Icon size={18}/><span>{label}</span>{tab === id && <ChevronRight size={15}/>}</button>)}</nav></div>
      <Link className={s.back} href="/admin"><ArrowLeft size={16}/> Kembali ke ERP<ArrowUpRight size={14}/></Link>
    </aside>
    <div className={s.content}>
    <div className={s.topbar}><span>SIP Zakat <ChevronRight size={14}/> <strong>{tabTitle}</strong></span><span className={s.role}>{({superadmin: 'Superadmin', admin: 'Admin', operator: 'Operator', viewer: 'Pembaca'} as Record<string, string>)[overview.role] ?? 'Ruang kerja internal'}</span></div>
    <main className={s.main}><header className={s.heading}><div><p className={s.eyebrow}>PENGELOLAAN ZAKAT</p><h1>{tabTitle}</h1><p>{descriptions[tab]}</p></div>{overview.canWrite && tab !== 'settings' && tab !== 'calculator' && <button className={s.primary} onClick={() => open(tab === 'muzakki' ? 'muzakki' : 'income')}><Plus size={17}/>{tab === 'muzakki' ? 'Tambah muzakki' : 'Catat penerimaan'}</button>}</header>
      {error && <p className={s.error} role="alert">{error} <button onClick={() => setRevision(x => x + 1)}>Coba lagi</button></p>}
      {notice && !draft && <p className={s.notice} role="status">{notice}</p>}
      {tab === 'calculator' ? <ZakatCalculator canWrite={overview.canWrite} onUse={(result: ZakatCalculation) => {
        switchTab('incomes');
        open('income', undefined, {amount: result.amount, baseAmount: result.baseAmount, ratePercent: result.ratePercent ?? '', status: 'waiting', fundTypeId: options('fund_types').find(row => row.name.trim().toLowerCase() === 'zakat')?.id ?? '', notes: `Zakat ${result.type === 'maal' ? 'mal' : result.type === 'income' ? 'penghasilan' : 'fitrah'}${result.type === 'income' ? ` (${result.period === 'monthly' ? 'bulanan' : 'tahunan'})` : ''}`});
      }}/> : <>
      {tab !== 'muzakki' && tab !== 'settings' && <div className={s.stats}>{metrics.map(({label, value, hint, Icon}) => <section key={label}><div className={s.statLabel}><span>{label}</span><Icon size={18}/></div><strong>{loading ? '…' : value}</strong><small>{hint}</small></section>)}</div>}
      {tab !== 'settings' && <form className={s.filters} onSubmit={e => {e.preventDefault(); setQuery(search); setPage(1);}}>
        <div className={s.filterHeading}><span><SlidersHorizontal size={16}/> {tab === 'muzakki' ? 'Cari muzakki' : 'Filter penerimaan'}</span>{activeFilters && <span className={s.filterBadge}>Filter aktif</span>}</div>
        <div className={`${s.filterFields} ${tab === 'muzakki' ? s.donorFilters : ''}`}>
          <label className={s.search}>Pencarian<div className={s.searchInput}><Search size={17}/><input placeholder={tab === 'muzakki' ? 'Nama muzakki' : 'Nama muzakki atau kode bukti'} value={search} onChange={e => setSearch(e.target.value)}/></div></label>
          {tab !== 'muzakki' && <><label>Dari tanggal<input type="date" value={from} onChange={e => {setFrom(e.target.value); setPage(1);}}/></label><label>Sampai tanggal<input type="date" min={from || undefined} value={to} onChange={e => {setTo(e.target.value); setPage(1);}}/></label><label>Jenis dana<select value={fund} onChange={e => {setFund(e.target.value); setPage(1);}}><option value="">Semua dana</option>{options('fund_types').map(r => <option value={r.id} key={r.id}>{r.name}</option>)}</select></label><label>Status<select value={status} onChange={e => {setStatus(e.target.value); setPage(1);}}><option value="">Semua status</option>{Object.entries(statusLabels).map(([id, label]) => <option value={id} key={id}>{label}</option>)}</select></label></>}
          <div className={s.filterActions}><button className={s.primary} type="submit"><Search size={15}/>Cari</button><button type="button" onClick={() => {setSearch(''); setQuery(''); setFrom(''); setTo(''); setFund(''); setStatus(''); setPage(1);}}>Reset</button></div>
        </div>
      </form>}
      {tab === 'dashboard' && <section className={s.card}><div className={s.sectionHeading}><div><h2>Ringkasan per jenis dana</h2><p>Penerimaan lunas sesuai filter. Nominal ini merupakan rekap penerimaan, bukan saldo kas atau bank.</p></div><span className={s.paid}><CheckCheck size={13}/> Lunas</span></div>{overview.byFund.length ? <div className={s.funds}>{overview.byFund.map(row => <div key={row.fundTypeId}><span>{name('fund_types', row.fundTypeId)} <small>{row.count} penerimaan</small></span><strong>{money(row.amount)}</strong></div>)}</div> : <div className={s.emptySummary}><span className={s.emptyIcon}><Wallet size={24}/></span><div><h3>Belum ada dana diterima{activeFilters ? ' sesuai filter' : ''}</h3><p>{activeFilters ? 'Coba pilih periode atau jenis dana lainnya.' : 'Ringkasan akan tampil setelah penerimaan berstatus Lunas tersedia.'}</p></div></div>}</section>}
      {tab === 'settings' ? <section className={s.card}><div className={s.row}><div><h2>Pilihan pencatatan</h2><p>Kelola jenis dana, program, jenis muzakki, lembaga dan pekerjaan.</p></div><button onClick={() => open('reference')}><Plus size={16}/> Tambah pilihan</button></div><div className={s.referenceGrid}>{(['fund_types', 'programs', 'zakat_types', 'institution_types', 'jobs'] as const).map((kind, index) => <section className={s.reference} key={kind}><h3>{['Jenis dana', 'Program', 'Jenis muzakki', 'Jenis lembaga', 'Pekerjaan'][index]}</h3><ul>{options(kind).map(row => <li key={row.id}>{row.name}</li>)}</ul>{!options(kind).length && <p>Belum ada pilihan. Tambahkan atau impor data lama sebelum mencatat penerimaan.</p>}</section>)}</div></section> : <section className={s.card}><div className={s.row}><div><h2>{tab === 'muzakki' ? 'Daftar muzakki' : tab === 'reports' ? 'Rincian laporan' : 'Daftar penerimaan'}</h2><p className={s.tableHint}>{loading ? 'Memuat catatan…' : `${pagination?.total ?? 0} catatan${activeFilters ? ' sesuai filter' : ''}`}</p></div>{tab !== 'muzakki' && <button disabled={busy || loading || !!error} onClick={exportExcel}><Download size={16}/>{busy ? 'Menyiapkan…' : 'Unduh Excel'}</button>}</div>
        <div className={s.tableWrap} aria-busy={loading}>{loading ? <div className={s.empty} role="status">Memuat data…</div> : tab === 'muzakki' ? <table><thead><tr><th>Nama muzakki</th><th>Jenis</th><th>WhatsApp</th><th>Alamat</th><th>Pengingat haul</th><th>Aksi</th></tr></thead><tbody>{donors?.data.map(row => <tr key={row.id}><td><strong>{row.name}</strong><small>{row.email}</small></td><td>{name('zakat_types', row.typeId)}</td><td>{row.phone ?? '—'}</td><td>{row.address ?? '—'}</td><td>{date(row.haulDate)}</td><td><button onClick={() => open('muzakki', row)}>{overview.canWrite ? 'Lihat / edit' : 'Lihat'}</button></td></tr>)}</tbody></table> : <table><thead><tr><th>Tanggal / kode</th><th>Muzakki</th><th>Dana / program</th><th className={s.amount}>Nominal</th><th>Status</th><th>Aksi</th></tr></thead><tbody>{incomes?.data.map(row => <tr key={row.id}><td>{date(row.date)}<small>{row.code}</small></td><td><strong>{row.muzakkiName ?? '—'}</strong></td><td>{name('fund_types', row.fundTypeId)}<small>{name('programs', row.programId)}</small></td><td className={s.amount}>{money(row.amount)}</td><td><span className={row.status === 'paid' ? s.paid : row.status === 'waiting' ? s.status : s.inactiveStatus}>{statusLabels[row.status]}</span></td><td><div className={s.actions}><Link href={`/admin/sipzakat/penerimaan/${encodeURIComponent(row.id)}/cetak`} target="_blank" rel="noopener noreferrer">Cetak bukti</Link>{overview.canWrite && <button onClick={() => open('income', row)}>Koreksi</button>}</div></td></tr>)}</tbody></table>}{!loading && !error && !(tab === 'muzakki' ? donors?.data.length : incomes?.data.length) && <div className={s.empty}><span className={s.emptyIcon}>{tab === 'muzakki' ? <Users size={25}/> : <FileText size={25}/>}</span><h3>{activeFilters ? 'Tidak ada catatan yang cocok' : tab === 'muzakki' ? 'Belum ada muzakki tercatat' : 'Belum ada penerimaan tercatat'}</h3><p>{activeFilters ? 'Coba ubah kata pencarian atau filter yang digunakan.' : tab === 'muzakki' ? 'Data muzakki akan muncul setelah ditambahkan atau diimpor.' : 'Catatan akan tampil setelah penerimaan ditambahkan atau data lama diimpor.'}</p>{overview.canWrite && !activeFilters && <button onClick={() => open(tab === 'muzakki' ? 'muzakki' : 'income')}><Plus size={16}/>{tab === 'muzakki' ? 'Tambah muzakki' : 'Catat penerimaan'}</button>}</div>}</div>
        {pagination && <footer className={s.pagination}><span>{pagination.total} data · Halaman {pagination.current_page} / {Math.max(1, pagination.last_page)}</span><div><button disabled={page <= 1 || loading} onClick={() => setPage(x => x - 1)}>Sebelumnya</button><button disabled={page >= pagination.last_page || loading} onClick={() => setPage(x => x + 1)}>Berikutnya</button></div></footer>}
      </section>}
      </>}
    </main>
    </div>
    <dialog ref={dialog} className={s.dialog} onCancel={e => {e.preventDefault(); close();}}><form onSubmit={save}><div className={s.row}><div><p className={s.eyebrow}>{editing ? 'PERIKSA & KOREKSI' : 'CATAT DATA BARU'}</p><h2>{formType === 'muzakki' ? 'Data muzakki' : formType === 'income' ? 'Penerimaan dana' : 'Pilihan pencatatan'}</h2></div><button type="button" aria-label="Tutup formulir" disabled={busy} onClick={close}><X size={20}/></button></div><fieldset disabled={busy || (!overview.canWrite && formType !== 'reference')} className={s.fields}>
      {formType === 'muzakki' ? <>{field('name', 'Nama muzakki', 'text', true)}{select('typeId', 'Jenis muzakki', 'zakat_types')}{field('phone', 'Nomor WhatsApp', 'tel')}{field('email', 'Email', 'email')}<label className={s.full}>Alamat<textarea value={draft?.address ?? ''} onChange={e => change('address', e.target.value)}/></label>{field('gender', 'Jenis kelamin')}{field('birthPlace', 'Tempat lahir')}{field('birthDate', 'Tanggal lahir', 'date')}{field('haulDate', 'Tanggal pengingat haul', 'date')}{field('nik', 'NIK')}{field('npwp', 'NPWP')}{field('npwz', 'NPWZ')}{select('jobId', 'Pekerjaan', 'jobs')}{select('institutionId', 'Jenis lembaga', 'institution_types')}<label className={s.full}>Catatan<textarea value={draft?.notes ?? ''} onChange={e => change('notes', e.target.value)}/></label></> : formType === 'income' ? <><label className={s.full}>Cari muzakki<input placeholder="Ketik nama muzakki…" value={donorSearch} onChange={e => {setDonorSearch(e.target.value); change('muzakkiId', '');}}/></label><label className={s.full}>Muzakki *<select required value={draft?.muzakkiId ?? ''} onChange={e => change('muzakkiId', e.target.value)}><option value="">Pilih muzakki</option>{editing && 'muzakkiId' in editing && !donorChoices.some(d => d.id === editing.muzakkiId) && <option value={editing.muzakkiId}>{editing.muzakkiName}</option>}{donorChoices.map(row => <option key={row.id} value={row.id}>{row.name}{row.phone ? ` · ${row.phone}` : ` · ID ${row.id}`}</option>)}</select><small>Belum terdaftar? Tambahkan melalui menu Data muzakki terlebih dahulu.</small></label>{select('fundTypeId', 'Jenis dana', 'fund_types', true)}{select('programId', 'Program', 'programs')}<label>Nominal (Rp) *<input required inputMode="numeric" value={draft?.amount ? BigInt(draft.amount).toLocaleString('id-ID') : ''} onChange={e => change('amount', e.target.value.replace(/[^0-9]/g, '').replace(/^0+/, ''))}/></label>{field('date', 'Tanggal penerimaan', 'date', true)}<label>Status *<select value={draft?.status ?? 'paid'} onChange={e => change('status', e.target.value)}>{Object.entries(statusLabels).map(([id, label]) => <option value={id} key={id}>{label}</option>)}</select></label><label>Petugas penerima{!editing ? ' *' : ''}<select required={!editing} value={draft?.receivingOfficerName ?? ''} onChange={e => change('receivingOfficerName', e.target.value)}><option value="">{editing ? 'Belum dicatat' : 'Pilih petugas penerima'}</option>{draft?.receivingOfficerName && !receivingOfficers.includes(draft.receivingOfficerName) && <option value={draft.receivingOfficerName} disabled>{draft.receivingOfficerName} (catatan lama)</option>}{receivingOfficers.map(officer => <option key={officer} value={officer}>{officer}</option>)}</select><small>Nama ini ditampilkan pada bukti cetak.</small></label><label className={s.full}>Keterangan<textarea value={draft?.notes ?? ''} onChange={e => change('notes', e.target.value)}/></label></> : <><label>Jenis pilihan<select value={draft?.kind ?? 'programs'} onChange={e => change('kind', e.target.value)}>{(['programs', 'fund_types', 'zakat_types', 'institution_types', 'jobs'] as const).map((id, index) => <option key={id} value={id}>{['Program', 'Jenis dana', 'Jenis muzakki', 'Jenis lembaga', 'Pekerjaan'][index]}</option>)}</select></label>{field('name', 'Nama pilihan', 'text', true)}</>}
      {editing && overview.canWrite && <label className={s.full}>Alasan koreksi *<textarea required minLength={5} value={draft?.reason ?? ''} onChange={e => change('reason', e.target.value)}/><small>Koreksi dicatat pada audit. Data lama tetap dipertahankan.</small></label>}
    </fieldset>{notice && <p role="alert" className={s.notice}>{notice}</p>}<footer className={s.row}><button type="button" disabled={busy} onClick={close}>Tutup</button>{overview.canWrite && <button className={s.primary} disabled={busy} type="submit">{busy ? 'Menyimpan…' : editing ? 'Simpan koreksi' : 'Simpan'}</button>}</footer></form></dialog>
  </div>;
}

