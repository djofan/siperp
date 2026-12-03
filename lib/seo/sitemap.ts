import 'server-only';
import {publicSeoApi} from './public-api';
import {PUBLIC_SEO_PAGES} from './pages';
import {canonicalUrl} from './config';
import {isPrivateSeoPath} from './policy';
export interface SitemapPage{data:{path:string;lastModified:string|null}[];modules:string[];current_page:number;last_page:number;total:number}
// Reserve room for all registered static pages, even when every module is active.
export const SITEMAP_PAGE_SIZE=1000-Object.keys(PUBLIC_SEO_PAGES).length;
export async function sitemapData(page=1){
 if(SITEMAP_PAGE_SIZE<1)throw Error('Daftar halaman statis melebihi kapasitas sitemap.');
 const response=await publicSeoApi(`seo/sitemap?page=${page}&per_page=${SITEMAP_PAGE_SIZE}`);
 if(!response||!Array.isArray(response.data)||response.data.length>SITEMAP_PAGE_SIZE
  ||!response.data.every(entry=>entry&&typeof entry.path==='string'&&(entry.lastModified===null||typeof entry.lastModified==='string'))
  ||!Array.isArray(response.modules)||!response.modules.every(module=>typeof module==='string')
  ||response.current_page!==page||!Number.isSafeInteger(response.last_page)||Number(response.last_page)<1
  ||!Number.isSafeInteger(response.total)||Number(response.total)<0)throw Error('Layanan sitemap belum tersedia.');
 return response as unknown as SitemapPage;
}
export const xml=(value:string)=>value.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&apos;');
export function sitemapXml(page:SitemapPage,origin?:string){
 const entries=[...(page.current_page===1?Object.entries(PUBLIC_SEO_PAGES).filter(([,info])=>page.modules.includes(info.brand)).map(([path])=>({path,lastModified:null})):[]),...page.data];
 const seen=new Set<string>();
 const unique=entries.flatMap(entry=>{
  let url:string;try{url=canonicalUrl(entry.path);}catch{return [];}
  const sourcePath=new URL(entry.path,'https://erp.invalid').pathname;
  const pathname=new URL(url).pathname;
  if(origin&&new URL(url).origin!==origin)return [];
  if(isPrivateSeoPath(sourcePath)||isPrivateSeoPath(pathname)||pathname.split('/').some(part=>part.startsWith('preview-'))||seen.has(url))return [];
  seen.add(url);return [{...entry,url}];
 });
 if(unique.length>1000)throw Error('Jumlah URL dalam satu sitemap melebihi batas.');
 return '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'+unique.map(entry=>`<url><loc>${xml(entry.url)}</loc>${entry.lastModified&&!Number.isNaN(Date.parse(entry.lastModified))?`<lastmod>${new Date(entry.lastModified).toISOString()}</lastmod>`:''}</url>`).join('')+'</urlset>';
}
