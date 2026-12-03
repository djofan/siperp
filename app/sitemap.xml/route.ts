import {sitemapData,xml} from '@/lib/seo/sitemap';
import {absoluteUrl,indexingEnabled} from '@/lib/seo/config';
import {publicSitesEnabled,publicOriginForHost} from '@/lib/public-sites';
export const dynamic='force-dynamic';
export async function GET(request:Request){
 const enabled=indexingEnabled();
 const origin=publicSitesEnabled()?publicOriginForHost(request?.headers.get('host')??null):null;
 if(publicSitesEnabled()&&!origin)return new Response('Not found',{status:404});
 try{
  const count=enabled?(await sitemapData()).last_page:0;
  return new Response('<?xml version="1.0" encoding="UTF-8"?>\n<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'+Array.from({length:count},(_,i)=>`<sitemap><loc>${xml(origin?new URL(`/sitemaps/${i+1}.xml`,origin).href:absoluteUrl(`/sitemaps/${i+1}.xml`))}</loc></sitemap>`).join('')+'</sitemapindex>',{headers:{'Content-Type':'application/xml; charset=utf-8','Cache-Control':enabled?'public, max-age=300':'no-store'}});
 }catch{return new Response('Sitemap sementara tidak tersedia.',{status:503,headers:{'Cache-Control':'no-store','Retry-After':'300'}});}
}
