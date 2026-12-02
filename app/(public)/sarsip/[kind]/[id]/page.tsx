export { default } from "@/modules/sarsip/pages/[kind]/[id]/page";
import {publicContentMetadata} from '@/lib/seo/content';
import {PRIVATE_ROBOTS} from '@/lib/seo/config';
export async function generateMetadata({params}:{params:Promise<{kind:string;id:string}>}){const {kind,id}=await params;if(!['berita','campaign','kegiatan'].includes(kind))return {robots:PRIVATE_ROBOTS};return publicContentMetadata({api:`sarsip/entries/${encodeURIComponent(id)}?kind=${kind}`,path:`/sarsip/${kind}/${encodeURIComponent(id)}`,brand:'sarsip',article:kind==='berita'});}

