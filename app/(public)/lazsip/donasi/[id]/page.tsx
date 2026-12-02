export {default} from "@/modules/lazsip/pages/donasi/[id]/page";
import {publicContentMetadata} from "@/lib/seo/content";
export async function generateMetadata({params}:{params:Promise<{id:string}>}){const {id}=await params;return publicContentMetadata({api:"lazsip/campaigns/"+encodeURIComponent(id),path:"/lazsip/donasi/"+encodeURIComponent(id),brand:"lazsip",article:false});}
