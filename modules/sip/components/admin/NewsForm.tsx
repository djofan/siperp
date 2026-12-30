"use client";

import { describeApiProblem } from "@/lib/api-problem";

import type { SipDocumentationPhoto } from "@/contracts/modules/sip";
import { DocumentationEditor, useDocumentationEditor } from "./SipDocumentationEditor";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { SipImageUploadField } from "@/modules/sip/components/admin/SipImageUploadField";
import { SipToggle } from "@/modules/sip/components/admin/SipToggle";
import { SipLoadingButton } from "@/modules/sip/components/admin/SipLoadingButton";
import { panelClasses } from "@/components/ui/panel";

interface NewsFormValues {
  newsDate: string;
  documentationPhotos: SipDocumentationPhoto[];
  title: string;
  content: string;
  image: string;
  isPinned: boolean;
  status: string;
  division?: string | null;
}

export function NewsForm({
  newsId,
  initialValues,
  division,
}: {
  newsId?: string;
  initialValues?: Partial<NewsFormValues>;
  division?: "lazsip" | "sarsip" | "pendidikan";
}) {
  const router = useRouter();
  const gallery = useDocumentationEditor(initialValues?.documentationPhotos ?? []);
  const isEdit = !!newsId;
  const [newsDate, setNewsDate] = useState(initialValues?.newsDate ?? "");
  const [title, setTitle] = useState(initialValues?.title ?? "");
  const [content, setContent] = useState(initialValues?.content ?? "");
  const [image, setImage] = useState(initialValues?.image ?? "");
  const [isPinned, setIsPinned] = useState(initialValues?.isPinned ?? false);
  const [status, setStatus] = useState(initialValues?.status ?? "draft");
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    if(gallery.uploading || gallery.photos.some(photo=>!photo.image)){setError("Tunggu unggahan foto selesai dan hapus baris galeri yang kosong.");return;}

    if (!isEdit && !image) {
      setError("Gambar utama wajib diunggah.");
      return;
    }

    setIsSubmitting(true);

    const url = newsId ? `/api/sip/news/${newsId}` : "/api/sip/news";
    const method = newsId ? "PUT" : "POST";

    const response = await fetch(url, {
      method,
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ newsDate: newsDate || null, documentationPhotos: gallery.photos, title, content, image, isPinned, status, division: division ?? initialValues?.division ?? null }),
    });

    if (!response.ok) {
      const data = await response.json().catch(() => null);
      setError(describeApiProblem(data, 0, "Gagal menyimpan berita."));
      setIsSubmitting(false);
      return;
    }

    router.push("/admin/sip/berita");
    router.refresh();
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-6">
      <div className={panelClasses("p-6 sm:p-8")}>
        <div className="flex flex-col gap-5">
          <label className="flex flex-col gap-2 text-sm font-medium text-foreground">Tanggal berita
            <input type="date" value={newsDate} onChange={event=>setNewsDate(event.target.value)} className="rounded-xl border border-border bg-surface-muted px-4 py-2.5 text-sm text-foreground outline-none focus:ring-2 focus:ring-accent"/>
            <span className="text-xs font-normal opacity-70">Tanggal yang ditampilkan pada card dan detail berita. Jika kosong, tanggal pembuatan digunakan.</span>
          </label>
          <SipImageUploadField label="Gambar Utama" initialUrl={image} onUploadingChange={busy=>gallery.uploadChanged("cover",busy)} onChange={(url) => setImage(url ?? "")} required={!isEdit} />

          <div className="flex items-center justify-between rounded-2xl bg-white/5 px-4 py-3.5">
            <span className="text-sm font-medium text-white">Pin di beranda</span>
            <SipToggle checked={isPinned} onChange={setIsPinned} label="Pin" />
          </div>

          <div className="flex flex-col gap-1.5">
            <label className="text-sm font-medium text-white">
              Judul<span className="ml-0.5 text-red-400">*</span>
            </label>
            <input
              value={title}
              onChange={(e) => setTitle(e.target.value)}
              placeholder="Judul berita"
              required
              className="rounded-full bg-white/5 px-4 py-2.5 text-sm text-white placeholder:text-white/30 outline-none focus:ring-2 focus:ring-sip-lime/60"
            />
          </div>

          <div className="flex flex-col gap-1.5">
            <label className="text-sm font-medium text-white">
              Isi Berita<span className="ml-0.5 text-red-400">*</span>
            </label>
            <textarea
              value={content}
              onChange={(e) => setContent(e.target.value)}
              rows={8}
              required
              placeholder="Tulis isi berita di sini..."
              className="rounded-2xl bg-white/5 px-4 py-2.5 text-sm leading-relaxed text-white placeholder:text-white/30 outline-none focus:ring-2 focus:ring-sip-lime/60"
            />
          </div>

          <div className="flex items-center justify-between rounded-2xl bg-white/5 px-4 py-3.5">
            <span className="text-sm font-medium text-white">
              Status: {status === "published" ? "Published" : "Draft"}
            </span>
            <SipToggle checked={status === "published"} onChange={(v) => setStatus(v ? "published" : "draft")} label="Status publish" />
          </div>
        </div>
      </div>

      <DocumentationEditor editor={gallery} kind="berita" saving={isSubmitting}/>
      <div className="flex flex-col-reverse items-center justify-end gap-4 sm:flex-row">
        {error && <p className="text-sm text-red-400">{error}</p>}
        <SipLoadingButton type="submit" loading={isSubmitting} disabled={gallery.uploading} className="w-full sm:w-auto">
          {isEdit ? "Simpan Perubahan" : "Tambah Berita"}
        </SipLoadingButton>
      </div>
    </form>
  );
}
