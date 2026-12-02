export { default } from "@/modules/sarsip/pages/[kind]/page";
import {staticPageMetadata,PUBLIC_SEO_PAGES} from '@/lib/seo/pages';
import {PRIVATE_ROBOTS} from '@/lib/seo/config';
export async function generateMetadata({params}:{params:Promise<{kind:string}>}){const {kind}=await params;const path='/sarsip/'+kind;return PUBLIC_SEO_PAGES[path]?staticPageMetadata(path):{robots:PRIVATE_ROBOTS};}

