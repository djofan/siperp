import assert from 'node:assert/strict';
import test from 'node:test';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import vm from 'node:vm';
const require=createRequire(import.meta.url),ts=require('typescript');

function layout(session){
 const loaded={exports:{}};
 const source=ts.transpileModule(readFileSync('app/admin/layout.tsx','utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,jsx:ts.JsxEmit.ReactJSX}}).outputText;
 vm.runInNewContext(source,{exports:loaded.exports,require:id=>{
  if(id==='@/lib/auth')return {getSession:async()=>session};
  if(id==='next/navigation')return {redirect:path=>{throw Error('redirect:'+path);}};
  if(id==='@/components/admin-shell/ModuleTransition')return {ModuleTransition:()=>null};
  return require(id);
 }});
 return loaded.exports.default;
}

test('all admin pages redirect an authenticated contributor session to its own dashboard',async()=>{
 await assert.rejects(layout({panelRedirect:'/lazsip/kontributor'})({children:'private admin'}),/redirect:\/lazsip\/kontributor/);
});

test('ordinary staff and unauthenticated admin login keep their existing route guards',async()=>{
 for(const session of [null,{panelRedirect:null},{panelRedirect:'/admin/keuangan'}]){
  const result=await layout(session)({children:'existing guard'});
  assert.equal(result.props.children,'existing guard');
 }
});
