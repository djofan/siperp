export {default} from "@/modules/academy/pages/program/[slug]/page";
import {publicContentMetadata} from "@/lib/seo/content";
export async function generateMetadata({params}:{params:Promise<{slug:string}>}){const {slug}=await params;return publicContentMetadata({api:"academy/courses/by-slug/"+encodeURIComponent(slug),path:"/academy/program/"+encodeURIComponent(slug),brand:"academy",article:false});}
