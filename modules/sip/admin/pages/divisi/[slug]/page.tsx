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
  return <div><div className="mb-5 flex flex-wrap items-center justify-between gap-3"><Link href="/admin/sip" className="text-sm font-medium text-white/55 hover:text-white">← Kembali ke Dashboard SIP</Link><div className="flex gap-2"><Link href={`/admin/sip/divisi/${slug}/berita`} className="rounded-full bg-sip-lime px-4 py-2.5 text-sm font-semibold text-sip-ink">Kelola berita &amp; card</Link><Link href={`/layanan/${publicSlug}`} target="_blank" className="rounded-full border border-white/15 px-4 py-2.5 text-sm font-semibold text-white/75 hover:bg-white/10">Lihat halaman publik ↗</Link></div></div><SipAdminPageHeader title={config.title} description={`Kelola halaman ${config.title}: pengantar, aktivitas, dan konten yang tampil pada landing page divisi.`} /><SipKontenUmumEditor sections={[{ sectionKey: "layanan", title: config.title, description: "Konten pengantar halaman", fields, initialValue: initial }]} /></div>;
}
