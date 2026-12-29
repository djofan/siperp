import { formatNumericText } from "@/lib/number-format";
import Link from "@/components/public-site/PublicLink";
import { notFound } from "next/navigation";
import { getMergedSiteContent, splitLines } from "@/modules/sip/api/siteContent";
import { InfoPage, InfoLinks } from "@/modules/sip/components/InfoPage";
import { serviceDefinitions } from "@/modules/sip/components/Services";
import {publicPageMetadata} from '@/lib/seo/config';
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
  const list = (value: string | undefined) => splitLines(value).map(line => { const i = line.indexOf("|"); return i < 0 ? { title: line, description: "" } : { title: line.slice(0, i).trim(), description: line.slice(i + 1).trim() }; });
  return <InfoPage title={content[service.key+"Title"]} description={content[service.key+"Description"]}>
    <div className="grid gap-7 lg:grid-cols-[1.5fr_1fr]"><section className="rounded-3xl bg-sip-primary-50/60 p-7 sm:p-9"><p className="text-sm font-semibold uppercase tracking-wider text-sip-primary-500">{service.caption}</p><h2 className="mt-4 text-2xl font-semibold text-sip-primary-900">{education ? "Tentang divisi ini" : "Informasi penting"}</h2><ul className="mt-6 space-y-4 text-sip-primary-900/70">{splitLines(content[service.key+"Activities"]).map((item,i) => <li key={i} className="flex gap-3"><span className="font-semibold text-sip-primary-500">{formatNumericText(i+1)}.</span><span>{item}</span></li>)}</ul></section><aside className="rounded-3xl border border-sip-primary-100 p-7"><h2 className="text-xl font-semibold text-sip-primary-900">{education ? "Informasi pendaftaran" : "Jelajahi layanan"}</h2><p className="mt-4 leading-7 text-sip-primary-900/65">{education ? content.academyRegistration : "Lihat informasi lengkap dan layanan utama melalui website resmi divisi."}</p><div className="mt-5 space-y-4">{service.links.map(l => <Link key={l.href} href={l.href} className="block text-sm font-semibold text-sip-primary-600 hover:underline">{l.label} →</Link>)}</div>{!education && <Link href={service.href} className="mt-8 inline-flex rounded-full bg-sip-primary-900 px-5 py-3 text-sm font-semibold text-white hover:bg-sip-primary-700">Kunjungi website {content[service.key+"Title"]} ↗</Link>}</aside></div>
    {education && <div className="mt-7 grid gap-7 md:grid-cols-2">{[["Berita terbaru", content.academyNews], ["Prestasi murid", content.academyAchievements]].map(([heading, value]) => <section key={heading} className="rounded-3xl border border-sip-primary-100 p-7"><h2 className="text-xl font-semibold text-sip-primary-900">{heading}</h2><div className="mt-5 space-y-4">{list(value).length ? list(value).map(item => <article key={item.title} className="rounded-2xl bg-sip-primary-50/60 p-4"><h3 className="font-semibold text-sip-primary-900">{item.title}</h3>{item.description && <p className="mt-2 text-sm leading-6 text-sip-primary-900/65">{item.description}</p>}</article>) : <p className="text-sm text-sip-primary-900/60">Belum ada informasi.</p>}</div></section>)}</div>}
    <InfoLinks />
  </InfoPage>;
}

