import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import ts from 'typescript';
import ExcelJS from 'exceljs';
const require=createRequire(import.meta.url);
const contracts={exports:{}};new Function('exports',ts.transpileModule(readFileSync('contracts/modules/bantuan.ts','utf8'),{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.CommonJS}}).outputText)(contracts.exports);
const context={exports:{},require:(name)=>name==='@/contracts/modules/bantuan'?contracts.exports:require(name),Date};
new Function('exports','require',ts.transpileModule(readFileSync('modules/bantuan/report-workbook.ts','utf8'),{compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.CommonJS}}).outputText)(context.exports,context.require);
test('Excel preserves identifiers, numeric totals, private labels and filterable columns',async()=>{
 const bytes=await context.exports.reportWorkbook([{number:'BNT-TEST',name:'=not a formula',nik:'0123456789012345',phone:'081234567890',status:'completed',amount:1500000,paidAmount:1400000,source:'online'}],'November 2026');
 const workbook=new ExcelJS.Workbook();await workbook.xlsx.load(bytes);
 const rows=workbook.getWorksheet('Rincian pengajuan');assert.equal(rows.getCell('C2').value,'0123456789012345');assert.equal(rows.getCell('B2').value,'=not a formula');assert.equal(rows.getCell('S2').value,1500000);assert.equal(rows.getCell('L2').value,'Selesai');assert.ok(rows.autoFilter);assert.equal(workbook.getWorksheet('Ringkasan').getCell('B6').value,1400000);
});

test('recap retains applicant columns and explicitly labels process, outcome and handover date',async()=>{
 const rows=['completed','rejected_t1','needs_data','fund_approved','cancelled','returned'].map((status,i)=>({number:'BNT-'+i,name:'Pemohon '+i,address:'Alamat lengkap',problem:'Kebutuhan biaya',reporterName:i===0?'Pelapor contoh':null,status,createdAt:'2026-11-03',amount:1000000}));
 const logo='data:image/png;base64,'+readFileSync('public/lazsip-logo.png').toString('base64');
 const book=new ExcelJS.Workbook();await book.xlsx.load(await context.exports.reportWorkbook(rows,'November 2026',logo));
 const sheet=book.worksheets[0];assert.equal(sheet.name,'Rekap permohonan');assert.equal(sheet.getCell('C6').value,'PEMOHON (MUSTAHIK)');assert.equal(sheet.getCell('E6').value,'MASALAH YANG DIHADAPI');assert.equal(sheet.getCell('F8').value,'Pelapor contoh');
 assert.equal(sheet.getCell('G8').value,'Selesai');assert.equal(sheet.getCell('H8').value,'Sudah diserahkan');assert.equal(sheet.getCell('H9').value,'Tidak dibantu (ditolak)');assert.equal(sheet.getCell('H10').value,'Menunggu kelengkapan');
 assert.equal(sheet.getCell('G11').value,'Siap dicairkan');assert.equal(sheet.getCell('H11').value,'Dalam proses');assert.equal(sheet.getCell('I11').value,'Belum diserahkan');assert.equal(sheet.getCell('H12').value,'Dibatalkan');assert.equal(sheet.getCell('H13').value,'Dana dikembalikan');
 assert.ok(sheet.getCell('B8').value instanceof Date);assert.equal(sheet.views[0].ySplit,7);assert.equal(sheet.getImages().length,1);assert.equal(sheet.pageSetup.orientation,'landscape');assert.equal(sheet.pageSetup.printTitlesRow,'1:7');assert.notEqual(sheet.getCell('G8').dataValidation?.type,'list');
 const empty=new ExcelJS.Workbook();await empty.xlsx.load(await context.exports.reportWorkbook([],''));assert.match(empty.worksheets[0].getCell('D8').value,/Tidak ada pengajuan/);
});


test('every workflow status is explicit in recap and detail, including unknown legacy values',async()=>{
 const statuses=[...Object.keys(contracts.exports.bantuanStatuses),'legacy_unknown','',null];
 const rows=statuses.map((status,index)=>({number:'BNT-'+index,name:'Pemohon contoh',status,createdAt:'2026-11-01',completedAt:status==='completed'?'2026-11-20':null,amount:0,paidAmount:null,income:'50.000 sampai 60.000'}));
 const book=new ExcelJS.Workbook();await book.xlsx.load(await context.exports.reportWorkbook(rows,'Semua tahap'));
 const recap=book.getWorksheet('Rekap permohonan'),detail=book.getWorksheet('Rincian pengajuan');
 for(let index=0;index<rows.length;index++){
  const r=rows[index];assert.ok(recap.getCell(index+8,7).value,'Missing process '+r.status);assert.ok(recap.getCell(index+8,8).value,'Missing outcome '+r.status);assert.ok(detail.getCell(index+2,12).value);
  if(r.status==='completed'){assert.equal(recap.getCell(index+8,9).value.toISOString().slice(0,10),'2026-11-20');assert.equal(recap.getCell(index+8,8).value,'Sudah diserahkan');}
  else assert.notEqual(recap.getCell(index+8,8).value,'Sudah diserahkan');
 }
 const disbursed=statuses.indexOf('disbursed');assert.equal(recap.getCell(disbursed+8,8).value,'Belum diserahkan');
 assert.equal(detail.getCell('S2').value,0);assert.equal(detail.getCell('T2').value,'Belum dilaporkan');assert.equal(detail.getCell('P2').value,'50.000 sampai 60.000');
 assert.equal(detail.getCell('X2').value.toISOString().slice(0,10),'2026-11-01');
 assert.match(recap.getCell(statuses.length+5,7).value,/Status belum dikenali/);
 assert.equal(recap.getCell(statuses.length+7,7).value,'Status belum tercatat');
 assert.equal(context.exports.reportOutcome({status:'legacy_unknown'}),'Perlu diperiksa');
});


test('proposal exports distinguish Call Center stage one from Approver review',async()=>{
 const rows=[{status:'screening',intakeType:'other'},{status:'review2',intakeType:'other'},{status:'review2',intakeType:'new'}];
 const book=new ExcelJS.Workbook();await book.xlsx.load(await context.exports.reportWorkbook(rows,'Semua jenis'));
 const recap=book.getWorksheet('Rekap permohonan');assert.match(recap.getCell('G8').value,/Review tahap 1/);assert.match(recap.getCell('G9').value,/Review Approver/);assert.equal(recap.getCell('G10').value,'Review ulang nominal');
 const summary=book.getWorksheet('Ringkasan');const labels=summary.getColumn(1).values;assert.ok(labels.some(value=>String(value).includes('Review Approver')));assert.ok(labels.includes('Review ulang nominal'));
});
