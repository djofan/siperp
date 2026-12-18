import type { AidDashboard, BantuanViewer } from "@/contracts/modules/bantuan";
import type { NavEntry } from "./policy";
import { rolesOf, type RoleViewer } from "./permissions";
import { taskScope } from "./task-scope";

const tasks: Record<string, string[]> = {
  requester: ["perlu-dilengkapi", "draft"],
  call_center: ["perlu-dilengkapi", "draft", "screening", "review-tahap-1", "penugasan-survei", "review-survei-cc", "penugasan-penyalur"],
  verifier: ["perlu-dilengkapi", "draft", "survei", "penyaluran", "santunan"],
  volunteer: ["penyaluran", "santunan"],
  survey_approver: ["review-proposal", "review-tahap-1"],
  approver: ["review-proposal", "review-tahap-1", "review-langsung", "review-tahap-2", "review-ulang"],
  chair: ["review-proposal", "review-tahap-1", "review-langsung", "review-tahap-2", "review-ulang"],
  fund_requester: ["dana-siap", "dana-diajukan"],
  treasurer: ["pencairan", "penyaluran", "gagal-salur", "santunan"],
};
export function isWorkItem(role: string | RoleViewer, item: NavEntry): boolean {
  if(typeof role!=="string")return rolesOf(role).some(value=>isWorkItem(value,item));
  return role === "admin" ? !item.group.includes("Arsip") && item.key!=="monitor-survei" && item.key!=="performa" : (tasks[role] ?? []).includes(item.key);
}
export function queueCount(viewer: BantuanViewer, dashboard: AidDashboard | null, item: NavEntry): number | null {
  if (!dashboard) return null;
  const scope = taskScope(viewer,item.task);
  const counts = item.source==="santunan"?dashboard.santunanTasks:scope ? dashboard.taskCounts?.[scope] : dashboard.byStatus;
  if(!counts||!item.states?.length)return null;
  const values=item.states.map(state=>counts[state]??0);
  return values.every(value=>typeof value==="number"&&Number.isFinite(value)&&value>=0)
    ?values.reduce((sum,value)=>sum+value,0):null;
}
export const taskCopy: Record<string, { title: string; action: string; description: string }> = {
  draft: { title:"Lanjutkan pengajuan yang belum dikirim", action:"Lengkapi draft", description:"Isian tersimpan sebagai draft. Lengkapi data dan foto, lalu kirim untuk diproses." },
  "perlu-dilengkapi": { title:"Lengkapi data yang dikembalikan", action:"Lengkapi data", description:"Baca catatan petugas, perbaiki data yang diminta, lalu kirim ulang." },
  screening: { title:"Review pengajuan dari petugas", action:"Periksa data", description:"Periksa data dan dokumen, lalu teruskan ke Approver atau minta perbaikan kepada pembuatnya." },
  "penugasan-survei": { title:"Pilih petugas survei", action:"Tugaskan petugas", description:"Pengajuan sudah disetujui. Pilih verifikator untuk mengunjungi pemohon." },
  survei: { title:"Isi hasil kunjungan survei", action:"Isi hasil survei", description:"Buka tugas Anda, catat kondisi pemohon, dan unggah foto hasil kunjungan." },
  "review-survei-cc": { title:"Periksa hasil survei Verifikator", action:"Review & koreksi survei", description:"Periksa hasil kunjungan dan data pemohon. Lengkapi atau koreksi sebelum dikirim ke Approver." },
  "penugasan-penyalur": { title:"Pilih petugas penyalur", action:"Tentukan penyalur", description:"Nominal sudah ditetapkan. Pilih siapa yang akan menyerahkan bantuan." },
  "dana-siap": { title:"Ajukan kebutuhan dana", action:"Proses dana", description:"Ajukan dana di web pengajuan dana, lalu catat bahwa dana sudah diajukan di sini." },
  "dana-diajukan": { title:"Catat hasil persetujuan dana", action:"Perbarui hasil", description:"Setelah ada keputusan dari atasan di web dana, tandai disetujui atau ditolak." },
  pencairan: { title:"Catat dana yang sudah ditransfer", action:"Catat pencairan", description:"Lakukan transfer lebih dahulu, lalu catat tanggal, nominal, dan rekening tujuan." },
  penyaluran: { title:"Laporkan penyerahan bantuan", action:"Lengkapi penyerahan", description:"Serahkan bantuan kepada pemohon, lalu isi laporan serta foto penyerahan dan sertifikat." },
  "gagal-salur": { title:"Tindak lanjuti bantuan gagal salur", action:"Tinjau pengembalian", description:"Periksa alasan gagal salur dan catat pengembalian dana yang sudah dilakukan." },
};
export function roleSteps(role: string | RoleViewer): string[] {
  if(typeof role!=="string")return [...new Set(rolesOf(role).flatMap(value=>roleSteps(value)))];
  if (role === "survey_approver") return ["Buka Persetujuan tahap 1 untuk memeriksa pengajuan masuk.", "Setujui untuk survei, tolak, atau minta data dilengkapi. Cukup salah satu penyetuju mengambil keputusan.", "Call Center menugaskan Verifikator setelah disetujui. Nominal tetap diputuskan Approver setelah hasil survei."];
  if (role === "observer") return ["Pantau semua pengajuan dan tahapnya melalui daftar atau menu proses.", "Buka detail untuk membaca data pemohon, hasil survei, dokumen, dan riwayat.", "Tambahkan catatan internal atau pertanyaan untuk tim. Monitoring tidak mengubah data maupun status pengajuan."];
  if (role === "requester") return ["Buat pengajuan dan lengkapi data pemohon.", "Kirim langsung ke Approver untuk persetujuan awal.", "Setelah disetujui, Call Center menugaskan Verifikator. Pantau pengajuan sendiri dan perbaiki data jika diminta."];
  if (role === "volunteer") return ["Buka santunan yang ditugaskan kepada Anda.", "Tunggu dana ditandai sudah ditransfer oleh Bendahara.", "Setelah diserahkan, isi laporan dan unggah dua foto bukti."];
  if (["call_center", "admin"].includes(role)) return ["Buat pengajuan dan isi data pemohon.", "Kirim ke penyetuju; draft belum masuk proses.", "Setelah disetujui, pilih petugas survei atau penyalur."];
  if (role === "verifier") return ["Buka tugas survei yang ditugaskan kepada Anda.", "Isi hasil kunjungan dan lengkapi foto survei.", "Jika ditunjuk menyalurkan, laporkan penyerahan bantuan."];
  if (role === "fund_requester") return ["Buka pengajuan yang siap diajukan dananya.", "Ajukan dana di web dana terpisah, lalu catat di sini.", "Perbarui hasilnya setelah mendapat keputusan atasan."];
  if (role === "treasurer") return ["Buka pengajuan yang dananya telah disetujui.", "Transfer dana, lalu catat pencairannya di sini.", "Pantau penyerahan atau pengembalian dana."];
  return ["Buka pengajuan yang menunggu persetujuan.", "Periksa data pemohon, dokumen, dan hasil survei.", "Setujui, minta perbaikan, atau tolak dengan alasan."];
}
