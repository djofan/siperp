export {default} from "@/modules/lazsip/pages/berita/[id]/page";
import {publicContentMetadata} from "@/lib/seo/content";
export async function generateMetadata({params}:{params:Promise<{id:string}>}){const {id}=await params;return publicContentMetadata({api:"lazsip/news/"+encodeURIComponent(id),path:"/lazsip/berita/"+encodeURIComponent(id),brand:"lazsip",article:true});}
