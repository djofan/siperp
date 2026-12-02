import 'server-only';
import {cache} from 'react';
export const publicSeoApi=cache(async(path:string):Promise<Record<string,unknown>|null>=>{
 const base=(process.env.LARAVEL_API_URL||'http://127.0.0.1:8000/api/v1').replace(/\/$/,'');
 // Intentionally omit cookies/Authorization so preview/admin access cannot leak into SEO.
 const response=await fetch(`${base}/${path}`,{headers:{Accept:'application/json'},cache:'no-store'});
 if(response.status===404)return null;
 if(!response.ok)throw Error(`Layanan SEO publik belum tersedia (${response.status}).`);
 return response.json();
});
