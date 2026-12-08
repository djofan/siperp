import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import vm from 'node:vm';
import test from 'node:test';

const require = createRequire(import.meta.url);
const ts = require('typescript');
const context = {exports: {}};
vm.runInNewContext(ts.transpileModule(readFileSync('modules/sipzakat/lib/receipt-format.ts', 'utf8'), {
  compilerOptions: {module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2017},
}).outputText, context);
const {terbilangRupiah} = context.exports;

test('receipt words match whole rupiah at Indonesian grouping boundaries', () => {
  for (const [value, words] of [
    ['0', 'Nol rupiah'], ['11', 'Sebelas rupiah'], ['12', 'Dua belas rupiah'],
    ['100', 'Seratus rupiah'], ['101', 'Seratus satu rupiah'], ['1000', 'Seribu rupiah'],
    ['1011', 'Seribu sebelas rupiah'], ['23750000', 'Dua puluh tiga juta tujuh ratus lima puluh ribu rupiah'],
    ['1000000001', 'Satu miliar satu rupiah'], ['9000000000000', 'Sembilan triliun rupiah'],
  ]) assert.equal(terbilangRupiah(value), words);
});

test('receipt words reject fractional, negative and oversized amounts instead of rounding', () => {
  for (const value of ['-1', '1.5', 'Rp 1.000', '']) assert.equal(terbilangRupiah(value), 'Nominal tidak valid');
  assert.equal(terbilangRupiah('9000000000001'), 'Nominal melebihi batas');
});
