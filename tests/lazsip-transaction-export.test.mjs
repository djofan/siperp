import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { createRequire } from "node:module";
import vm from "node:vm";
import test from "node:test";
import ts from "typescript";

const require = createRequire(import.meta.url);
const Excel = require("exceljs");
const exports = {};
vm.runInNewContext(ts.transpileModule(readFileSync("modules/lazsip/components/admin/transaction-workbook.ts", "utf8"), {
  compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
}).outputText, { exports, require, Date, Intl });
const { buildTransactionWorkbook } = exports;

const transaction = (index, extra = {}) => ({
  id: `payment-${index}`, trackingCode: `000${index}`, type: "donasi", source: "payment",
  label: "Donasi — Renovasi Rumah", donorName: `Donatur Uji ${index}`, amount: 4000000 + index,
  paymentMethod: "Input Manual Admin", status: "paid", createdAt: new Date("2026-11-30T21:30:00Z"), ...extra,
});

async function reopen(rows) {
  const workbook = new Excel.Workbook();
  await workbook.xlsx.load(await buildTransactionWorkbook(rows));
  return workbook;
}

test("transaction Excel preserves every row and numeric money with a readable green table", async () => {
  const rows = Array.from({ length: 31 }, (_, index) => transaction(index + 1));
  const originalTime = rows[0].createdAt.getTime();
  const workbook = await reopen(rows);
  assert.equal(workbook.worksheets.length, 1);
  const sheet = workbook.getWorksheet("Transaksi LAZSIP");
  assert.equal(sheet.rowCount, 32);
  assert.deepEqual(sheet.getRow(1).values.slice(1), ["No.", "Kode Pembayaran", "Jenis / Program", "Donatur", "Nominal", "Metode", "Waktu (WIB)", "Status"]);
  assert.equal(sheet.getCell("B2").value, "0001");
  assert.equal(sheet.getCell("B2").type, Excel.ValueType.String);
  assert.equal(sheet.getCell("C2").value, rows[0].label);
  assert.equal(sheet.getCell("E2").value, 4000001);
  assert.equal(sheet.getCell("E2").type, Excel.ValueType.Number);
  assert.equal(sheet.getCell("E2").numFmt, '"Rp" #,##0');
  assert.equal(sheet.getCell("G2").type, Excel.ValueType.Date);
  assert.equal(sheet.getCell("G2").value.toISOString(), "2026-12-01T04:30:00.000Z");
  assert.match(sheet.getCell("G2").numFmt, /WIB/);
  assert.equal(sheet.getCell("H2").value, "Lunas");
  assert.equal(sheet.getCell("A32").value, 31);
  assert.equal(sheet.getCell("B32").value, "00031");
  assert.equal(sheet.views[0].state, "frozen");
  assert.equal(sheet.views[0].ySplit, 1);
  assert.equal(sheet.views[0].showGridLines, false);
  assert.equal(sheet.getCell("A1").fill.fgColor.argb, "FF005B46");
  assert.equal(sheet.getCell("A1").font.color.argb, "FFFFFFFF");
  assert.notEqual(sheet.getCell("A2").fill.fgColor.argb, sheet.getCell("A3").fill.fgColor.argb);
  assert.equal(sheet.getTable("TransaksiLAZSIP").name, "TransaksiLAZSIP");
  assert.ok(sheet.getColumn(3).width >= 40);
  assert.equal(rows[0].createdAt.getTime(), originalTime);
});

test("export keeps zero amounts, escrow and zakat labels, multiline names and literal formula-like text", async () => {
  const values = ['=HYPERLINK("https://example.invalid")', "+SUM(A1:A2)", "@SUM(A1)", "-42"];
  const rows = values.map((value, index) => transaction(index, { donorName: value, label: value, trackingCode: value }));
  rows.push(transaction(5, { type: "zakat", label: "Zakat Fitrah", status: "escrow", amount: 0, donorName: "Nama baris satu\nNama baris dua\nNama baris tiga" }));
  const sheet = (await reopen(rows)).worksheets[0];
  for (const [index, value] of values.entries()) {
    for (const column of [2, 3, 4]) {
      const cell = sheet.getCell(index + 2, column);
      assert.equal(cell.type, Excel.ValueType.String);
      assert.equal(cell.value, value);
    }
  }
  assert.equal(sheet.getCell("C6").value, "Zakat Fitrah");
  assert.equal(sheet.getCell("E6").value, 0);
  assert.equal(sheet.getCell("H6").value, "Sudah dibayar · Escrow");
  assert.equal(sheet.getCell("D6").value, rows[4].donorName);
  assert.ok(sheet.getRow(6).height >= 57);
});

test("an empty transaction export has only its headers and no invented data", async () => {
  const sheet = (await reopen([])).worksheets[0];
  assert.equal(sheet.rowCount, 1);
  assert.equal(sheet.getCell("A1").value, "No.");
  assert.equal(sheet.getCell("H1").value, "Status");
});
