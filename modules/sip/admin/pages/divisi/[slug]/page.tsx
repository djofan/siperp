import { notFound } from "next/navigation";
import { SipAdminPageHeader } from "@/modules/sip/components/admin/SipAdminPageHeader";
import { SipKontenUmumEditor } from "@/modules/sip/components/admin/SipKontenUmumEditor";
import { getSiteContent } from "@/modules/sip/api/siteContent";
import { SIP_SITE_CONTENT_DEFAULTS } from "@/modules/sip/api/siteContentDefaults";
import Link from "next/link";

const configs = {
  lazsip: { title: "LAZSIP", keys: ["lazsipTitle", "lazsipDescription", "lazsipActivities"] },
  pendidikan: { title: "Divisi Pendidikan", keys: ["academyTitle", "academyDescription", "academyActivities", "academyNews", "academyAchievements", "academyRegistration"] },
  sarsip: { title: "SARSIP", keys: ["sarsipTitle", "sarsipDescription", "sarsipActivities"] },
} as const;

export default async function DivisionContentPage({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = await params;
  const config = configs[slug as keyof typeof configs];
  if (!config) notFound();
  const initial = { ...SIP_SITE_CONTENT_DEFAULTS.layanan, ...((await getSiteContent("layanan")) ?? {}) };
  const fields = config.keys.map((key, index) => ({ key, label: key.endsWith("Title") ? "Nama divisi" : key.endsWith("Description") ? "Deskripsi singkat" : key.endsWith("Activities") ? "Kegiatan dan layanan" : key === "academyNews" ? "Berita" : key === "academyAchievements" ? "Prestasi murid" : "Informasi pendaftaran", multiline: !key.endsWith("Title"), rows: key.endsWith("Activities") || key === "academyNews" || key === "academyAchievements" ? 6 : 3, hint: key.endsWith("Activities") ? "Satu kegiatan per baris." : key === "academyNews" || key === "academyAchievements" ? "Satu item per baris. Format: Judul | Keterangan" : undefined, wide: true, group: index === 0 ? config.title : undefined }));
  const publicSlug = slug === "pendidikan" ? "insan-academy" : slug;
  return <div className="space-y-6">
    <div className="flex items-center justify-between gap-3">
      <Link href="/admin/sip" className="inline-flex items-center gap-2 text-sm font-medium text-white/55 transition hover:text-white">← <span>Kembali ke Dashboard SIP</span></Link>
      <Link href={`/layanan/${publicSlug}`} target="_blank" className="hidden rounded-full border border-white/15 px-4 py-2.5 text-sm font-semibold text-white/75 transition hover:border-sip-lime/40 hover:bg-white/10 hover:text-white sm:inline-flex">Lihat halaman publik ↗</Link>
    </div>
    <section className="relative overflow-hidden rounded-3xl border border-sip-lime/20 bg-gradient-to-br from-sip-lime/[0.16] via-white/[0.05] to-transparent p-6 sm:p-8">
      <div className="pointer-events-none absolute -right-12 -top-16 h-48 w-48 rounded-full bg-sip-lime/10 blur-3xl" />
      <div className="relative flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
        <div><div className="mb-3 inline-flex items-center gap-2 rounded-full bg-sip-lime/15 px-3 py-1.5 text-[11px] font-bold uppercase tracking-wider text-sip-lime"><span className="h-1.5 w-1.5 rounded-full bg-sip-lime" />Landing page divisi</div><h1 className="text-2xl font-extrabold tracking-tight text-white sm:text-3xl">{config.title}</h1><p className="mt-2 max-w-2xl text-sm leading-6 text-white/55">Atur pengantar, kegiatan, dan informasi yang tampil pada halaman publik {config.title}.</p></div>
        <div className="flex flex-wrap gap-2"><Link href={`/admin/sip/divisi/${slug}/berita`} className="rounded-full bg-sip-lime px-4 py-2.5 text-sm font-bold text-sip-ink transition hover:bg-sip-lime-hover">Kelola berita &amp; card</Link><Link href={`/layanan/${publicSlug}`} target="_blank" className="rounded-full border border-white/20 px-4 py-2.5 text-sm font-semibold text-white/80 transition hover:bg-white/10 sm:hidden">Lihat halaman publik ↗</Link></div>
      </div>
    </section>
    <div className="flex items-center gap-3 text-xs text-white/40"><span className="rounded-full bg-white/[0.06] px-3 py-1.5 text-white/60">Pengaturan halaman</span><span>•</span><span>Perubahan tampil setelah disimpan</span></div>
    <SipKontenUmumEditor sections={[{ sectionKey: "layanan", title: `Konten pengantar ${config.title}`, description: "Teks ini menjadi pengantar utama di halaman publik divisi.", fields, initialValue: initial }]} />
  </div>;
}
