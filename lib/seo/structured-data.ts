import {ORGANIZATION_CONTACT} from '@/lib/organization-contact';
import {absoluteUrl,SEO_BRANDS,textExcerpt,type PublicBrand} from './config';
export function organizationGraph(brand:PublicBrand,contact?:{address?:string;email?:string;phone?:string}){
 const info=SEO_BRANDS[brand];const id=absoluteUrl(info.home)+'#organization';
 return {'@context':'https://schema.org','@type':brand==='academy'?'EducationalOrganization':'Organization','@id':id,name:info.name,url:absoluteUrl(info.home),logo:absoluteUrl(info.logo),description:info.description,
  ...(brand==='sip'||brand==='lazsip'?{email:contact?.email||ORGANIZATION_CONTACT.email,telephone:contact?.phone||ORGANIZATION_CONTACT.phone,address:{'@type':'PostalAddress',streetAddress:contact?.address||ORGANIZATION_CONTACT.address,...(!contact?.address||contact.address===ORGANIZATION_CONTACT.address?{addressLocality:'Cileungsi, Kabupaten Bogor',addressRegion:'Jawa Barat',postalCode:'16820'}:{}),addressCountry:'ID'}}:{}),
  ...(brand!=='sip'?{parentOrganization:{'@id':absoluteUrl('/')+'#organization'}}:{}),
 };
}
export function publicContentGraph({brand,path,title,description,image,author,published,modified,article=false,listPath,listTitle}:{brand:PublicBrand;path:string;title:string;description:string;image?:string|null;author?:string|null;published?:Date|string|null;modified?:Date|string|null;article?:boolean;listPath:string;listTitle:string}){
 const info=SEO_BRANDS[brand];const url=absoluteUrl(path);const iso=(d:Date|string|null|undefined)=>d&&!Number.isNaN(new Date(d).getTime())?new Date(d).toISOString():undefined;
 return {'@context':'https://schema.org','@graph':[
  {'@type':article?'Article':'WebPage','@id':url+'#content',url,name:title,...(article?{headline:title}:{}),description:textExcerpt(description,300),inLanguage:'id-ID',mainEntityOfPage:url,
   publisher:{'@type':'Organization','@id':absoluteUrl(info.home)+'#organization',name:info.name,url:absoluteUrl(info.home)},
   ...(image?{image:absoluteUrl(image)}:{}),...(article?{datePublished:iso(published),dateModified:iso(modified),author:author?{'@type':'Person',name:author}:{'@type':'Organization',name:info.name}}:{})},
  {'@type':'BreadcrumbList',itemListElement:[{name:info.name,item:absoluteUrl(info.home)},{name:listTitle,item:absoluteUrl(listPath)},{name:title,item:url}].map((item,index)=>({'@type':'ListItem',position:index+1,...item}))},
 ]};
}
