import Link from "next/link";
import { SipAdminPageHeader } from "@/modules/sip/components/admin/SipAdminPageHeader";

const divisions = [
  { slug: "lazsip", title: "LAZSIP", description: "Atur ringkasan layanan zakat, infak, sedekah, dan tautan website LAZSIP." },
  { slug: "pendidikan", title: "Divisi Pendidikan", description: "Atur informasi program belajar, berita, prestasi murid, dan pendaftaran." },
  { slug: "sarsip", title: "SARSIP", description: "Atur informasi singkat pencarian, pertolongan, aksi kemanusiaan, dan tautan website SARSIP." },
];

export default function DivisiAdminPage() {
  return <div><SipAdminPageHeader title="Divisi" description="Kelola isi halaman masing-masing divisi secara terpisah." /><div className="grid gap-4 md:grid-cols-3">{divisions.map((division) => <Link key={division.slug} href={`/admin/sip/divisi/${division.slug}`} className="rounded-2xl border border-white/10 bg-white/[0.03] p-6 transition hover:bg-white/[0.07]"><h2 className="text-lg font-semibold text-white">{division.title}</h2><p className="mt-2 text-sm leading-6 text-white/55">{division.description}</p><span className="mt-5 inline-block text-sm font-semibold text-sip-lime">Atur konten →</span></Link>)}</div></div>;
}

