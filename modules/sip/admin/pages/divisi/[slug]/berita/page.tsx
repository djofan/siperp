import Link from "next/link";
import { notFound } from "next/navigation";
import { SipAdminPageHeader } from "@/modules/sip/components/admin/SipAdminPageHeader";
import { NewsTable } from "@/modules/sip/components/admin/NewsTable";
import { listNewsForAdmin } from "@/modules/sip/api/news";

const labels = { lazsip: "LAZSIP", sarsip: "SARSIP", pendidikan: "Divisi Pendidikan" } as const;

export default async function DivisionNewsPage({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = await params;
  if (!(slug in labels)) notFound();
  const division = slug as keyof typeof labels;
  const news = await listNewsForAdmin(division);
  const publicSlug = division === "pendidikan" ? "insan-academy" : division;
  return <div><div className="mb-5 flex flex-wrap items-center justify-between gap-3"><Link href={`/admin/sip/divisi/${division}`} className="text-sm font-medium text-white/55 hover:text-white">← Kembali ke halaman {labels[division]}</Link><Link href={`/layanan/${publicSlug}`} target="_blank" className="text-sm font-semibold text-sip-lime hover:text-sip-lime-hover">Lihat berita publik ↗</Link></div><SipAdminPageHeader title={`Berita ${labels[division]}`} description={`Kelola card berita yang tampil di halaman ${labels[division]}. Draft tidak akan muncul untuk publik.`} action={<Link href={`/admin/sip/divisi/${division}/berita/baru`} className="rounded-full bg-sip-lime px-4 py-2.5 text-sm font-semibold text-sip-ink">+ Tambah berita</Link>} /><NewsTable news={news} basePath={`/admin/sip/divisi/${division}/berita`} /></div>;
}
