import 'server-only';
import {publicSeoApi} from './public-api';
import {PUBLIC_SEO_PAGES} from './pages';
import {absoluteUrl} from './config';
export interface SitemapPage{data:{path:string;lastModified:string|null}[];modules:string[];current_page:number;last_page:number;total:number}
export async function sitemapData(page=1){const response=await publicSeoApi(`seo/sitemap?page=${page}&per_page=1000`);if(!response)throw Error('Layanan sitemap belum tersedia.');return response as unknown as SitemapPage;}
export const xml=(value:string)=>value.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&apos;');
export function sitemapXml(page:SitemapPage){
 const entries=[...(page.current_page===1?Object.entries(PUBLIC_SEO_PAGES).filter(([,info])=>page.modules.includes(info.brand)).map(([path])=>({path,lastModified:null})):[]),...page.data];
 const seen=new Set<string>();
 const unique=entries.filter(entry=>{if(seen.has(entry.path))return false;seen.add(entry.path);return true;});
 return '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'+unique.map(entry=>`<url><loc>${xml(absoluteUrl(entry.path))}</loc>${entry.lastModified&&!Number.isNaN(Date.parse(entry.lastModified))?`<lastmod>${new Date(entry.lastModified).toISOString()}</lastmod>`:''}</url>`).join('')+'</urlset>';
}
