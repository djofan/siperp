import { formatNumericText } from "@/lib/number-format";
import Link from "@/components/public-site/PublicLink";
import { notFound } from "next/navigation";
import { getMergedSiteContent, splitLines } from "@/modules/sip/api/siteContent";
import { InfoPage, InfoLinks } from "@/modules/sip/components/InfoPage";
import { serviceDefinitions } from "@/modules/sip/components/Services";
import {publicPageMetadata} from '@/lib/seo/config';
import { listPublishedNews } from "@/modules/sip/api/news";
import { NewsCard } from "@/modules/sip/components/NewsCard";
export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }) {
  const {slug} = await params, service = serviceDefinitions.find(s => s.slug === slug);
  if (!service) notFound();
  const content = await getMergedSiteContent("layanan");
  return publicPageMetadata({path:`/layanan/${slug}`,title:content[service.key+'Title'],description:content[service.key+'Description'],brand:'sip'});
}
export default async function ServicePage({ params }: { params: Promise<{ slug: string }> }) {
  const {slug} = await params, service = serviceDefinitions.find(s => s.slug === slug);
  if (!service) notFound();
  const content = await getMergedSiteContent("layanan");
  const education = service.key === "academy";
  const division = education ? "pendidikan" : service.key === "lazsip" ? "lazsip" : "sarsip";
  const news = await listPublishedNews(division);
  return <InfoPage title={content[service.key+"Title"]} description={content[service.key+"Description"]}>
    <div className="grid gap-7 lg:grid-cols-[1.5fr_1fr]"><section className="rounded-3xl bg-sip-primary-50/60 p-7 sm:p-9"><p className="text-sm font-semibold uppercase tracking-wider text-sip-primary-500">{service.caption}</p><h2 className="mt-4 text-2xl font-semibold text-sip-primary-900">{education ? "Tentang divisi ini" : "Informasi penting"}</h2><ul className="mt-6 space-y-4 text-sip-primary-900/70">{splitLines(content[service.key+"Activities"]).map((item,i) => <li key={i} className="flex gap-3"><span className="font-semibold text-sip-primary-500">{formatNumericText(i+1)}.</span><span>{item}</span></li>)}</ul></section><aside className="rounded-3xl border border-sip-primary-100 p-7"><h2 className="text-xl font-semibold text-sip-primary-900">{education ? "Informasi pendaftaran" : "Jelajahi layanan"}</h2><p className="mt-4 leading-7 text-sip-primary-900/65">{education ? content.academyRegistration : "Lihat informasi lengkap dan layanan utama melalui website resmi divisi."}</p><div className="mt-5 space-y-4">{service.links.map(l => <Link key={l.href} href={l.href} className="block text-sm font-semibold text-sip-primary-600 hover:underline">{l.label} →</Link>)}</div>{!education && <Link href={service.href} className="mt-8 inline-flex rounded-full bg-sip-primary-900 px-5 py-3 text-sm font-semibold text-white hover:bg-sip-primary-700">Kunjungi website {content[service.key+"Title"]} ↗</Link>}</aside></div>
    <section className="mt-7 rounded-3xl border border-sip-primary-100 p-7 sm:p-9"><div className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-sm font-semibold uppercase tracking-wider text-sip-primary-500">Informasi terbaru</p><h2 className="mt-2 text-2xl font-semibold text-sip-primary-900">Berita &amp; kabar {education ? "pendidikan" : service.key === "lazsip" ? "LAZSIP" : "SARSIP"}</h2></div><span className="text-sm text-sip-primary-900/55">{news.length} publikasi</span></div>{news.length ? <div className="mt-7 grid gap-5 md:grid-cols-2 lg:grid-cols-3">{news.slice(0, 6).map(item => <NewsCard key={item.id} id={item.id} title={item.title} content={item.content} image={item.image} createdAt={item.createdAt} newsDate={item.newsDate} />)}</div> : <p className="mt-6 rounded-2xl bg-sip-primary-50/60 p-5 text-sm text-sip-primary-900/60">Belum ada berita yang dipublikasikan.</p>}</section>
    <InfoLinks />
  </InfoPage>;
}
