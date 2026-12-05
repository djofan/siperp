import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync,existsSync} from 'node:fs';
import {resolve,dirname} from 'node:path';
import {createRequire} from 'node:module';
const require=createRequire(import.meta.url),ts=require('typescript');

function load(file,cache=new Map()){
 file=resolve(file);if(cache.has(file))return cache.get(file);
 const exports={};cache.set(file,exports);
 const js=ts.transpileModule(readFileSync(file,'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022,jsx:ts.JsxEmit.ReactJSX,esModuleInterop:true}}).outputText;
 new Function('require','exports',js)(id=>{
  if(id==='server-only')return {};
  if(id==='@/lib/session')return {SESSION_COOKIE_NAME:'sip_session',verifySessionToken:async()=>null};
  if(id==='next/headers')return {headers:async()=>new Headers({host:'lazsip.or.id'})};
  if(id.startsWith('.')||id.startsWith('@/')){
   const path=id.startsWith('@/')?resolve(id.slice(2)):resolve(dirname(file),id);
   return load(existsSync(path+'.ts')?path+'.ts':path+'.tsx',cache);
  }
  return require(id);
 },exports);return exports;
}
const sites=load('lib/public-sites.ts');
const previous={...process.env};
test.afterEach(()=>{
 for(const key of ['NEXT_PUBLIC_PUBLIC_DOMAINS_ENABLED','NEXT_PUBLIC_SITE_URL','SITE_URL','SEO_INDEXING_ENABLED','VERCEL_ENV']){
  if(previous[key]===undefined)delete process.env[key];else process.env[key]=previous[key];
 }
});
function enable(){process.env.NEXT_PUBLIC_PUBLIC_DOMAINS_ENABLED='true';process.env.NEXT_PUBLIC_SITE_URL='https://erp.lazsip.or.id';}

test('multi-domain support is off until explicitly enabled; existing ERP links and canonical stay unchanged',async()=>{
 delete process.env.NEXT_PUBLIC_PUBLIC_DOMAINS_ENABLED;
 assert.equal(sites.publicHref('/lazsip/zakat?ref=KEEP#form'),'/lazsip/zakat?ref=KEEP#form');
 assert.deepEqual(sites.publicSiteRoute('lazsip.or.id','/','GET'),{type:'next'});
 assert.equal(sites.canonicalPublicUrl('/lazsip/zakat?ref=DROP#form'),'https://erp.lazsip.or.id/lazsip/zakat');
 assert.deepEqual(sites.publicSiteRewrites(),[]);
 const rules=await load('next.config.ts').default.rewrites();
 assert.equal(rules.beforeFiles.some(rule=>rule.has?.some(h=>h.type==='host')),false);
 assert.ok(rules.beforeFiles.some(rule=>rule.source==='/api/:path*'));
});
test('public link renders the canonical public destination while preserving normal link props',()=>{
 enable();const React=require('react');const {renderToStaticMarkup}=require('react-dom/server');
 const PublicLink=load('components/public-site/PublicLink.tsx').default;
 const html=renderToStaticMarkup(React.createElement(PublicLink,{href:'/lazsip/zakat?ref=KEEP#form','aria-label':'Bayar zakat',className:'cta',prefetch:false},'Bayar'));
 assert.match(html,/href="https:\/\/lazsip.or.id\/zakat\?ref=KEEP#form"/);
 assert.match(html,/aria-label="Bayar zakat"/);assert.match(html,/class="cta"/);
});
test('public metadata uses separate roots and clean canonical while visitor links retain referral and fragments',()=>{
 enable();const {publicPageMetadata}=load('lib/seo/config.ts');
 assert.equal(publicPageMetadata({path:'/lazsip',title:'LAZSIP',description:'Informasi zakat',brand:'lazsip'}).alternates.canonical,'https://lazsip.or.id/');
 assert.equal(sites.canonicalPublicUrl('/kontak?utm=x#footer'),'https://insanpeduli.org/kontak');
 assert.equal(sites.canonicalPublicUrl('/lazsip/artikel/a?ref=x#top'),'https://lazsip.or.id/artikel/a');
 assert.equal(sites.canonicalPublicUrl('/academy'),'https://erp.lazsip.or.id/academy');
 const {organizationGraph,publicContentGraph}=load('lib/seo/structured-data.ts');
 const organization=organizationGraph('lazsip');assert.equal(organization.url,'https://lazsip.or.id/');
 assert.equal(organization.parentOrganization['@id'],'https://insanpeduli.org/#organization');
 const graph=publicContentGraph({brand:'lazsip',path:'/lazsip/artikel/a?ref=DROP',title:'Artikel',description:'Panduan zakat',article:true,listPath:'/lazsip/artikel',listTitle:'Artikel'});
 assert.equal(graph['@graph'][0].url,'https://lazsip.or.id/artikel/a');
 assert.equal(graph['@graph'][1].itemListElement[1].item,'https://lazsip.or.id/artikel');
 assert.equal(sites.publicHref('/lazsip/zakat?ref=KEEP&refToken=TOKEN#form'),'https://lazsip.or.id/zakat?ref=KEEP&refToken=TOKEN#form');
 assert.equal(sites.publicHref('/admin/login'),'https://erp.lazsip.or.id/admin/login');
 assert.equal(sites.publicHref('/lazsip/kontributor/masuk'),'https://erp.lazsip.or.id/lazsip/kontributor/masuk');
 for(const path of ['/api/health','/payment/checkout/test','/uploads/lazsip/photo.webp','#donasi','mailto:info@example.test','https://external.test/'])assert.equal(sites.publicHref(path),path);
});
test('host routing selects LAZSIP root and subpages without confusing identically named SIP pages',()=>{
 enable();
 for(const [path,internal] of [['/','/lazsip'],['/berita/id','/lazsip/berita/id'],['/kontak','/lazsip/kontak'],['/zakat','/lazsip/zakat']]){
  assert.deepEqual(sites.publicSiteRoute('lazsip.or.id:3109',path,'GET'),{type:'rewrite',path:internal});
 }
 assert.deepEqual(sites.publicSiteRoute('insanpeduli.org','/kontak','GET'),{type:'next'});
 assert.deepEqual(sites.publicSiteRoute('erp.lazsip.or.id','/kontak','GET'),{type:'redirect',path:'https://insanpeduli.org/kontak'});
 assert.deepEqual(sites.publicSiteRoute('lazsip.or.id','/lazsip/zakat','GET'),{type:'redirect',path:'https://lazsip.or.id/zakat'});
 assert.deepEqual(sites.publicSiteRoute('www.lazsip.or.id','/','GET'),{type:'redirect',path:'https://lazsip.or.id/'});
});
test('operational modules, PWA, uploads, payment and API are never rewritten into public content',()=>{
 enable();
 for(const path of ['/api/lazsip/donations','/payment/checkout/id','/uploads/lazsip/p.webp','/lazsip/r/CODE','/lazsip/kontributor/masuk','/lazsip/affiliator/masuk','/robots.txt','/sitemap.xml']){
  assert.deepEqual(sites.publicSiteRoute('lazsip.or.id',path,'GET'),{type:'next'},path);
 }
 assert.deepEqual(sites.publicSiteRoute('lazsip.or.id','/academy-app/login','GET'),{type:'redirect',path:'https://erp.lazsip.or.id/academy-app/login'});
 for(const method of ['POST','PUT','DELETE'])assert.deepEqual(sites.publicSiteRoute('insanpeduli.org','/lazsip/zakat',method),{type:'next'});
 assert.deepEqual(sites.publicSiteRoute('lazsip.or.id','/zakat','POST'),{type:'rewrite',path:'/lazsip/zakat'});
});
test('unknown/spoofed hosts never become redirect or metadata targets',()=>{
 enable();
 for(const host of ['lazsip.or.id.evil.test','evil.test','lazsip.or.id@evil.test','lazsip.or.id,evil.test','lazsip.or.id/path',null]){
  assert.equal(sites.publicOriginForHost(host),null);
  assert.deepEqual(sites.publicSiteRoute(host,'/','GET'),{type:'next'});
 }
 assert.throws(()=>sites.canonicalPublicUrl('https://evil.test/berita'),/domain situs/);
 assert.equal(new URL(sites.canonicalPublicUrl('/lazsip/zakat//evil.test')).origin,'https://lazsip.or.id');
 assert.equal(new URL(sites.publicHref('/lazsip/zakat//evil.test?ref=KEEP')).origin,'https://lazsip.or.id');
 process.env.NEXT_PUBLIC_SITE_URL='https://lazsip.or.id';assert.throws(()=>sites.erpOrigin(),/ERP/);
});
test('each sitemap contains only its own canonical origin, excluding all private and preview content',()=>{
 enable();const {sitemapXml}=load('lib/seo/sitemap.ts');
 const fixture={modules:['sip','lazsip','academy'],current_page:1,last_page:1,total:8,data:['/berita/sip-one','/lazsip/artikel/laz-one?ref=secret','/academy/program','/lazsip/kontributor','/admin','https://evil.test/a','/lazsip/berita/preview-secret','/payment/checkout/id'].map(path=>({path,lastModified:null}))};
 for(const origin of [...Object.values(sites.PUBLIC_SITE_ORIGINS),sites.erpOrigin()]){
  const xml=sitemapXml(fixture,origin);const urls=[...xml.matchAll(/<loc>(.*?)<\/loc>/g)].map(m=>m[1]);
  assert.ok(urls.length>0);assert.ok(urls.every(url=>new URL(url).origin===origin));
  assert.doesNotMatch(xml,/secret|\/kontributor|\/admin|evil.test|\/payment/);
 }
});
test('sitemap and robots use the allowlisted request host, including a blocked unknown host',async()=>{
 enable();process.env.SEO_INDEXING_ENABLED='true';delete process.env.VERCEL_ENV;
 const original=globalThis.fetch;globalThis.fetch=async()=>({ok:true,status:200,json:async()=>({modules:['sip','lazsip'],data:[],current_page:1,last_page:1,total:0})});
 try{
  const {GET}=load('app/sitemap.xml/route.ts');
  for(const host of ['lazsip.or.id','insanpeduli.org','erp.lazsip.or.id']){
   const response=await GET(new Request('http://localhost/sitemap.xml',{headers:{host}}));assert.equal(response.status,200);
   assert.ok((await response.text()).includes(`https://${host}/sitemaps/1.xml`));
  }
  assert.equal((await GET(new Request('http://localhost/sitemap.xml',{headers:{host:'evil.test'}}))).status,404);
  const robots=await load('app/robots.ts').default();assert.equal(robots.sitemap,'https://lazsip.or.id/sitemap.xml');
 }finally{globalThis.fetch=original;}
});
test('TLS public rewrites stay relative in Next config while Proxy retains redirects and account guards',async()=>{
 enable();const {NextRequest}=require('next/server');const {proxy}=load('proxy.ts');
 const req=(path,host)=>new NextRequest('http://127.0.0.1:3109'+path,{headers:{host,'x-forwarded-host':'evil.test','x-siperp-academy-surface':'forged'}});
 let response=await proxy(req('/zakat?ref=KEEP','lazsip.or.id'));
 assert.equal(response.headers.get('x-middleware-rewrite'),null);
 assert.equal(response.headers.get('x-middleware-next'),'1');
 const tlsRequest=new NextRequest('https://127.0.0.1:3109/zakat?ref=KEEP',{headers:{host:'lazsip.or.id','x-forwarded-proto':'https'}});
 response=await proxy(tlsRequest);assert.equal(response.headers.get('x-middleware-rewrite'),null);
 response=await proxy(new NextRequest('https://127.0.0.1:3109/zakat',{method:'POST',headers:{host:'lazsip.or.id','x-forwarded-proto':'https'}}));
 assert.equal(response.headers.get('x-middleware-rewrite'),null);assert.equal(response.headers.get('location'),null);
 const rewrites=(await load('next.config.ts').default.rewrites()).beforeFiles;
 const publicRules=rewrites.filter(r=>r.has?.some(h=>h.type==='host'));
 for(const [source,destination] of [['/','/lazsip'],['/zakat/:path*','/lazsip/zakat/:path*'],['/kontak/:path*','/lazsip/kontak/:path*'],['/artikel/:path*','/lazsip/artikel/:path*']]){
  const rule=publicRules.find(r=>r.source===source);assert.equal(rule?.destination,destination);
 }
 for(const rule of publicRules){
  assert.ok(rule.destination.startsWith('/lazsip')&&!rule.destination.includes('://'));
  const hostPattern=new RegExp('^'+rule.has.find(h=>h.type==='host').value+'$');
  assert.ok(hostPattern.test('lazsip.or.id'));assert.ok(hostPattern.test('www.lazsip.or.id'));
  for(const host of ['erp.lazsip.or.id','insanpeduli.org','lazsip.or.id.evil.test'])assert.equal(hostPattern.test(host),false);
  assert.doesNotMatch(rule.source,/api|admin|academy|payment|uploads/);
 }
 response=await proxy(req('/lazsip/zakat?ref=KEEP','erp.lazsip.or.id'));assert.equal(response.headers.get('location'),'https://lazsip.or.id/zakat?ref=KEEP');
 response=await proxy(req('/admin','erp.lazsip.or.id'));assert.equal(response.status,307);assert.match(response.headers.get('location'),/\/admin\/login/);
 response=await proxy(req('/academy-app/login','erp.lazsip.or.id'));assert.equal(response.headers.get('x-middleware-request-x-siperp-academy-surface'),'app');
});
test('public routing never excludes existing admin guards or Academy surface headers based on a file suffix',()=>{
 const {config}=load('proxy.ts');const {unstable_doesMiddlewareMatch}=require('next/experimental/testing/server');
 for(const url of ['/admin','/admin/lazsip/berita/item.js','/admin/akun-modul/a.svg','/academy/sw.js','/academy-app/sw.js','/','/kontak','/sitemap.xml']){
  assert.equal(unstable_doesMiddlewareMatch({config,url}),true,url);
 }
 for(const url of ['/_next/static/chunk.js','/uploads/lazsip/photo.webp','/api/health'])assert.equal(unstable_doesMiddlewareMatch({config,url}),false,url);
});
