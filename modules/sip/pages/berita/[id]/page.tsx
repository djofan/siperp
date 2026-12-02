import {StructuredData} from '@/components/seo/StructuredData';
import {publicContentGraph} from '@/lib/seo/structured-data';
import { SipGallery } from "@/modules/sip/components/SipGallery";
import { notFound } from "next/navigation";
import { getPublishedNewsById } from "@/modules/sip/api/news";
import { ImagePlaceholder } from "@/modules/sip/components/ui/ImagePlaceholder";
import { BackButton } from "@/modules/sip/components/ui/BackButton";
import { formatNewsDate } from "@/modules/sip/components/format";

export default async function BeritaDetailPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const news = await getPublishedNewsById(id);
  if (!news) notFound();

  return (
    <div className="min-h-screen bg-white pb-16 pt-24 sm:pt-28">
      <StructuredData data={publicContentGraph({brand:'sip',path:`/berita/${id}`,title:news.title,description:news.content,image:news.image,published:news.newsDate||news.createdAt,article:true,listPath:'/berita',listTitle:'Berita'})}/>
      <div data-reveal className="mx-auto max-w-3xl px-4 sm:px-6">
        <BackButton />
        <div className="mt-4">
          <ImagePlaceholder variant="blog" src={news.image} alt={news.title} className="aspect-[16/9] w-full rounded-3xl" />
        </div>

        <p className="mt-6 flex items-center gap-1.5 text-xs font-medium text-sip-primary-900/45">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} className="h-3.5 w-3.5 shrink-0">
            <path strokeLinecap="round" strokeLinejoin="round" d="M8 3v3M16 3v3M3.5 9h17M5 6h14a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1z" />
          </svg>
          {formatNewsDate(news.newsDate, news.createdAt)}
        </p>
        <h1 className="mt-2 text-3xl font-bold leading-tight tracking-tight text-sip-primary-900 sm:text-[2.5rem]">{news.title}</h1>
        <p className="mt-4 whitespace-pre-line text-base leading-[1.8] text-sip-primary-900/70 sm:text-[1.0625rem]">{news.content}</p>
        <SipGallery photos={news.documentationPhotos??[]} title={news.title} kind="news"/>
      </div>
    </div>
  );
}
