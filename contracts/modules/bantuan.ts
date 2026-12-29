export interface PhotoLocation { latitude:number; longitude:number; source:"exif"|"device"; accuracy?:number|null }
export const bantuanRoles: Record<string, string> = {
  admin: "Admin", requester: "Petugas Pengajuan", call_center: "Call Center", approver: "Approver", verifier: "Verifikator",
  volunteer: "Penyalur", fund_requester: "Pengaju Dana", treasurer: "Pengirim bantuan / Bendahara", chair: "Ketua Yayasan", observer: "Monitoring", survey_approver: "Penyetuju Survei",
};
export const bantuanActionLabels: Record<string, string> = {
  admin_correct:"Koreksi data oleh admin", revise_amount:"Nominal bantuan dikoreksi",
  other_report:"Laporan penyaluran tambahan",
  prepare_task_reminder: "Pengingat petugas disiapkan Call Center",
  update_mustahiq: "Profil mustahiq diperbarui", sync_mustahiq: "Profil diselaraskan dari review survei",
  create: "Pengajuan dibuat", edit_intake: "Data pengajuan diperbarui", submit: "Pengajuan dikirim",
  screen_pass: "Lolos review Call Center", screen_reject: "Ditolak Call Center", request_data: "Diminta melengkapi data",
  review1_approve: "Disetujui untuk survei", review1_reject: "Ditolak pada review tahap 1",
  review1_reconsider: "Persetujuan tahap 1 ditinjau ulang",
  correct_amount: "Koreksi nominal bantuan / penyerahan",
  assign_survey: "Verifikator ditugaskan", survey_save: "Draft survei disimpan", survey_submit: "Survei dikirim", survey_revise: "Perbaikan survei dibuka oleh verifikator",
  survey_review_withdraw: "Hasil survei dikembalikan ke pemeriksaan Call Center", survey_review_save: "Koreksi survei disimpan Call Center", survey_review_submit: "Hasil survei diteruskan ke Approver", survey_return: "Hasil survei dikembalikan", survey_decline: "Penugasan survei ditolak", survey_location: "Titik alamat survei diperbarui",
  approve: "Nominal bantuan ditetapkan", review_reject: "Pengajuan ditolak", survey_again: "Diminta survei ulang",
  assign_distributor: "Penyalur ditetapkan", fund_submit: "Dana ditandai diajukan", fund_approve: "Dana ditandai disetujui",
  fund_reject: "Dana ditolak, kembali ke penyetuju", disburse: "Pencairan dicatat", handover: "Bantuan selesai diserahkan",
  delivery_fail: "Gagal disalurkan", return_funds: "Dana dikembalikan", reopen: "Pengajuan dibuka kembali",
  cancel: "Pengajuan dibatalkan", comment: "Komentar internal", upload_document: "Dokumen diunggah",
  read_document: "Dokumen dilihat", update_settings: "Pengaturan diperbarui", create_staff: "Anggota ditambahkan", update_staff: "Akses anggota diperbarui",
  delete_staff: "Akses anggota dicabut", switch_role: "Peran aktif diganti", export_summary: "Laporan diekspor",
};
export const bantuanStatuses: Record<string, string> = {
  draft: "Draft", screening: "Review Call Center", needs_data: "Perlu dilengkapi", review1: "Review tahap 1",
  survey_assignment: "Menunggu penugasan verifikator", survey_assigned: "Survei lapangan berlangsung", survey_submitted: "Menunggu keputusan nominal",
  survey_cc_review: "Menunggu pemeriksaan Call Center",
  review2: "Review Approver & penetapan nominal", bypass_review: "Menunggu keputusan langsung", approved: "Menunggu penetapan penyalur",
  fund_ready: "Siap diajukan ke web dana", fund_submitted: "Dana sedang diproses di web dana", fund_approved: "Dana disetujui, siap dicairkan",
  disbursed: "Dana sudah dicairkan ke penyalur", completed: "Bantuan selesai disalurkan", delivery_failed: "Penyaluran bermasalah", returned: "Dana sudah dikembalikan",
  rejected_screening: "Ditolak screening", rejected_t1: "Ditolak tahap 1", rejected_t2: "Ditolak tahap 2",
  rejected_bypass: "Ditolak langsung", cancelled: "Dibatalkan",
};
/** Proposal/custom requests use the same persisted stages without a survey. */
export function bantuanStatusLabel(status:string,intakeType?:string|null):string {
  const proposal:Record<string,string>={screening:"Review tahap 1 · Proposal",review2:"Review Approver · penetapan dana",rejected_screening:"Ditolak tahap 1 · Proposal",rejected_t2:"Ditolak Approver"};
  return (intakeType==="other"?proposal[status]:undefined)??bantuanStatuses[status]??status;
}
export function bantuanActionLabel(action:string,intakeType?:string|null,fallback?:string):string {
  const proposal:Record<string,string>={screen_pass:"Setujui tahap 1 & kirim ke Approver",screen_reject:"Tolak proposal tahap 1",approve:"Setujui proposal & tetapkan dana",review_reject:"Tolak proposal",submit:"Kirim proposal untuk review tahap 1"};
  return (intakeType==="other"?proposal[action]:undefined)??fallback??bantuanActionLabels[action]??action.replaceAll("_"," ");
}
export const documentLabels: Record<string, string> = {
  face: "Foto wajah", ktp: "Foto KTP", kk: "Foto KK", supporting: "Foto pendukung", survey_recipient: "Penerima saat survei", survey_front: "Tampak depan rumah",
  survey_inside: "Ruangan dalam (minimal 2)", survey_environment: "Rumah & lingkungan", survey_other: "Foto survei lainnya",
  sktm: "Foto SKTM", transfer: "Bukti transfer Bendahara", handover: "Foto penyerahan", certificate: "Foto sertifikat",
  handover_supporting: "Foto pendukung penyerahan", education_other: "Bukti tambahan pendidikan", receipt: "Bukti tunai / transfer penerima", return: "Bukti pengembalian dana",
};
export interface BantuanSettings { programs: string[]; regions: string[]; housing: string[]; minimumSurveyPhotos: number; distributionDays: number; surveyReminderDays?: number; closingText: string }
export interface BantuanViewer { id: string; name: string; code?: string; role: string; roles?: string[]; canChooseModules?: boolean; canBypass: boolean; settings: BantuanSettings }
export interface BantuanStaff { id: string; name: string; code?: string; role: string; roles?: string[]; region?: string; active: boolean; email?: string; phone?: string; whatsappEnabled?: boolean; canBypass?: boolean; canManage?: boolean; canEditIdentity?: boolean; protectedAccount?: boolean; sharedAccount?: boolean }
export interface ManualActor { actorId?:string|null; name:string; phone?:string|null; channel:string; date:string; note:string; recordedBy?:string; recordedByName?:string; recordedAt?:string }
export interface AidApplication {
  intakeType?: "new" | "returning" | "other";
  manualVerifierName?:string|null; manualDistributorName?:string|null;
  shortLocation?: string;
  rejectionReason?: string | null;
  surveySubmittedAt?: string | null;
  id: string; number: string; name: string; status: string; program: string; region: string; source: string; createdBy: string; intakeRole?: string | null;
  amount: number | null; verifierId: string | null; distributorId: string | null; distributionType: string | null;
  version: number; createdAt: string; updatedAt: string; disbursedAt: string | null; completedAt: string | null;
}
export interface AidDependent { name:string; relationship:string; gender:string; age:number|""; status:string }
export type AidValues = Record<string, string | number | boolean | null | AidDependent[]>;
export interface AidApplicantHistory { id:string; number:string; program:string; status:string; amount:number|null; createdAt:string; createdByName?:string|null; intakeRole?:string|null; source?:string; disbursedAt?:string|null; completedAt?:string|null; handedOverAt?:string|null; handedOverAmount?:number|null }
export interface AidDetail extends AidApplication {
  manualProcess?:{verifier?:ManualActor;distributor?:ManualActor;last?:ManualActor & {action:string};transferRecipient?:{bank:string;recipientName:string;recipientRelationship:string;account:string;transferDate:string;transferAmount:number}}|null;
  surveyDeadline?:{assignedAt:string;dueAt:string;days:number;overdue:boolean}|null;
  surveyLocation?: { address?: string; latitude?: number; longitude?: number } | null;
  fundingRequest?: { id:string; number:string } | null;
  applicant: AidValues;
  survey: Record<string, unknown> | null; handover: Record<string, unknown> | null;
  bypassReason: string | null; fundReference: string | null; duplicateCount: number;
  duplicateApplications: AidApplicantHistory[];
  documents: { id: string; kind: string; mime: string; created_at: string; used_at?: string | null; caption?: string | null; location?:PhotoLocation|null }[];
  events: { previousAmount?:number|null; amount?:number|null; manual?:ManualActor|null; id: string; action: string; from_status: string | null; to_status: string; actor_role: string; actorName: string | null; reason: string | null; created_at: string }[];
}
export interface AidPage { data: AidApplication[]; current_page: number; last_page: number; total: number; per_page?:number; filterOptions?:{programs:string[];regions:string[]}; summary?:Pick<AidDashboard,"total"|"byStatus"|"approvedAmount"|"disbursedAmount"|"completedAmount"|"overdue">|null }
export interface AidDashboard {
  santunanTasks?: Record<string,number>;
  personal?:{created:number;surveyed:number;distributed:number;distributedAmount:number};
  taskCounts?: { stage_one_review?: Record<string,number>; proposal_review?: Record<string,number>; survey: Record<string, number>; distribution: Record<string, number> };
  total: number; byStatus: Record<string, number>; byProgram: Record<string, number>; bySource: Record<string, number>;
  approvedAmount: number; disbursedAmount: number; completedAmount: number; overdue: number;
  tickets: { distributor_id: string | null; distribution_type: string; total: number; amount: number }[];
}
export interface AidNotification { id: string; application_id: string | null; message: string; read_at: string | null; created_at: string }
export const santunanCategoryLabels = { widow: "Janda dhuafa", orphan: "Anak yatim", foster_child: "Anak asuh", tahfidz: "Lembaga Tahfidz", education: "Pendidikan", general: "Umum" };
export type SantunanCategory = keyof typeof santunanCategoryLabels;
export interface SantunanRecord {
  id: string; number: string; frequency: "routine"|"non_routine"; category: SantunanCategory;
  period: string; recipientName: string; volunteerId: string; companionId?: string | null; amount: number;
  transferStatus: "pending"|"transferred"; distributionStatus: "process"|"completed";
  transferredAt: string|null; completedAt: string|null; version: number;
  report: { distributionDate:string; location:string; recipient:string; description:string }|null;
  documents: { id:string; kind:"aid_paper"|"recipient_photo"|"transfer_receipt"; mime?:string; created_at:string; location?:PhotoLocation|null }[];
}
