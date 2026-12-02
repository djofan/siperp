import type { Metadata } from 'next';

export type PublicBrand='sip'|'lazsip'|'sarsip'|'academy'|'tanwir'|'ojol'|'teknisi';
export const SEO_BRANDS:Record<PublicBrand,{name:string;home:string;logo:string;description:string}>={
 sip:{name:'Solidaritas Insan Peduli',home:'/',logo:'/sip-logo.png',description:'Kenali Solidaritas Insan Peduli: program sosial, bantuan kemanusiaan, berita dan laporan penyaluran untuk masyarakat.'},
 lazsip:{name:'LAZSIP',home:'/lazsip',logo:'/lazsip-logo.png',description:'LAZSIP, Lembaga Amil Zakat Solidaritas Insan Peduli di Cileungsi, Kabupaten Bogor. Bayar zakat, infak, sedekah dan donasi online.'},
 sarsip:{name:'SARSIP',home:'/sarsip',logo:'/sarsip-logo.png',description:'Tim SAR Solidaritas Insan Peduli: pencarian, pertolongan, bantuan kemanusiaan, berita lapangan dan campaign donasi.'},
 academy:{name:'Insan Academy',home:'/academy',logo:'/academy/logo-mark.webp',description:'Belajar bersama Insan Academy LAZSIP melalui program pendidikan, materi pembelajaran dan informasi kelas yang tersedia.'},
 tanwir:{name:'Tanwir Qurani',home:'/tanwir',logo:'/sip-logo.png',description:'Informasi program pembinaan dan pembelajaran Al-Qur’an Tanwir Qurani dari Solidaritas Insan Peduli.'},
 ojol:{name:'Ojol Mengaji',home:'/ojol',logo:'/sip-logo.png',description:'Kenali program Ojol Mengaji: kegiatan belajar Al-Qur’an dan pembinaan untuk pengemudi ojek online bersama Solidaritas Insan Peduli.'},
 teknisi:{name:'Teknisi HP SIP',home:'/teknisi',logo:'/sip-logo.png',description:'Informasi layanan servis HP dan tim teknisi SIP. Temukan informasi layanan dan cara memantau perbaikan perangkat Anda.'},
};
export function siteOrigin():string{
 const url=new URL(process.env.NEXT_PUBLIC_SITE_URL||process.env.SITE_URL||'https://erp.lazsip.or.id');
 if(!['https:','http:'].includes(url.protocol)||url.username||url.password)throw Error('SITE_URL harus berupa origin HTTP(S) publik tanpa kredensial.');
 return url.origin;
}
export function absoluteUrl(path:string):string{return new URL(path,siteOrigin()).href;}
export function canonicalUrl(path:string):string{
 const origin=siteOrigin();const url=new URL(path,origin);
 if(url.origin!==origin||url.username||url.password)throw Error('Canonical harus berada di domain situs sendiri.');
 url.search='';url.hash='';return url.href;
}
export function indexingEnabled(){return process.env.SEO_INDEXING_ENABLED==='true'&&process.env.VERCEL_ENV!=='preview';}
export const PRIVATE_ROBOTS={index:false,follow:false,noarchive:true} as const;
export function textExcerpt(value:string,max=165):string{
 const clean=value.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,' ').replace(/<[^>]+>/g,' ').replace(/\[([^\]]+)\]\([^)]+\)/g,'$1').replace(/[#*_>`]/g,'').replace(/&nbsp;|&#160;/gi,' ').replace(/&amp;/gi,'&').replace(/\s+/g,' ').trim();
 if(clean.length<=max)return clean;
 const part=clean.slice(0,max-1);const boundary=part.lastIndexOf(' ');return (boundary>max*.6?part.slice(0,boundary):part)+'…';
}
export function publicPageMetadata({path,title,description,brand='sip',image,article=false,publishedTime,modifiedTime,noindex=false}:{path:string;title:string;description:string;brand?:PublicBrand;image?:string|null;article?:boolean;publishedTime?:string;modifiedTime?:string;noindex?:boolean}):Metadata{
 const info=SEO_BRANDS[brand];const canonical=canonicalUrl(path);const fullTitle=title.includes(info.name)?title:`${title} | ${info.name}`;
 const imageUrl=image&&/^(?:\/|https?:\/\/)/.test(image)?absoluteUrl(image):absoluteUrl(info.logo);
 return {title:{absolute:fullTitle},description:textExcerpt(description),alternates:{canonical},
  robots:noindex||!indexingEnabled()?PRIVATE_ROBOTS:{index:true,follow:true,googleBot:{index:true,follow:true,'max-image-preview':'large','max-snippet':-1,'max-video-preview':-1}},
  openGraph:{type:article?'article':'website',url:canonical,title:fullTitle,description:textExcerpt(description),siteName:info.name,locale:'id_ID',images:[{url:imageUrl,alt:title}],...(article?{publishedTime,modifiedTime}:{})},
  twitter:{card:'summary_large_image',title:fullTitle,description:textExcerpt(description),images:[imageUrl]},
 };
}
