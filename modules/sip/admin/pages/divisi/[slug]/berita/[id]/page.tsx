import { notFound } from "next/navigation";
import { SipAdminPageHeader } from "@/modules/sip/components/admin/SipAdminPageHeader";
import { NewsForm } from "@/modules/sip/components/admin/NewsForm";
import { getNewsById } from "@/modules/sip/api/news";

const valid = ["lazsip", "sarsip", "pendidikan"] as const;
export default async function DivisionNewsEditPage({ params }: { params: Promise<{ slug: string; id: string }> }) {
  const { slug, id } = await params;
  if (!valid.includes(slug as typeof valid[number])) notFound();
  const news = await getNewsById(id);
  if (!news) notFound();
  const title = slug === "pendidikan" ? "Divisi Pendidikan" : slug.toUpperCase();
  return <div><SipAdminPageHeader title={`Edit berita ${title}`} description="Perbarui card berita dan status tampilnya."/><NewsForm newsId={news.id} division={slug as typeof valid[number]} initialValues={{ newsDate: news.newsDate ?? "", documentationPhotos: news.documentationPhotos ?? [], title: news.title, content: news.content, image: news.image ?? "", isPinned: news.isPinned, status: news.status, division: news.division }} /></div>;
}
