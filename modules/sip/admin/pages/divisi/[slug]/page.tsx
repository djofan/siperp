import { notFound } from "next/navigation";
import { SipAdminPageHeader } from "@/modules/sip/components/admin/SipAdminPageHeader";
import { SipKontenUmumEditor } from "@/modules/sip/components/admin/SipKontenUmumEditor";
import { getSiteContent } from "@/modules/sip/api/siteContent";
import { SIP_SITE_CONTENT_DEFAULTS } from "@/modules/sip/api/siteContentDefaults";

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
  return <div><SipAdminPageHeader title={config.title} description={`Kelola konten halaman ${config.title}. Perubahan langsung tampil tanpa deploy ulang.`} /><div className="mb-6 flex flex-wrap gap-3"><a href={`/admin/sip/divisi/${slug}/berita`} className="rounded-full bg-sip-lime px-4 py-2.5 text-sm font-semibold text-sip-ink">Kelola berita &amp; card informasi</a></div><SipKontenUmumEditor sections={[{ sectionKey: "layanan", title: config.title, description: "Konten pengantar halaman", fields, initialValue: initial }]} /></div>;
}
