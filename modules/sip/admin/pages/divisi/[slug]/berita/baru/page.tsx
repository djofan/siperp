import { notFound } from "next/navigation";
import { SipAdminPageHeader } from "@/modules/sip/components/admin/SipAdminPageHeader";
import { NewsForm } from "@/modules/sip/components/admin/NewsForm";

const valid = ["lazsip", "sarsip", "pendidikan"] as const;
export default async function DivisionNewsCreatePage({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = await params;
  if (!valid.includes(slug as typeof valid[number])) notFound();
  const title = slug === "pendidikan" ? "Divisi Pendidikan" : slug.toUpperCase();
  return <div><SipAdminPageHeader title={`Tambah berita ${title}`} description="Buat card berita baru untuk landing page divisi ini."/><NewsForm division={slug as typeof valid[number]} /></div>;
}
