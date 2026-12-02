import {sitemapData,sitemapXml} from '@/lib/seo/sitemap';
import {indexingEnabled} from '@/lib/seo/config';
export const dynamic='force-dynamic';
export async function GET(_request:Request,{params}:{params:Promise<{page:string}>}){
 const {page}=await params;if(!indexingEnabled()||!/^[1-9][0-9]*\.xml$/.test(page))return new Response('Not found',{status:404});
 const number=Number(page.slice(0,-4));if(!Number.isSafeInteger(number)||number>1000000)return new Response('Not found',{status:404});
 try{
  const data=await sitemapData(number);if(number>data.last_page)return new Response('Not found',{status:404});
  return new Response(sitemapXml(data),{headers:{'Content-Type':'application/xml; charset=utf-8','Cache-Control':'public, max-age=300'}});
 }catch{return new Response('Sitemap sementara tidak tersedia.',{status:503,headers:{'Cache-Control':'no-store','Retry-After':'300'}});}
}
