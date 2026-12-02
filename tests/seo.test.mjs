import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync, existsSync} from 'node:fs';
import {createRequire} from 'node:module';
import {resolve, dirname} from 'node:path';

const require=createRequire(import.meta.url), ts=require('typescript');
const cache=new Map();
function load(file){
  file=resolve(file);if(cache.has(file))return cache.get(file);
  const exports={};cache.set(file,exports);
  const source=ts.transpileModule(readFileSync(file,'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022,jsx:ts.JsxEmit.ReactJSX}}).outputText;
  new Function('require','exports',source)(name=>{
    if(name==='server-only')return {};
    if(name.startsWith('@/')||name.startsWith('.')){
      const target=name.startsWith('@/')?resolve(name.slice(2)):resolve(dirname(file),name);
      return load(existsSync(target+'.ts')?target+'.ts':target+'.tsx');
    }
    return require(name);
  },exports);
  return exports;
}
const config=load('lib/seo/config.ts');
const {PUBLIC_SEO_PAGES}=load('lib/seo/pages.ts');
const {isPrivateSeoPath}=load('lib/seo/policy.ts');

test('all public SEO entries have unique titles, descriptions, canonical URLs and stay outside private routes',()=>{
  const titles=new Set();
  for(const [path,page] of Object.entries(PUBLIC_SEO_PAGES)){
    assert.equal(isPrivateSeoPath(path),false,path);
    const meta=config.publicPageMetadata({path,...page});
    assert.equal(new URL(meta.alternates.canonical).pathname,path);
    assert.ok(meta.description.length>30,path);
    assert.equal(titles.has(meta.title.absolute),false,path);titles.add(meta.title.absolute);
    assert.ok(meta.openGraph.images[0].url.startsWith('http'));
  }
  for(const path of ['/admin/bantuan','/api/seo/sitemap','/lazsip/kontributor','/academy/program/zakat/pelajaran','/payment/receipt'])assert.ok(isPrivateSeoPath(path),path);
  assert.equal(PUBLIC_SEO_PAGES['/lazsip/kegiatan'],undefined);
  assert.equal(PUBLIC_SEO_PAGES['/lazsip/transparansi'],undefined);
});

test('canonical drops referrals and anchors, and staging can disable indexing',()=>{
  const input={path:'/lazsip/zakat?ref=private#form',title:'Bayar zakat',description:'Informasi pembayaran zakat online',brand:'lazsip'};
  assert.ok(config.publicPageMetadata(input).alternates.canonical.endsWith('/lazsip/zakat'));
  const old=process.env.SEO_INDEXING_ENABLED;
  try{process.env.SEO_INDEXING_ENABLED='false';assert.equal(config.publicPageMetadata(input).robots.index,false);}
  finally{if(old===undefined)delete process.env.SEO_INDEXING_ENABLED;else process.env.SEO_INDEXING_ENABLED=old;}
 assert.throws(()=>config.publicPageMetadata({...input,path:'https://other.example/private'}),/domain situs/);
});

test('indexing requires explicit opt in and remains disabled for previews',()=>{
 const previous={indexing:process.env.SEO_INDEXING_ENABLED,vercel:process.env.VERCEL_ENV};
 try{
  delete process.env.SEO_INDEXING_ENABLED;delete process.env.VERCEL_ENV;
  assert.equal(config.indexingEnabled(),false);
  process.env.SEO_INDEXING_ENABLED='true';assert.equal(config.indexingEnabled(),true);
  process.env.VERCEL_ENV='preview';assert.equal(config.indexingEnabled(),false);
  process.env.SEO_INDEXING_ENABLED='false';delete process.env.VERCEL_ENV;assert.equal(config.indexingEnabled(),false);
 }finally{
  for(const [key,value] of [['SEO_INDEXING_ENABLED',previous.indexing],['VERCEL_ENV',previous.vercel]]){
   if(value===undefined)delete process.env[key];else process.env[key]=value;
  }
 }
});

test('sitemap emits active modules only, escapes XML, removes duplicates and never invents modification dates',()=>{
  const {sitemapXml}=load('lib/seo/sitemap.ts');
  const xml=sitemapXml({modules:['lazsip'],current_page:1,data:[{path:'/lazsip',lastModified:null},{path:'/lazsip/artikel/a&z',lastModified:null}]});
  assert.equal((xml.match(/<loc>[^<]*\/lazsip<\/loc>/g)||[]).length,1);
  assert.ok(xml.includes('a&amp;z'));assert.ok(!xml.includes('<lastmod>'));assert.ok(!xml.includes('/sarsip'));
});

test('sitemap strips tracking parameters, rejects private/external/preview paths and deduplicates canonical URLs',()=>{
 const {sitemapXml}=load('lib/seo/sitemap.ts');
 const data=['/lazsip/artikel/public?ref=secret#form','/lazsip/artikel/public?utm_source=test','/admin/keuangan','/api/auth/me','/academy/program/zakat/lesson','/lazsip/kontributor','/sarsip/berita/preview-demo','https://other.example/content','//other.example/content'].map(path=>({path,lastModified:null}));
 const xml=sitemapXml({modules:[],current_page:2,data});
 assert.equal((xml.match(/<url>/g)||[]).length,1);
 assert.ok(xml.includes('/lazsip/artikel/public</loc>'));
 assert.doesNotMatch(xml,/secret|utm_|other\.example|\/admin\/|\/api\/|\/kontributor|preview-demo/);
});

test('a full dynamic page plus every static module stays within 1000 URLs',async()=>{
 const {sitemapData,sitemapXml,SITEMAP_PAGE_SIZE}=load('lib/seo/sitemap.ts');
 const original=globalThis.fetch;
 const page={modules:[...new Set(Object.values(PUBLIC_SEO_PAGES).map(p=>p.brand))],current_page:1,last_page:2,total:SITEMAP_PAGE_SIZE+1,data:Array.from({length:SITEMAP_PAGE_SIZE},(_,i)=>({path:`/lazsip/artikel/article-${i}`,lastModified:null}))};
 globalThis.fetch=async(url,options)=>{assert.equal(new URL(url).searchParams.get('per_page'),String(SITEMAP_PAGE_SIZE));assert.equal(options.headers.Authorization,undefined);assert.equal(options.headers.Cookie,undefined);return {ok:true,status:200,json:async()=>page};};
 try{
  const data=await sitemapData();assert.equal((sitemapXml(data).match(/<url>/g)||[]).length,1000);
  assert.throws(()=>sitemapXml({...page,data:[...page.data,{path:'/lazsip/artikel/overflow',lastModified:null}]}),/batas/);
 }finally{globalThis.fetch=original;}
});

test('disabled indexing produces an empty sitemap without calling the backend, and backend failure is temporary',async()=>{
 const index=load('app/sitemap.xml/route.ts');const child=load('app/sitemaps/[page]/route.ts');
 const old=process.env.SEO_INDEXING_ENABLED;const vercel=process.env.VERCEL_ENV;const original=globalThis.fetch;
 let calls=0;globalThis.fetch=async()=>{calls++;throw Error('fixture backend unavailable');};
 try{
  delete process.env.VERCEL_ENV;process.env.SEO_INDEXING_ENABLED='false';
  let response=await index.GET();assert.equal(response.status,200);assert.match(response.headers.get('content-type'),/xml/);assert.doesNotMatch(await response.text(),/<sitemap>/);assert.equal(calls,0);
  response=await child.GET(new Request('http://localhost/sitemaps/1.xml'),{params:Promise.resolve({page:'1.xml'})});assert.equal(response.status,404);assert.equal(calls,0);
  process.env.SEO_INDEXING_ENABLED='true';response=await index.GET();assert.equal(response.status,503);assert.equal(response.headers.get('retry-after'),'300');assert.equal(response.headers.get('cache-control'),'no-store');
  response=await child.GET(new Request('http://localhost/sitemaps/1.xml'),{params:Promise.resolve({page:'1.xml'})});assert.equal(response.status,503);
  globalThis.fetch=async()=>({ok:true,status:200,json:async()=>({data:[],modules:[]})});response=await index.GET();assert.equal(response.status,503);
 }finally{
  globalThis.fetch=original;
  for(const [key,value] of [['SEO_INDEXING_ENABLED',old],['VERCEL_ENV',vercel]]){if(value===undefined)delete process.env[key];else process.env[key]=value;}
 }
});

test('JSON-LD safely renders admin-authored strings without closing the script tag',()=>{
  const {StructuredData}=load('components/seo/StructuredData.tsx');
  const result=StructuredData({data:{name:'</script><script>alert(1)</script>'}});
  const serialized=result.props.dangerouslySetInnerHTML.__html;
  assert.ok(!serialized.includes('</script>'));
  assert.equal(JSON.parse(serialized).name,'</script><script>alert(1)</script>');
});

test('public content metadata skips previews and simulation records without exposing admin data',async()=>{
  const {publicContentMetadata}=load('lib/seo/content.ts');
  let calls=0;const original=globalThis.fetch;
  globalThis.fetch=async(_url,options)=>{calls++;assert.equal(options.headers.Authorization,undefined);assert.equal(options.headers.Cookie,undefined);return {ok:true,status:200,json:async()=>({data:{title:'Uji',isSimulation:true}})};};
  try{
    const input={api:'sarsip/entries/preview-test',path:'/sarsip/berita/preview-test',brand:'sarsip'};
    assert.equal((await publicContentMetadata(input)).robots.index,false);assert.equal(calls,0);
    assert.equal((await publicContentMetadata({...input,path:'/sarsip/berita/real'})).robots.index,false);assert.equal(calls,1);
  }finally{globalThis.fetch=original;}
});
