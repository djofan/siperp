export {default} from "@/modules/sip/pages/berita/[id]/page";
import {publicContentMetadata} from "@/lib/seo/content";
export async function generateMetadata({params}:{params:Promise<{id:string}>}){const {id}=await params;return publicContentMetadata({api:"sip/news/"+encodeURIComponent(id),path:"/berita/"+encodeURIComponent(id),brand:"sip",article:true});}
