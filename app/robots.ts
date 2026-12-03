import type {MetadataRoute} from 'next';
import {headers} from 'next/headers';
import {absoluteUrl,indexingEnabled,siteOrigin} from '@/lib/seo/config';
import {publicOriginForHost,publicSitesEnabled} from '@/lib/public-sites';
import {PRIVATE_SEO_EXACT,PRIVATE_SEO_PREFIXES} from '@/lib/seo/policy';
export default async function robots():Promise<MetadataRoute.Robots>{
 const origin=publicSitesEnabled()?publicOriginForHost((await headers()).get('host')):siteOrigin();
 return {rules:{userAgent:'*',allow:'/',disallow:indexingEnabled()&&origin?[...PRIVATE_SEO_PREFIXES.map(p=>p+'/'),...PRIVATE_SEO_EXACT,'/academy/program/*/*','/sarsip/*/preview-*']:['/']},
  ...(origin?{sitemap:publicSitesEnabled()?new URL('/sitemap.xml',origin).href:absoluteUrl('/sitemap.xml'),host:origin}:{}),
 };
}
