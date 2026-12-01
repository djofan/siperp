import type { TransactionRow } from "./TransactionTable";

export const TRANSACTION_STATUS_LABELS: Record<string, string> = {
  pending: "Pending",
  paid: "Lunas",
  failed: "Gagal",
  escrow: "Sudah dibayar · Escrow",
};

const columns = [
  { name: "No.", width: 7 },
  { name: "Kode Pembayaran", width: 24 },
  { name: "Jenis / Program", width: 45 },
  { name: "Donatur", width: 30 },
  { name: "Nominal", width: 23 },
  { name: "Metode", width: 28 },
  { name: "Waktu (WIB)", width: 29 },
  { name: "Status", width: 29 },
];

const jakartaClock = new Intl.DateTimeFormat("en-GB", {
  timeZone: "Asia/Jakarta",
  year: "numeric", month: "2-digit", day: "2-digit",
  hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23",
});

function spreadsheetDate(value: Date) {
  // Excel dates have no time zone. Store the WIB wall clock, independent of the browser's zone.
  const parts = Object.fromEntries(jakartaClock.formatToParts(value).map(part => [part.type, part.value]));
  return new Date(`${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}Z`);
}

export async function buildTransactionWorkbook(rows: readonly TransactionRow[]) {
  const { Workbook } = await import("exceljs");
  const workbook = new Workbook();
  workbook.creator = "SIPERP";
  workbook.title = "Transaksi LAZSIP";
  const sheet = workbook.addWorksheet("Transaksi LAZSIP", {
    views: [{ state: "frozen", ySplit: 1, showGridLines: false }],
    pageSetup: { orientation: "landscape", paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0, printTitlesRow: "1:1" },
  });
  sheet.columns = columns.map(column => ({ width: column.width }));
  const data = rows.map((row, index) => [
    index + 1, row.trackingCode, row.label, row.donorName, row.amount,
    row.paymentMethod, spreadsheetDate(row.createdAt), TRANSACTION_STATUS_LABELS[row.status] ?? row.status,
  ]);

  if (data.length) {
    sheet.addTable({
      name: "TransaksiLAZSIP", ref: "A1", headerRow: true,
      style: { theme: "TableStyleMedium4", showRowStripes: true },
      columns: columns.map(column => ({ name: column.name, filterButton: true })),
      rows: data,
    });
  } else {
    columns.forEach((column, index) => { sheet.getCell(1, index + 1).value = column.name; });
    sheet.autoFilter = "A1:H1";
  }

  sheet.getColumn(2).numFmt = "@";
  sheet.getColumn(5).numFmt = '"Rp" #,##0';
  sheet.getColumn(7).numFmt = 'dd mmm yyyy hh:mm "WIB"';
  sheet.eachRow((row, index) => {
    const header = index === 1;
    row.height = header ? 32 : Math.max(28, ...data[index - 2].map((value, column) =>
      typeof value === "string"
        ? value.split(/\r?\n/).reduce((lines, line) => lines + Math.max(1, Math.ceil(line.length / (columns[column].width - 3))), 0) * 15 + 12
        : 28,
    ));
    row.eachCell({ includeEmpty: true }, (cell, column) => {
      cell.font = { name: "Calibri", size: 11, bold: header, color: { argb: header ? "FFFFFFFF" : "FF163B32" } };
      cell.fill = { type: "pattern", pattern: "solid", fgColor: { argb: header ? "FF005B46" : index % 2 === 0 ? "FFEDF2F0" : "FFFFFFFF" } };
      cell.alignment = { vertical: "middle", wrapText: true, horizontal: header ? "left" : column === 1 ? "center" : column === 5 ? "right" : "left" };
    });
  });
  return workbook.xlsx.writeBuffer();
}
