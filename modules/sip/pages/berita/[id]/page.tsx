import {StructuredData} from '@/components/seo/StructuredData';
import {publicContentGraph} from '@/lib/seo/structured-data';
import { SipGallery } from "@/modules/sip/components/SipGallery";
import { notFound } from "next/navigation";
import { getPublishedNewsById, listPublishedNews } from "@/modules/sip/api/news";
import { NewsCard } from "@/modules/sip/components/NewsCard";
import { ImagePlaceholder } from "@/modules/sip/components/ui/ImagePlaceholder";
import { BackButton } from "@/modules/sip/components/ui/BackButton";
import { formatNewsDate } from "@/modules/sip/components/format";

export default async function BeritaDetailPage({ params, searchParams }: { params: Promise<{ id: string }>; searchParams: Promise<{ division?: string }> }) {
  const { id } = await params;
  const { division } = await searchParams;
  const news = await getPublishedNewsById(id, division);
  if (!news) notFound();
  const relatedNews = division ? (await listPublishedNews(division)).filter((item) => item.id !== news.id).slice(0, 9) : [];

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
        {relatedNews.length > 0 && <section className="mt-14 border-t border-sip-primary-100 pt-10">
          <div className="flex items-end justify-between gap-4"><div><p className="text-xs font-semibold uppercase tracking-[0.18em] text-sip-primary-500">Baca juga</p><h2 className="mt-2 text-2xl font-semibold text-sip-primary-900">Berita lainnya</h2></div><span className="text-xs text-sip-primary-900/45">Geser untuk melihat</span></div>
          <div className="mt-6 flex snap-x snap-mandatory gap-5 overflow-x-auto pb-4 [scrollbar-color:theme(colors.sip-primary.200)_transparent] [scrollbar-width:thin]">
            {relatedNews.map((item) => <div key={item.id} className="w-[78vw] shrink-0 snap-start sm:w-[310px]"><NewsCard id={item.id} title={item.title} content={item.content} image={item.image} createdAt={item.createdAt} newsDate={item.newsDate} division={division} /></div>)}
          </div>
        </section>}
      </div>
    </div>
  );
}
