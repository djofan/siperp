import { notFound } from "next/navigation";
import { SipAdminPageHeader } from "@/modules/sip/components/admin/SipAdminPageHeader";
import { getSiteContent } from "@/modules/sip/api/siteContent";
import { SIP_SITE_CONTENT_DEFAULTS } from "@/modules/sip/api/siteContentDefaults";
import { listNewsForAdmin } from "@/modules/sip/api/news";
import { NewsTable } from "@/modules/sip/components/admin/NewsTable";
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
  const news = await listNewsForAdmin(slug);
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
        <div className="flex flex-wrap gap-2"><Link href={`/admin/sip/divisi/${slug}/berita/baru`} className="rounded-full bg-sip-lime px-4 py-2.5 text-sm font-bold text-sip-ink transition hover:bg-sip-lime-hover">+ Tambah berita</Link><Link href={`/admin/sip/divisi/${slug}/edit`} className="rounded-full border border-white/20 px-4 py-2.5 text-sm font-semibold text-white/80 transition hover:border-sip-lime/40 hover:bg-white/10">Ubah konten pengantar</Link><Link href={`/layanan/${publicSlug}`} target="_blank" className="rounded-full border border-white/20 px-4 py-2.5 text-sm font-semibold text-white/80 transition hover:bg-white/10 sm:hidden">Lihat halaman publik ↗</Link></div>
      </div>
    </section>
    <section className="rounded-3xl border border-white/10 bg-white/[0.03] p-5 sm:p-7">
      <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div><p className="text-xs font-bold uppercase tracking-[0.18em] text-sip-lime">Konten divisi</p><h2 className="mt-2 text-xl font-bold text-white">Berita &amp; card {config.title}</h2><p className="mt-1 text-sm text-white/50">Kelola card yang tampil di landing page {config.title}. Draft tidak tampil untuk publik.</p></div>
        <Link href={`/admin/sip/divisi/${slug}/berita`} className="text-sm font-semibold text-sip-lime hover:text-sip-lime-hover">Lihat semua berita →</Link>
      </div>
      <NewsTable news={news} basePath={`/admin/sip/divisi/${slug}/berita`} />
    </section>
  </div>;
}
