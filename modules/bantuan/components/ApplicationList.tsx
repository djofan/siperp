"use client";
import { formatNumericText } from "@/lib/number-format";


import Link from "./WorkspaceNavigation";
import { usePathname } from "next/navigation";
import { ArrowRight, CalendarDays, UserRound, Wallet, MapPin, Eye, FileCheck2 } from "lucide-react";
import type { AidApplication, AidPage, BantuanStaff, BantuanViewer } from "@/contracts/modules/bantuan";
import { day, money } from "../api/client";
import { hasAnyRole } from "../permissions";
import { nextStep } from "../policy";
import { sourceLabels } from "../list-filters";
import { Badge } from "./ui";
import { BulkReminder } from "./BulkReminder";
import { ApplicationReminder } from "./ApplicationReminder";
import { PageSizeControl } from "./PageSizeControl";
import s from "./ApplicationList.module.css";
import shared from "./Workspace.module.css";

export type ApplicationListProps={viewer:BantuanViewer;page:AidPage;staff:BantuanStaff[];view:"cards"|"table";refreshing:boolean;number:number;onPageChange:(page:number)=>void;perPage:string;onPerPageChange:(value:string)=>void;selection?:{ids:Record<string,boolean>;onChange:(id:string,checked:boolean)=>void;limit?:number}};
function SurveySubmission({row}:{row:AidApplication}) {
  if(row.status!=="survey_cc_review")return null;
  const date=row.surveySubmittedAt?new Date(row.surveySubmittedAt):null;
  const valid=date&&!Number.isNaN(date.getTime());
  return <span className={s.surveySubmission}><CalendarDays size={13}/><span>Hasil survei dikirim{valid?<time dateTime={row.surveySubmittedAt!}>{new Intl.DateTimeFormat("id-ID",{timeZone:"Asia/Jakarta",day:"numeric",month:"short",year:"numeric",hour:"2-digit",minute:"2-digit",hourCycle:"h23"}).format(date)} WIB</time>:<span>Waktu belum tercatat</span>}</span></span>;
}
export function ApplicationList({viewer,page,staff,view,refreshing,number,onPageChange,perPage,onPerPageChange,selection}:ApplicationListProps){
  const origin=usePathname().replace(/^\/admin\/bantuan\/?/,"");
  const detailHref=(id:string)=>`/admin/bantuan/pengajuan/${id}?from=${encodeURIComponent(origin)}`;
  const canHandover=(row:AidApplication)=>row.status==="disbursed"&&(hasAnyRole(viewer,["admin"])||(hasAnyRole(viewer,["verifier"])&&row.distributionType==="verifier"&&row.distributorId===viewer.id)||(hasAnyRole(viewer,["treasurer"])&&row.distributionType==="direct"));
  const names=Object.fromEntries(staff.map(person=>[person.id,person.name]));
  const person=(id:string|null)=>id?names[id]??"Petugas tidak tersedia":"Belum ditugaskan";
  const location=(row:AidApplication)=>row.shortLocation?.trim()||row.region?.trim()||"Lokasi belum diisi";
  const creator=(row:AidApplication)=>row.createdBy===viewer.id?viewer.name:names[row.createdBy]??"Akun tidak tersedia";
  const distributor=(row:AidApplication)=>row.manualDistributorName??(row.distributionType==="direct"?"Bendahara langsung":person(row.distributorId));
  const selectedCount=selection?Object.values(selection.ids).filter(Boolean).length:0;
  const checkbox=(row:AidApplication)=>selection&&row.status==="fund_approved"?<input className={s.selectionCheck} type="checkbox" aria-label={`Pilih pencairan ${row.name}, ${row.number}`} checked={!!selection.ids[row.id]} disabled={refreshing||(!selection.ids[row.id]&&!!selection.limit&&selectedCount>=selection.limit)} onChange={event=>selection.onChange(row.id,event.target.checked)}/>:null;
  const first=(page.current_page-1)*(page.per_page??Number(perPage))+1;
  return <div aria-busy={refreshing}>
    <BulkReminder rows={page.data} viewer={viewer} refreshing={refreshing}/>
    {view==="cards"?<div className={s.grid}>{page.data.map(row=>{const step=nextStep(row.status,row.source);return <article className={s.application} key={row.id}>
      <div className={s.cardTop}><Badge status={row.status} intakeType={row.intakeType}/>{checkbox(row)}</div>
      <div className={s.identity}><p>{row.number}</p><SurveySubmission row={row}/><h3><Link href={detailHref(row.id)}>{row.name}</Link></h3><span>{row.program}</span></div>
      <div className={s.amount}><span><Wallet size={15}/>Nominal bantuan</span><strong>{row.amount!==null?money(row.amount):"Belum ditetapkan"}</strong></div>
      <dl className={s.information}><div className={s.region}><dt><UserRound size={13}/>Dibuat oleh</dt><dd>{creator(row)}</dd></div><div><dt><UserRound size={13}/>Verifikator</dt><dd>{row.manualVerifierName??person(row.verifierId)}</dd></div><div><dt><UserRound size={13}/>Penyalur</dt><dd>{distributor(row)}</dd></div><div><dt><CalendarDays size={13}/>Tanggal pengajuan</dt><dd>{day(row.createdAt)}</dd></div>{row.status==="completed"&&<div><dt><CalendarDays size={13}/>Tanggal penyerahan</dt><dd>{row.completedAt?day(row.completedAt):"Belum tercatat"}</dd></div>}<div><dt>Sumber pengajuan</dt><dd>{sourceLabels[row.source]??row.source}</dd></div><div className={s.region}><dt><MapPin size={13}/>Lokasi pemohon</dt><dd className={s.cardLocation} title={location(row)}>{location(row)}</dd></div></dl>
      {row.status.startsWith("rejected")&&<div className={s.rejection}><strong>Alasan ditolak</strong><p>{row.rejectionReason?.trim()||"Alasan penolakan belum dicatat."}</p></div>}
      <div className={s.next}><span>{step.owner}</span><p>{step.title}</p></div>
      <div className={s.cardActions}>{row.status==="completed"&&<Link className={`${s.open} ${s.primaryAction}`} href={`${detailHref(row.id)}&action=report`}>Lihat laporan penyerahan<ArrowRight size={16}/></Link>}{canHandover(row)?<><Link className={s.open} href={`${detailHref(row.id)}&action=certificate`}>Generate sertifikat<ArrowRight size={16}/></Link><Link className={`${s.open} ${s.primaryAction}`} href={`${detailHref(row.id)}&action=handover`}>Laporkan penyerahan<ArrowRight size={16}/></Link></>: <Link className={s.open} href={detailHref(row.id)} aria-label={`Buka pengajuan ${row.name}, ${row.number}`}>Buka pengajuan<ArrowRight size={16}/></Link>}</div>
      <ApplicationReminder row={row} viewer={viewer}/>
    </article>;})}</div>:<div className={`${shared.tableWrap} ${s.tableScroll}`} role="region" aria-label="Daftar pengajuan, geser ke samping untuk melihat semua kolom" tabIndex={0}><table className={`${shared.table} ${s.applicationTable}`}><caption className={s.tableHint}>Geser tabel ke samping untuk melihat semua kolom.</caption><colgroup><col className={s.applicantColumn}/>{Array.from({length:6},(_,index)=><col key={index} className={s.dataColumn}/>)}<col className={s.actionColumn}/></colgroup><thead><tr><th>Pemohon</th><th>Dibuat oleh</th><th>Program / sumber</th><th>Status</th><th>Nominal bantuan</th><th>Verifikator / penyalur</th><th>Tanggal</th><th className={`${shared.stickyAction} ${s.actionCell}`}>Aksi</th></tr></thead><tbody>{page.data.map(row=><tr key={row.id}><td><div className={s.selectableIdentity}>{checkbox(row)}<Link className={shared.applicantLink} href={detailHref(row.id)}><strong>{row.name}</strong></Link></div><small>{row.number}</small><SurveySubmission row={row}/><span className={s.tableLocation} title={location(row)}><MapPin size={12}/><span>{location(row)}</span></span></td><td title={creator(row)}>{creator(row)}</td><td title={row.program}>{row.program}<small>{sourceLabels[row.source]??row.source}</small></td><td><Badge status={row.status} intakeType={row.intakeType}/></td><td>{row.amount!==null?money(row.amount):<span className={shared.tiny}>Belum ditetapkan</span>}</td><td title={`${row.manualVerifierName??person(row.verifierId)} · Penyalur: ${distributor(row)}`}>{row.manualVerifierName??person(row.verifierId)}<small>Penyalur: {distributor(row)}</small></td><td>{row.status==="completed"?<><span title="Tanggal penyerahan bantuan">{row.completedAt?day(row.completedAt):"Belum tercatat"}</span><small>Penyerahan bantuan</small><small>Diajukan: {day(row.createdAt)}</small></>:day(row.createdAt)}</td><td className={`${shared.stickyAction} ${s.actionCell}`}><div className={s.tableActions}><Link className={`${shared.detailButton} ${s.tableDetailButton}`} aria-label={`${row.status==="completed"?"Lihat laporan penyerahan":"Buka pengajuan"} ${row.name}, ${row.number}`} title={row.status==="completed"?"Lihat laporan penyerahan":"Buka pengajuan"} href={row.status==="completed"?`${detailHref(row.id)}&action=report`:detailHref(row.id)}><span>{row.status==="completed"?"Lihat laporan penyerahan":"Buka pengajuan"}</span><ArrowRight className={s.desktopActionIcon} size={14}/>{row.status==="completed"?<FileCheck2 className={s.mobileActionIcon} size={17}/>:<Eye className={s.mobileActionIcon} size={17}/>}</Link><ApplicationReminder row={row} viewer={viewer}/></div></td></tr>)}</tbody></table></div>}
    <div className={s.pagination}><div><strong>Menampilkan {formatNumericText(first)}–{formatNumericText(first+page.data.length-1)} dari {formatNumericText(page.total)} pengajuan</strong><span>Halaman {formatNumericText(page.current_page)} dari {formatNumericText(page.last_page)}</span></div><div className={s.pageControls}><PageSizeControl key={perPage} value={perPage} disabled={refreshing} onChange={onPerPageChange}/><button type="button" disabled={refreshing||number<=1} onClick={()=>onPageChange(number-1)}>← Sebelumnya</button><button type="button" disabled={refreshing||number>=page.last_page} onClick={()=>onPageChange(number+1)}>Berikutnya →</button></div></div>
  </div>;
}
