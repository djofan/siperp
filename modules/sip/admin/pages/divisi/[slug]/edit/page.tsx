import { notFound } from "next/navigation";
import Link from "next/link";
import { SipKontenUmumEditor } from "@/modules/sip/components/admin/SipKontenUmumEditor";
import { getSiteContent } from "@/modules/sip/api/siteContent";
import { SIP_SITE_CONTENT_DEFAULTS } from "@/modules/sip/api/siteContentDefaults";

const configs = {
  lazsip: { title: "LAZSIP", keys: ["lazsipTitle", "lazsipDescription", "lazsipActivities"] },
  pendidikan: { title: "Divisi Pendidikan", keys: ["academyTitle", "academyDescription", "academyActivities", "academyNews", "academyAchievements", "academyRegistration"] },
  sarsip: { title: "SARSIP", keys: ["sarsipTitle", "sarsipDescription", "sarsipActivities"] },
} as const;

export default async function DivisionContentEditPage({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = await params;
  const config = configs[slug as keyof typeof configs];
  if (!config) notFound();
  const initial = { ...SIP_SITE_CONTENT_DEFAULTS.layanan, ...((await getSiteContent("layanan")) ?? {}) };
  const fields = config.keys.map((key, index) => ({ key, label: key.endsWith("Title") ? "Nama divisi" : key.endsWith("Description") ? "Deskripsi singkat" : key.endsWith("Activities") ? "Kegiatan dan layanan" : key === "academyNews" ? "Berita" : key === "academyAchievements" ? "Prestasi murid" : "Informasi pendaftaran", multiline: !key.endsWith("Title"), rows: key.endsWith("Activities") || key === "academyNews" || key === "academyAchievements" ? 6 : 3, hint: key.endsWith("Activities") ? "Satu kegiatan per baris." : key === "academyNews" || key === "academyAchievements" ? "Satu item per baris. Format: Judul | Keterangan" : undefined, wide: true, group: index === 0 ? config.title : undefined }));
  return <div className="space-y-6">
    <Link href={`/admin/sip/divisi/${slug}`} className="inline-flex items-center gap-2 text-sm font-medium text-white/55 hover:text-white">← Kembali ke halaman {config.title}</Link>
    <div><p className="text-xs font-bold uppercase tracking-[0.18em] text-sip-lime">Pengaturan konten</p><h1 className="mt-2 text-2xl font-extrabold text-white">Konten pengantar {config.title}</h1><p className="mt-2 text-sm text-white/55">Perubahan di sini akan tampil pada halaman publik divisi setelah disimpan.</p></div>
    <SipKontenUmumEditor sections={[{ sectionKey: "layanan", title: `Konten pengantar ${config.title}`, description: "Teks ini menjadi pengantar utama di halaman publik divisi.", fields, initialValue: initial }]} />
  </div>;
}
