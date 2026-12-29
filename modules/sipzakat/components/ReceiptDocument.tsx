import Link from 'next/link';
import Image from 'next/image';
import type { Income, Muzakki, Reference } from '@/contracts/modules/sipzakat';
import PrintButton from './PrintButton';
import SignatureImage from './SignatureImage';
import { terbilangRupiah } from '../lib/receipt-format';
import s from '../receipt.module.css';

export default function ReceiptDocument({income, muzakki, references}: {income: Income; muzakki: Muzakki; references: Reference[]}) {
  const reference = (kind: string, key: string | null) => references.find(row => row.kind === kind && row.id === key)?.name ?? '—';
  const fund = reference('fund_types', income.fundTypeId);
  const program = reference('programs', income.programId);
  const status = {paid: 'Lunas', waiting: 'Menunggu', cancelled: 'Dibatalkan', invalid: 'Tidak valid'}[income.status];
  const isZakat = fund.toLocaleLowerCase('id-ID').includes('zakat');
  const usesPercentageRate = isZakat && !/fitrah/i.test(`${program} ${income.notes ?? ''}`);
  const ratePercent = income.ratePercent || (usesPercentageRate ? '2.5' : null);
  const baseAmount = income.baseAmount || (usesPercentageRate && ratePercent && Number(ratePercent) === 2.5 ? (BigInt(income.amount) * BigInt(40)).toString() : null);
  const showSignature = income.status === 'paid' && income.receivingOfficerName === 'Muhamad Irfandi' && income.signatureAvailable;
  const date = new Intl.DateTimeFormat('id-ID', {dateStyle: 'long', timeZone: 'Asia/Jakarta'}).format(new Date(`${income.date}T00:00:00+07:00`));
  const blank = <span className={s.blankLine} aria-label="Belum dicatat"/>;
  return <main className={s.page}>
    <div className={s.toolbar}><Link href="/admin/sipzakat">← Kembali ke SIP Zakat</Link><PrintButton/></div>
    <article className={s.paper}>
      <Image className={s.watermark} src="/sipzakat/receipt/lazsip-receipt-logo.png" alt="" aria-hidden="true" width={482} height={760} unoptimized loading="eager"/>
      <header className={s.header}>
        <div className={s.logos}><Image src="/sipzakat/receipt/lazsip-receipt-logo.png" alt="Logo LAZ SIP Tunaikan Zakat Bahagiakan Umat" width={482} height={760} unoptimized loading="eager"/></div>
        <div className={s.letterhead}><h2>Lembaga Amil Zakat<br/>Solidaritas Insan Peduli</h2><dl>
          <div><dt>Alamat / Telepon</dt><dd>Cibubur Mansion Blok A2 no.15, Cileungsi, Kec. Cileungsi, Kabupaten Bogor, Jawa Barat 16820</dd></div>
          <div><dt>Email</dt><dd>lazsip.id@gmail.com</dd></div>
          <div><dt>Izin Operasional</dt><dd>SK Kakanwil Kemenag Provinsi Jawa Barat No. 435 Tahun 2024</dd></div>
        </dl></div>
      </header>
      <div className={s.copyLabel}><div>{income.status !== 'paid' && <strong className={s.draftNotice}>DRAF - BUKAN BUKTI PEMBAYARAN LUNAS · {status}</strong>}</div><span>Lembar 1 Untuk Muzakki</span></div>
      <div className={s.body}>
        <div className={s.rule}/>
        <div className={s.receiptMeta}><div><h1>{isZakat ? 'Bukti Setor Zakat:' : 'Bukti Setor Dana:'}</h1><p>{income.code}</p></div><div><h2>Tanggal Setor:</h2><p>{date}</p></div></div>
        <dl className={s.details}>{[
          ['Telah diterima dari', muzakki.name], ['NPWZ', muzakki.npwz],
          ['NPWP', muzakki.npwp], ['Alamat', muzakki.address], ['Telepon', muzakki.phone],
        ].map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value || blank}</dd></div>)}</dl>
        <div className={s.rule}/>
        <table className={s.fundTable} aria-label="Rincian setoran"><colgroup><col className={s.descriptionColumn}/><col className={s.baseColumn}/><col className={s.rateColumn}/><col className={s.amountColumn}/></colgroup>
          <thead><tr><th scope="col">Keterangan</th><th scope="col">Dasar Pengenaan {isZakat ? 'Zakat' : 'Dana'}<br/>(Rp)</th><th scope="col">Kadar<br/>(%)</th><th scope="col">Jumlah {isZakat ? 'Zakat' : 'Dana'}<br/>(Rp)</th></tr></thead>
          <tbody><tr><td>{fund}{program !== '—' && <small>{program}</small>}</td><td>{baseAmount ? `Rp ${BigInt(baseAmount).toLocaleString('id-ID')}` : '—'}</td><td>{ratePercent ? `${ratePercent.replace('.', ',')}%` : '—'}</td><td className={s.amount}>Rp {BigInt(income.amount).toLocaleString('id-ID')}</td></tr></tbody>
        </table>
        <p className={s.words}><strong>Terbilang:</strong> {terbilangRupiah(income.amount)}</p>
        <p className={s.blessing}>Semoga Allah subhanahu wa ta&apos;ala memberikan pahala kepada {muzakki.name} atas harta yang telah dikeluarkan dan menjadi berkah atas harta lainnya, aamiin allahumma aamiin.</p>
        <div className={s.signatures}>
          <div className={s.rule}/>
          <div className={s.signatureGrid}>
            <section className={s.signature}><h2>Pengesahan Petugas Amil<br/>Kab. Bogor, {date}</h2><div className={`${s.signatureSpace} ${showSignature ? s.signatureWithStamp : ''}`}>{showSignature && <SignatureImage key={income.id} incomeId={income.id}/>}</div><strong>{income.receivingOfficerName || '________________________'}</strong>{!income.receivingOfficerName && <small>Petugas belum dicatat</small>}</section>
            <section className={s.signature}><h2>Penyetor / Wajib {isZakat ? 'Zakat' : 'Dana'}</h2><div className={s.signatureSpace}/><strong>{muzakki.name}</strong></section>
          </div>
        </div>
      </div>
      <footer className={s.footer}>Kepada para muzakki, LAZSIP memberikan bukti setoran zakat sesuai dengan UU No 23 tahun 2011 pasal 23 ayat 1.<br/>Bukti setoran zakat ini dapat digunakan sebagai pengurang penghasilan kena pajak (UU No 23 tahun 2011 pasal 23 ayat 2).<br/>LAZSIP hanya menerima donasi dari sumber yang halal, tidak bertentangan dengan peraturan yang berlaku, dan bukan merupakan pencucian uang.<br/>Harta wajib zakat dimiliki secara sempurna (kepemilikan penuh).</footer>
    </article>
  </main>;
}

