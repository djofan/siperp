export {default} from "@/modules/lazsip/pages/program/[id]/page";
import {publicContentMetadata} from "@/lib/seo/content";
export async function generateMetadata({params}:{params:Promise<{id:string}>}){const {id}=await params;return publicContentMetadata({api:"lazsip/programs/"+encodeURIComponent(id),path:"/lazsip/program/"+encodeURIComponent(id),brand:"lazsip",article:false});}
