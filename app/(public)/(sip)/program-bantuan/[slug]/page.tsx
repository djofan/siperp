export {default} from "@/modules/sip/pages/program-bantuan/[slug]/page";
import {publicContentMetadata} from "@/lib/seo/content";
export async function generateMetadata({params}:{params:Promise<{slug:string}>}){const {slug}=await params;return publicContentMetadata({api:"sip/program-bantuan/by-slug/"+encodeURIComponent(slug),path:"/program-bantuan/"+encodeURIComponent(slug),brand:"sip",article:false});}
