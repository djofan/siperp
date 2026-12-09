import assert from "node:assert/strict";
import { createRequire } from "node:module";
import { mkdtemp, mkdir, writeFile, rm } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import test from "node:test";

const require = createRequire(import.meta.url);
const Excel = require("exceljs");
const archiverRequire = createRequire(require.resolve("archiver"));
const utils = archiverRequire("archiver-utils");
const zipRequire = createRequire(archiverRequire.resolve("zip-stream"));
const zipUtils = zipRequire("archiver-utils");

for (const [name, utility] of [["archiver", utils], ["zip-stream", zipUtils]]) {
  test(`${name} excludes private files under a literal brace-containing root`, async () => {
    const dir = await mkdtemp(path.join(tmpdir(), "siperp-security-"));
    const root = path.join(dir, "tenant{7,8}");
    try {
      await mkdir(root);
      await writeFile(path.join(root, "public.txt"), "public fixture");
      await writeFile(path.join(root, "private.txt"), "private fixture");
      const matches = utility.file.expand({ cwd: root, root, ignore: ["/private.txt"] }, "*.txt");
      assert.deepEqual(matches, ["public.txt"]);
      assert.deepEqual(utility.file.expand({ cwd: root }, ["*.txt", "!private.txt"]), ["public.txt"]);
    } finally {
      await rm(dir, { recursive: true, force: true });
    }
  });
}

test("patched archive chain preserves streaming Excel output and literal cell text", async () => {
  const workbook = new Excel.stream.xlsx.WorkbookWriter({ useSharedStrings: true });
  const sheet = workbook.addWorksheet("Security regression");
  sheet.addRow(["Amount", "Description"]).commit();
  sheet.addRow([2500000, '=HYPERLINK("https://example.invalid")']).commit();
  await workbook.commit();
  const reopened = new Excel.Workbook();
  await reopened.xlsx.load(workbook.stream.toBuffer());
  assert.equal(reopened.worksheets[0].getCell("A2").value, 2500000);
  assert.equal(reopened.worksheets[0].getCell("B2").type, Excel.ValueType.String);
});
