import type {MetadataRoute} from 'next';
import {absoluteUrl,indexingEnabled,siteOrigin} from '@/lib/seo/config';
import {PRIVATE_SEO_EXACT,PRIVATE_SEO_PREFIXES} from '@/lib/seo/policy';
export default function robots():MetadataRoute.Robots{return {rules:{userAgent:'*',allow:'/',disallow:indexingEnabled()?[...PRIVATE_SEO_PREFIXES.map(p=>p+'/'),...PRIVATE_SEO_EXACT,'/academy/program/*/*','/sarsip/*/preview-*']:['/']},sitemap:absoluteUrl('/sitemap.xml'),host:siteOrigin()};}
