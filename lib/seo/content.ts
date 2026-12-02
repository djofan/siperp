import 'server-only';
import {publicSeoApi} from './public-api';
import {publicPageMetadata,PRIVATE_ROBOTS,type PublicBrand} from './config';
export async function publicContentMetadata({api,path,brand,article=false}:{api:string;path:string;brand:PublicBrand;article?:boolean}){
 if(path.split('/').some(part=>part.startsWith('preview-')))return {robots:PRIVATE_ROBOTS};
 const response=await publicSeoApi(api);const row=(response?.data??response) as Record<string,unknown>|null;
 if(!row||row.isSimulation===true||row.isDemo===true)return {robots:PRIVATE_ROBOTS};
 const title=String(row.title||row.name||'Informasi');
 const description=String(row.shortDescription||row.description||row.content||title);
 const image=typeof (row.image??row.thumbnailUrl)==='string'?String(row.image??row.thumbnailUrl):undefined;
 const date=(value:unknown)=>typeof value==='string'&&!Number.isNaN(Date.parse(value))?new Date(value).toISOString():undefined;
 return publicPageMetadata({path,brand,title,description,image,article,publishedTime:date(row.newsDate??row.createdAt),modifiedTime:date(row.updatedAt)});
}
