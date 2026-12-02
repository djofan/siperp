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
});

test('sitemap emits active modules only, escapes XML, removes duplicates and never invents modification dates',()=>{
  const {sitemapXml}=load('lib/seo/sitemap.ts');
  const xml=sitemapXml({modules:['lazsip'],current_page:1,data:[{path:'/lazsip',lastModified:null},{path:'/lazsip/artikel/a?x=1&y=2',lastModified:null}]});
  assert.equal((xml.match(/<loc>[^<]*\/lazsip<\/loc>/g)||[]).length,1);
  assert.ok(xml.includes('&amp;y=2'));assert.ok(!xml.includes('<lastmod>'));assert.ok(!xml.includes('/sarsip'));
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
