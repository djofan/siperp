export {default} from "@/modules/lazsip/pages/artikel/[id]/page";
import {publicContentMetadata} from "@/lib/seo/content";
export async function generateMetadata({params}:{params:Promise<{id:string}>}){const {id}=await params;return publicContentMetadata({api:"lazsip/articles/"+encodeURIComponent(id),path:"/lazsip/artikel/"+encodeURIComponent(id),brand:"lazsip",article:true});}
