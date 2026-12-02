import {sitemapData,xml} from '@/lib/seo/sitemap';
import {absoluteUrl} from '@/lib/seo/config';
export const dynamic='force-dynamic';
export async function GET(){const page=await sitemapData();return new Response('<?xml version="1.0" encoding="UTF-8"?>\n<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'+Array.from({length:page.last_page},(_,i)=>`<sitemap><loc>${xml(absoluteUrl(`/sitemaps/${i+1}.xml`))}</loc></sitemap>`).join('')+'</sitemapindex>',{headers:{'Content-Type':'application/xml; charset=utf-8','Cache-Control':'public, max-age=300'}});}
