"use client";

import {useId, useRef, useState, type FormEvent} from 'react';
import {PencilLine} from 'lucide-react';
import {RupiahNumberInput} from '@/components/ui/RupiahNumberInput';
import type {AidDetail, BantuanViewer} from '@/contracts/modules/bantuan';
import {hasAnyRole} from '../permissions';
import {money, request} from '../api/client';
import s from './Workspace.module.css';

export function AmountCorrection({row,viewer,reload}:{row:AidDetail;viewer:BantuanViewer;reload:()=>void}){
 const id=useId(),lock=useRef(false);
 const [open,setOpen]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState(''),[success,setSuccess]=useState('');
 if(!hasAnyRole(viewer,['admin','call_center'])||!['approved','fund_ready','fund_submitted','fund_approved','disbursed','completed','delivery_failed','returned'].includes(row.status))return null;
 async function save(event:FormEvent<HTMLFormElement>){
  event.preventDefault();if(lock.current)return;lock.current=true;setBusy(true);setError('');setSuccess('');
  const form=new FormData(event.currentTarget);
  try{
   await request(`applications/${row.id}/actions/correct_amount`,{method:'POST',body:JSON.stringify({version:row.version,amount:Number(form.get('amount')),...(row.handover?{handoverAmount:Number(form.get('handoverAmount'))}:{}),reason:form.get('reason'),confirmation:form.get('confirmation')})});
   setOpen(false);setSuccess('Koreksi nominal berhasil disimpan dan dicatat di riwayat.');reload();
  }catch(cause){setError(cause instanceof Error?cause.message:'Koreksi nominal belum tersimpan. Coba lagi.');}
  finally{lock.current=false;setBusy(false);}
 }
 return <section className={s.card} aria-label="Koreksi nominal bantuan">
  <div className={s.cardHeader}><div><h2>Koreksi nominal bantuan</h2><p>Perbaiki salah input, termasuk pengajuan yang sudah selesai.</p></div><button type="button" disabled={busy||!!row.fundingRequest} className={`${s.button} ${s.secondary}`} aria-expanded={open} aria-controls={id} onClick={()=>{setOpen(value=>!value);setSuccess('');}}><PencilLine size={16}/>{open?'Tutup':'Koreksi nominal'}</button></div>
  {row.fundingRequest&&<p className={s.notice}>Nominal masih terikat kartu dana {row.fundingRequest.number}. Selesaikan keputusan kartu dana sebelum melakukan koreksi.</p>}
  {success&&<p role="status" className={s.notice}>{success}</p>}
  {open&&<form id={id} className={s.cardBody} onSubmit={save}>
   <p className={s.notice}>Isi nominal rupiah utuh: 2,5 juta ditulis <strong>2.500.000</strong>. Nominal pada card dan laporan penyerahan diperiksa terpisah agar selisih yang memang benar tidak ikut terhapus. Status pengajuan tetap sama.</p>
   <fieldset disabled={busy}>
    <div className={s.formGrid}>
     <label className={s.field}><span>Nominal bantuan pada card (Rp) <em>*</em></span><RupiahNumberInput className={s.input} name="amount" required min={1} max={9000000000000} defaultValue={row.amount??''}/><small>Sebelumnya: {money(row.amount)}</small></label>
     {row.handover&&<label className={s.field}><span>Nominal diserahkan pada laporan (Rp) <em>*</em></span><RupiahNumberInput className={s.input} name="handoverAmount" required min={1} max={9000000000000} defaultValue={String(row.handover.amount??row.amount??'')}/><small>Sebelumnya: {money(Number(row.handover.amount)||null)}</small></label>}
    </div>
    <label className={s.field}><span>Alasan koreksi <em>*</em></span><textarea className={s.input} name="reason" required minLength={10} maxLength={5000} placeholder="Jelaskan angka yang salah dan nominal sebenarnya sesuai bukti."/></label>
    <label className={s.field}><span>Ketik {row.number} untuk konfirmasi <em>*</em></span><input className={s.input} name="confirmation" required autoComplete="off"/></label>
    <p className={s.tiny}>Nominal lama, nominal baru, alasan, petugas dan waktu koreksi masuk riwayat. Catatan transfer Bendahara dan kartu dana lama tetap menjadi riwayat transaksi; tindakan ini tidak memindahkan uang.</p>
    {error&&<p role="alert" className={s.error}>{error}</p>}
    <div className={s.actions} style={{marginTop:16}}><button disabled={busy} className={s.button}>{busy?'Menyimpan…':'Simpan koreksi nominal'}</button><button type="button" disabled={busy} className={`${s.button} ${s.secondary}`} onClick={()=>setOpen(false)}>Batal</button></div>
   </fieldset>
  </form>}
 </section>;
}
