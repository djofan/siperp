"use client";

import { useEffect, useId, useRef, useState } from "react";
import { Check, Download, FileText, ImagePlus, LoaderCircle, LockKeyhole, Paperclip, ShieldCheck, Trash2, UploadCloud, X } from "lucide-react";
import type { LazsipContributor } from "@/contracts/modules/lazsipContributors";

export type ContributorUpload = { id: string; kind: string; file: File };
const groups = [
  { kind: "ktp", title: "Identitas / KTP", description: "Foto atau salinan identitas kontributor.", icon: ShieldCheck },
  { kind: "sk", title: "Surat keputusan (SK)", description: "Surat pengangkatan atau penugasan, jika ada.", icon: FileText },
  { kind: "supporting", title: "Dokumen pendukung", description: "Foto dan berkas tambahan yang diperlukan.", icon: Paperclip },
  { kind: "payout", title: "Bukti transfer bagian", description: "Bukti pembayaran bagian kontributor, jika tersedia.", icon: Download },
];
const sizeLabel = (size: number) => size < 1024 * 1024 ? `${Math.max(1, Math.round(size / 1024))} KB` : `${(size / (1024 * 1024)).toLocaleString("id-ID", { maximumFractionDigits: 1 })} MB`;

function FilePreview({ file }: { file: File }) {
  const image = useRef<HTMLImageElement>(null);
  const isImage = /^image\/(jpeg|png|webp|gif|avif|bmp)$/.test(file.type);
  useEffect(() => {
    // SVG and other documents stay as file icons; never execute uploaded content.
    if (!isImage || !image.current) return;
    const objectUrl = URL.createObjectURL(file);
    image.current.src = objectUrl;
    return () => URL.revokeObjectURL(objectUrl);
  }, [file, isImage]);
  return isImage
    // Local object URL is created and released by this component.
    // eslint-disable-next-line @next/next/no-img-element
    ? <img ref={image} alt={`Pratinjau ${file.name}`} className="h-14 w-14 shrink-0 rounded-xl object-cover" />
    : <span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-lazsip-primary-500/10 text-lazsip-primary-500"><FileText size={23} aria-hidden="true" /></span>;
}

export function ContributorDocuments({ files, onFilesChange, contributor, busy, onRemove, onError }: {
  files: ContributorUpload[];
  onFilesChange: (files: ContributorUpload[]) => void;
  contributor?: LazsipContributor;
  busy: boolean;
  onRemove: (id: string) => Promise<void>;
  onError: (message: string) => void;
}) {
  const id = useId();
  const [dragging, setDragging] = useState<string | null>(null);
  const count = files.length + (contributor?.documents?.length ?? 0);
  function select(kind: string, selected: File[]) {
    if (busy || !selected.length) return;
    const oversized = selected.filter(file => file.size > 10 * 1024 * 1024);
    if (oversized.length) {
      onError(`Berkas “${oversized[0].name}” berukuran ${sizeLabel(oversized[0].size)}. Maksimal 10 MB per berkas. Pilih ulang berkas yang lebih kecil.`);
      return;
    }
    onError("");
    onFilesChange([...files, ...selected.map(file => ({ id: crypto.randomUUID(), kind, file }))]);
  }
  return <>
    <div className="flex flex-wrap items-start justify-between gap-3">
      <div><h2 className="font-bold text-foreground">Dokumen kontributor</h2><p className="mt-1 max-w-2xl text-xs leading-6 text-foreground/60">Semua foto dan dokumen opsional. Akun tetap bisa dibuat tanpa lampiran.</p></div>
      <span className="inline-flex items-center gap-1.5 rounded-full bg-foreground/5 px-3 py-1.5 text-xs text-foreground/65"><LockKeyhole size={13} aria-hidden="true" />Akses privat</span>
    </div>
    <div className="mt-5 grid gap-4 lg:grid-cols-2">
      {groups.map(({ kind, title, description, icon: Icon }) => {
        const queued = files.filter(file => file.kind === kind);
        const saved = contributor?.documents?.filter(file => file.kind === kind) ?? [];
        return <section key={kind} className="min-w-0 rounded-2xl bg-foreground/[0.035] p-4 sm:p-5" aria-label={title}>
          <div className="flex items-start gap-3"><span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-lazsip-primary-500/10 text-lazsip-primary-500"><Icon size={20} aria-hidden="true" /></span><div className="min-w-0 flex-1"><h3 className="text-sm font-semibold text-foreground">{title}</h3><p className="mt-1 text-xs leading-5 text-foreground/55">{description}</p></div><span className="rounded-full bg-foreground/5 px-2 py-1 text-[10px] text-foreground/55">Opsional</span></div>
          <div className={`relative mt-4 rounded-xl border border-dashed transition-colors ${dragging === kind ? "border-lazsip-primary-500 bg-lazsip-primary-500/10" : "border-foreground/15 bg-surface/50 hover:border-lazsip-primary-500/50 hover:bg-lazsip-primary-500/5"} ${busy ? "opacity-50" : ""}`}
            onDragOver={event => { event.preventDefault(); if (!busy) setDragging(kind); }}
            onDragLeave={event => { if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setDragging(null); }}
            onDrop={event => { event.preventDefault(); setDragging(null); select(kind, Array.from(event.dataTransfer.files)); }}>
            <input id={`${id}-${kind}`} type="file" multiple disabled={busy} aria-label={`Pilih foto atau berkas ${title}`} className="peer sr-only" onChange={event => { select(kind, Array.from(event.target.files ?? [])); event.target.value = ""; }} />
            <label htmlFor={`${id}-${kind}`} className={`flex min-h-32 flex-col items-center justify-center gap-2 rounded-xl px-4 py-5 text-center peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-lazsip-primary-500 ${busy ? "cursor-wait" : "cursor-pointer"}`}>
              <UploadCloud size={25} className="text-lazsip-primary-500" aria-hidden="true" /><span className="text-xs font-semibold text-foreground">Pilih foto atau dokumen</span><span className="text-[11px] leading-5 text-foreground/50">atau seret berkas ke sini · bisa beberapa sekaligus</span>
            </label>
          </div>
          {(queued.length > 0 || saved.length > 0) && <ul className="mt-3 space-y-2" aria-label={`Lampiran ${title}`}>
            {queued.map(upload => <li key={upload.id} className="flex min-w-0 items-center gap-3 rounded-xl bg-surface p-2.5"><FilePreview file={upload.file} /><div className="min-w-0 flex-1"><p className="truncate text-xs font-medium text-foreground" title={upload.file.name}>{upload.file.name}</p><p className="mt-1 text-[11px] text-foreground/50">{sizeLabel(upload.file.size)}</p><span className="mt-1 inline-block text-[10px] text-amber-600 dark:text-amber-300">Menunggu disimpan</span></div><button type="button" disabled={busy} aria-label={`Batalkan ${upload.file.name}`} title="Batalkan lampiran" onClick={() => onFilesChange(files.filter(file => file.id !== upload.id))} className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-foreground/45 transition-colors hover:bg-red-500/10 hover:text-red-500 focus-visible:outline-2 focus-visible:outline-lazsip-primary-500 disabled:opacity-40"><X size={16} /></button></li>)}
            {saved.map(document => <li key={document.id} className="flex min-w-0 items-center gap-3 rounded-xl bg-surface p-2.5"><span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-foreground/5 text-foreground/50"><FileText size={23} aria-hidden="true" /></span><div className="min-w-0 flex-1"><a href={`/api/lazsip/contributors/${contributor!.id}/documents/${document.id}`} target="_blank" rel="noopener noreferrer" className="block truncate text-xs font-medium text-foreground underline-offset-4 hover:underline" title={document.name}>{document.name}</a><p className="mt-1 text-[11px] text-foreground/50">{sizeLabel(document.size)}</p><span className="mt-1 inline-flex items-center gap-1 text-[10px] text-emerald-600 dark:text-emerald-300"><Check size={11} />Tersimpan</span></div><a href={`/api/lazsip/contributors/${contributor!.id}/documents/${document.id}`} aria-label={`Unduh ${document.name}`} title="Unduh berkas" className="rounded-lg p-2 text-foreground/50 hover:bg-foreground/5"><Download size={16} /></a><button type="button" disabled={busy} aria-label={`Hapus ${document.name}`} title="Hapus berkas" onClick={() => void onRemove(document.id)} className="rounded-lg p-2 text-foreground/45 hover:bg-red-500/10 hover:text-red-500 disabled:opacity-40">{busy ? <LoaderCircle size={16} className="animate-spin" /> : <Trash2 size={16} />}</button></li>)}
          </ul>}
        </section>;
      })}
    </div>
    <div className="mt-4 flex items-start gap-2 text-xs leading-6 text-foreground/50"><ImagePlus size={16} className="mt-1 shrink-0" aria-hidden="true" /><p>Maksimal 10 MB per berkas, berbagai format foto dan dokumen. {count > 0 ? `${count} lampiran dipilih atau tersimpan. ` : ""}Lampiran baru diunggah saat Anda menyimpan. Untuk mengganti berkas, hapus atau batalkan lampiran lama, lalu pilih berkas baru.</p></div>
  </>;
}
