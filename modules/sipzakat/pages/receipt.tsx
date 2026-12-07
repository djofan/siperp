import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ApiError } from '@/lib/api';
import { getIncome, getMuzakki, getReferences } from '../api/server';
import PrintButton from '../components/PrintButton';
import s from '../workspace.module.css';

export default async function Receipt({params}: {params: Promise<{id: string}>}) {
  const {id} = await params;
  let data: Awaited<ReturnType<typeof load>>;
  try {
    data = await load(id);
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) notFound();
    return <main className={s.receipt}><h1>Bukti belum dapat dibuka</h1><p>Akses tidak tersedia atau layanan sedang bermasalah. Coba kembali melalui akun yang memiliki akses SIP Zakat.</p><Link href="/admin/sipzakat">Kembali</Link></main>;
  }
  const {income, muzakki, items} = data;
  const reference = (kind: string, key: string | null) => items.find(row => row.kind === kind && row.id === key)?.name ?? '—';
  const status = {paid: 'Lunas', waiting: 'Menunggu', cancelled: 'Dibatalkan', invalid: 'Tidak valid'}[income.status];
  return <main className={s.receipt}>
    <div className={s.printActions}><Link href="/admin/sipzakat">Kembali ke SIP Zakat</Link><PrintButton/></div>
    <header><small>SOLIDARITAS INSAN PEDULI</small><h1>Bukti Penerimaan Dana</h1><p>SIP Zakat · {income.code}</p><strong>{status}</strong></header>
    {income.status !== 'paid' && <p className={s.watermark}>DRAF — BUKAN BUKTI PEMBAYARAN LUNAS</p>}
    <dl>{[
      ['Tanggal penerimaan', new Intl.DateTimeFormat('id-ID', {dateStyle: 'long', timeZone: 'Asia/Jakarta'}).format(new Date(`${income.date}T00:00:00+07:00`))],
      ['Nama muzakki', muzakki.name], ['Jenis dana', reference('fund_types', income.fundTypeId)], ['Program', reference('programs', income.programId)], ['NPWZ', muzakki.npwz ?? '—'], ['Alamat', muzakki.address ?? '—'],
    ].map(([label,value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}</dl>
    <h2>Nominal penerimaan</h2><div className={s.total}>Rp {BigInt(income.amount).toLocaleString('id-ID')}</div>
    {income.notes && <><h2>Keterangan</h2><p>{income.notes}</p></>}
    <footer>Dicetak dari catatan SIP Zakat di SIPERP. {income.status === 'paid' ? 'Penerimaan ditandai lunas oleh petugas; dokumen ini bukan konfirmasi transaksi bank.' : 'Status penerimaan belum lunas.'}<br/>ID catatan: {income.id}</footer>
  </main>;
}

async function load(id: string) {
  const income = await getIncome(id);
  const [muzakki, {items}] = await Promise.all([getMuzakki(income.muzakkiId), getReferences()]);
  return {income, muzakki, items};
}
