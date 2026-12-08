import Link from 'next/link';
import type { Income, Muzakki, Reference } from '@/contracts/modules/sipzakat';
import PrintButton from './PrintButton';
import SignatureImage from './SignatureImage';
import { terbilangRupiah } from '../lib/receipt-format';
import s from '../receipt.module.css';

export default function ReceiptDocument({income, muzakki, references}: {income: Income; muzakki: Muzakki; references: Reference[]}) {
  const reference = (kind: string, key: string | null) => references.find(row => row.kind === kind && row.id === key)?.name ?? '—';
  const status = {paid: 'Lunas', waiting: 'Menunggu', cancelled: 'Dibatalkan', invalid: 'Tidak valid'}[income.status];
  const amount = `Rp ${BigInt(income.amount).toLocaleString('id-ID')}`;
  const isZakat = reference('fund_types', income.fundTypeId).toLocaleLowerCase('id-ID').includes('zakat');
  const showSignature = income.status === 'paid' && income.receivingOfficerName === 'Muhamad Irfandi' && income.signatureAvailable;
  return <main className={s.page}>
    <div className={s.toolbar}><Link href="/admin/sipzakat">← Kembali ke SIP Zakat</Link><PrintButton/></div>
    <article className={s.paper}>
      <header className={s.header}>
        <div><p className={s.brand}>SOLIDARITAS INSAN PEDULI</p><h1>{isZakat ? 'Tanda Terima Setor Zakat' : 'Tanda Terima Setor Dana'}</h1><p className={s.receiptCode}>SIP Zakat · No. {income.code}</p></div>
        <strong className={`${s.badge} ${income.status !== 'paid' ? s.draftBadge : ''}`}>{status}</strong>
      </header>
      {income.status !== 'paid' && <p className={s.draftNotice}>DRAF - BUKAN BUKTI PEMBAYARAN LUNAS</p>}
      <div className={s.body}>
        <dl className={s.details}>{[
          ['Tanggal penerimaan', new Intl.DateTimeFormat('id-ID', {dateStyle: 'long', timeZone: 'Asia/Jakarta'}).format(new Date(`${income.date}T00:00:00+07:00`))],
          ['Nama muzakki', muzakki.name], ['Jenis dana', reference('fund_types', income.fundTypeId)],
          ['Program', reference('programs', income.programId)], ['NPWZ', muzakki.npwz ?? '—'], ['Alamat', muzakki.address ?? '—'],
        ].map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}
          <div><dt>NPWP muzakki</dt><dd>{muzakki.npwp || <span className={s.blankLine} aria-label="Belum dicatat"/>}</dd></div>
          <div><dt>NPWP lembaga</dt><dd><span className={s.blankLine} aria-label="Belum tersedia"/></dd></div>
        </dl>
        <div className={s.highlightGrid}>
          <section className={s.amountCard}><h2>Nominal penerimaan</h2><strong className={`${s.amount} ${amount.length > 18 ? s.amountCompact : ''}`}>{amount}</strong><p className={s.words}>{terbilangRupiah(income.amount)}</p></section>
          <aside className={s.infoCard}><h2>{isZakat ? 'Zakat & administrasi perpajakan' : 'Catatan penerimaan'}</h2><p>{isZakat ? 'Zakat atas penghasilan dapat menjadi pengurang penghasilan bruto apabila disalurkan melalui badan atau lembaga yang memenuhi ketentuan pemerintah dan didukung bukti pembayaran yang sah. Lengkapi identitas dan persyaratan sesuai ketentuan DJP.' : 'Simpan tanda terima ini sebagai catatan penyerahan dana. Periksa nama, tanggal, dan nominal penerimaan sebelum dokumen digunakan.'}</p>{isZakat && <a href="https://pajak.go.id/id/coretaxpedia/bukti-pembayaran-zakat-atau-sumbangan-keagamaan-yang-bersifat-wajib" target="_blank" rel="noopener noreferrer">Ketentuan bukti pembayaran · DJP ↗</a>}</aside>
        </div>
        {income.notes && <section className={s.notes}><h2>Keterangan</h2><p>{income.notes}</p></section>}
        <div className={s.closing}>
          <p>Terima kasih telah menunaikan {isZakat ? 'zakat' : 'amanah kebaikan'}. Semoga Allah Subhanahu wa Ta’ala memberi keberkahan pada harta yang tersisa dan membalasnya dengan pahala berlipat.</p>
          <section className={s.signature}><p>Petugas penerima,</p><div className={`${s.signatureSpace} ${showSignature ? s.signatureWithStamp : ''}`}>{showSignature && <SignatureImage key={income.id} incomeId={income.id}/>}</div><strong>{income.receivingOfficerName || '________________________'}</strong>{!income.receivingOfficerName && <small>Petugas belum dicatat</small>}</section>
        </div>
      </div>
      <footer className={s.footer}><p>Dicetak dari catatan SIP Zakat di SIPERP. {income.status === 'paid' ? 'Penerimaan ditandai lunas oleh petugas; dokumen ini bukan konfirmasi transaksi bank.' : 'Status penerimaan belum lunas.'}</p><p>ID catatan: {income.id}</p></footer>
    </article>
  </main>;
}
