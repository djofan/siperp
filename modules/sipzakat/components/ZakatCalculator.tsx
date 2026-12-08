'use client';

import { useEffect, useRef, useState, type FormEvent } from 'react';
import { ArrowRight, Calculator, CheckCheck, Info, RotateCcw } from 'lucide-react';
import type { ZakatCalculation, ZakatType } from '@/contracts/modules/sipzakat';
import { parseIntegerInput } from '@/lib/number-format';
import { request } from '../api/client';
import s from '../workspace.module.css';

const types: {id: ZakatType; label: string; description: string}[] = [
  {id: 'maal', label: 'Zakat mal', description: 'Harta bersih yang telah dimiliki selama satu haul.'},
  {id: 'income', label: 'Zakat penghasilan', description: 'Gaji, honorarium, dan penghasilan halal lainnya.'},
  {id: 'fitrah', label: 'Zakat fitrah', description: 'Hitung pembayaran uang sesuai nilai per jiwa yang berlaku.'},
];
const initial = {type: 'maal' as ZakatType, wealth: '', dueDebt: '', income: '', additionalIncome: '', goldPricePerGram: '', period: 'monthly', people: '1', fitrahPerPerson: '', haulCompleted: false};
const money = (value: string) => `Rp ${BigInt(value || '0').toLocaleString('id-ID')}`;

function RupiahField({label, value, required, hint, onChange}: {label: string; value: string; required: boolean; hint?: string; onChange: (value: string) => void}) {
  return <label>{label}{required ? ' *' : ''}<div className={s.rupiahInput}><span>Rp</span><input required={required} inputMode="numeric" maxLength={18} value={value ? BigInt(value).toLocaleString('id-ID') : ''} placeholder="0" onChange={e => {const raw = parseIntegerInput(e.target.value, false); if (raw !== null && !raw.startsWith('-')) onChange(raw);}} onPaste={e => {e.preventDefault(); const raw = parseIntegerInput(e.clipboardData.getData('text')); if (raw !== null && !raw.startsWith('-')) onChange(raw);}}/></div>{hint && <small>{hint}</small>}</label>;
}

export default function ZakatCalculator({canWrite, onUse}: {canWrite: boolean; onUse: (result: ZakatCalculation) => void}) {
  const [input, setInput] = useState(initial);
  const [result, setResult] = useState<ZakatCalculation | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const controller = useRef<AbortController | null>(null);
  useEffect(() => () => controller.current?.abort(), []);

  function update<K extends keyof typeof initial>(key: K, value: (typeof initial)[K]) {
    controller.current?.abort();
    setBusy(false); setResult(null); setError('');
    setInput(current => ({...current, [key]: value}));
  }
  function reset() { controller.current?.abort(); setInput(initial); setResult(null); setError(''); setBusy(false); }
  async function calculate(event: FormEvent) {
    event.preventDefault();
    controller.current?.abort();
    const abort = new AbortController(); controller.current = abort;
    setBusy(true); setError(''); setResult(null);
    const payload = input.type === 'fitrah'
      ? {type: input.type, people: Number(input.people), fitrahPerPerson: input.fitrahPerPerson}
      : input.type === 'income'
        ? {type: input.type, income: input.income, additionalIncome: input.additionalIncome || '0', period: input.period, goldPricePerGram: input.goldPricePerGram}
        : {type: input.type, wealth: input.wealth, dueDebt: input.dueDebt || '0', haulCompleted: input.haulCompleted, goldPricePerGram: input.goldPricePerGram};
    try {
      const data = await request<ZakatCalculation>('calculations', {method: 'POST', signal: abort.signal, body: JSON.stringify(payload)});
      if (!abort.signal.aborted) setResult(data);
    } catch (e) { if (!abort.signal.aborted) setError(e instanceof Error ? e.message : 'Perhitungan belum tersedia. Coba kembali.'); }
    finally { if (!abort.signal.aborted) setBusy(false); }
  }


  return <div className={s.calculatorLayout}>
    <section className={s.card}>
      <div className={s.sectionHeading}><div><h2>Hitung estimasi zakat</h2><p>Pilih jenis zakat, lalu lengkapi dasar perhitungannya.</p></div><Calculator size={22}/></div>
      <form onSubmit={calculate}>
        <fieldset className={s.calculatorForm}>
          <legend className={s.srOnly}>Jenis dan dasar perhitungan zakat</legend>
          <label>Jenis zakat<select value={input.type} onChange={e => update('type', e.target.value as ZakatType)}>{types.map(type => <option key={type.id} value={type.id}>{type.label}</option>)}</select><small>{types.find(type => type.id === input.type)?.description}</small></label>
          {input.type === 'maal' && <>
            <RupiahField label="Total harta yang dikenai zakat" required value={input.wealth} onChange={value => update('wealth', value)} hint="Contoh: uang, tabungan, dan nilai emas. Masukkan setiap aset satu kali."/>
            <RupiahField label="Utang jatuh tempo" required={false} value={input.dueDebt} onChange={value => update('dueDebt', value)} hint="Kewajiban yang sudah jatuh tempo dan mengurangi harta yang dihitung."/>
          </>}
          {input.type === 'income' && <>
            <label>Periode penghasilan<select value={input.period} onChange={e => update('period', e.target.value)}><option value="monthly">Bulanan</option><option value="yearly">Tahunan</option></select></label>
            <RupiahField label={`Penghasilan utama per ${input.period === 'monthly' ? 'bulan' : 'tahun'}`} required value={input.income} onChange={value => update('income', value)}/>
            <RupiahField label="Penghasilan tambahan" required={false} value={input.additionalIncome} onChange={value => update('additionalIncome', value)} hint="Gunakan periode yang sama dengan penghasilan utama."/>
          </>}
          {input.type !== 'fitrah' && <RupiahField label="Harga emas acuan per gram" required value={input.goldPricePerGram} onChange={value => update('goldPricePerGram', value)} hint="Isi harga acuan yang digunakan lembaga saat menghitung. Harga ini tidak diperbarui otomatis."/>}
          {input.type === 'maal' && <label className={s.checkLabel}><input type="checkbox" checked={input.haulCompleted} onChange={e => update('haulCompleted', e.target.checked)}/><span>Harta sudah mencapai satu haul<small>Satu tahun kepemilikan menurut ketentuan zakat mal.</small></span></label>}
          {input.type === 'fitrah' && <>
            <label>Jumlah jiwa *<input required type="number" min="1" max="10000" step="1" value={input.people} onChange={e => update('people', e.target.value)}/></label>
            <RupiahField label="Nilai zakat fitrah per jiwa" required value={input.fitrahPerPerson} onChange={value => update('fitrahPerPerson', value)} hint="Gunakan nilai uang yang ditetapkan lembaga atau wilayah setempat untuk tahun berjalan."/>
          </>}
        </fieldset>
        {error && <p className={s.error} role="alert">{error}</p>}
        <div className={s.calculatorActions}><button className={s.primary} type="submit" disabled={busy}><Calculator size={17}/>{busy ? 'Menghitung…' : 'Hitung zakat'}</button><button type="button" onClick={reset}><RotateCcw size={15}/> Reset</button></div>
      </form>
    </section>
    <aside className={s.calculatorAside}>
      <section className={`${s.card} ${s.calculatorResult}`} aria-live="polite" aria-busy={busy}>
        <p className={s.eyebrow}>HASIL PERHITUNGAN</p>
        {result ? <>
          <span className={s.resultLabel}>{types.find(type => type.id === result.type)?.label}{result.type === 'income' ? ` · ${result.period === 'monthly' ? 'bulanan' : 'tahunan'}` : ''}</span>
          <strong className={s.resultAmount}>{money(result.amount)}</strong>
          <p>{result.reason === 'below_nisab' ? 'Nilai yang dihitung belum mencapai nisab.' : result.reason === 'haul_pending' ? 'Nilai harta mencapai nisab, tetapi satu haul belum terpenuhi.' : 'Estimasi berdasarkan isian dan ketentuan yang dipilih.'}</p>
          <dl className={s.calculationBreakdown}>
            <div><dt>{result.type === 'fitrah' ? 'Nilai per jiwa' : result.type === 'maal' ? 'Harta bersih' : 'Total penghasilan'}</dt><dd>{money(result.baseAmount)}</dd></div>
            {result.nisabPeriod && <div><dt>Nisab {result.period === 'monthly' ? 'per bulan' : 'per tahun'}</dt><dd>{money(result.nisabPeriod)}</dd></div>}
            {result.ratePercent && <div><dt>Kadar zakat</dt><dd>2,5%</dd></div>}
            {result.type === 'fitrah' && <div><dt>Jumlah jiwa</dt><dd>{input.people}</dd></div>}
          </dl>
          {canWrite && result.eligible && BigInt(result.amount) > BigInt(0) && <button type="button" className={s.primary} onClick={() => onUse(result)}>Gunakan untuk penerimaan<ArrowRight size={16}/></button>}
          <p className={s.resultHint}>Perhitungan belum membuat transaksi atau menandai pembayaran lunas.</p>
        </> : <div className={s.calculatorPlaceholder}><span className={s.emptyIcon}><Calculator size={26}/></span><h3>Hasil akan muncul di sini</h3><p>Lengkapi isian, lalu tekan Hitung zakat.</p></div>}
      </section>
      <section className={`${s.card} ${s.calculatorGuide}`}><h2><Info size={17}/> Dasar perhitungan</h2><ul>
        <li>Mal: harta bersih mencapai nisab setara 85 gram emas dan telah satu haul; kadar 2,5%.</li>
        <li>Penghasilan: nisab tahunan setara 85 gram emas, atau dibagi 12 untuk bulanan; kadar 2,5% dari total penghasilan.</li>
        <li>Fitrah: jumlah jiwa × nilai uang per jiwa yang Anda masukkan.</li>
      </ul><p><CheckCheck size={14}/> Hasil dibulatkan ke atas ke rupiah utuh. Perhitungan tidak menyimpan rincian harta.</p><a href="https://baznas.go.id/kalkulatorzakat" target="_blank" rel="noopener noreferrer">Panduan kalkulator BAZNAS ↗</a></section>
    </aside>
  </div>;
}
