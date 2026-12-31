"use client";
import { formatNumericText } from "@/lib/number-format";


import { useMemo, useState } from "react";
import { DeleteTestTransaction } from "./DeleteTestTransaction";
import { TransactionActions } from "@/modules/lazsip/components/admin/TransactionActions";
import { AdminFilterBar, AdminSearchInput, AdminFilterSelect, AdminDateInput, AdminFilterResetButton, useAdminFilter, useAdminDateFilter } from "@/modules/lazsip/components/admin/AdminFilterBar";
import { AdminEmptyState } from "@/modules/lazsip/components/admin/AdminEmptyState";
import { AdminBadge } from "@/modules/lazsip/components/admin/AdminBadge";
import { usePagination, AdminPaginationBar } from "@/modules/lazsip/components/admin/AdminPagination";
import { panelClasses } from "@/components/ui/panel";
import { buildTransactionWorkbook, TRANSACTION_STATUS_LABELS } from "./transaction-workbook";

export interface TransactionRow {
  id: string;
  trackingCode: string;
  gateway?: string;
  type: "donasi" | "zakat";
  source: "legacy-donation" | "payment" | "zakat";
  label: string;
  donorName: string;
  amount: number;
  paymentMethod: string;
  status: string;
  createdAt: Date;
  referralCode?: string | null;
  contributorName?: string | null;
  contributorCommission?: number;
  netAmount?: number;
}

const formatRupiah = (value: number) => `Rp${value.toLocaleString("id-ID")}`;
const formatDateTime = (date: Date) => new Intl.DateTimeFormat("id-ID", { dateStyle: "medium", timeStyle: "short" }).format(date);

const STATUS_LABEL = TRANSACTION_STATUS_LABELS;
const STATUS_TONE: Record<string, "neutral" | "secondary" | "danger"> = { pending: "neutral", paid: "secondary", failed: "danger", escrow: "neutral" };

const TYPE_OPTIONS = [
  { value: "all", label: "Semua Jenis" },
  { value: "donasi", label: "Donasi" },
  { value: "zakat", label: "Zakat" },
];

const STATUS_OPTIONS = [
  { value: "all", label: "Semua Status" },
  { value: "pending", label: "Pending" },
  { value: "escrow", label: "Escrow · Dana ditahan" },
  { value: "paid", label: "Success" },
  { value: "failed", label: "Failed" },
];

export function TransactionTable({ rows, showTypeFilter = true, storageKey = "transaction" }: { rows: TransactionRow[]; showTypeFilter?: boolean; storageKey?: string }) {
  const [search, setSearch] = useState("");
  const [exporting, setExporting] = useState(false);
  const [exportError, setExportError] = useState<string | null>(null);
  const [typeFilter, setTypeFilter] = useAdminFilter(`${storageKey}:typeFilter`, TYPE_OPTIONS);
  const [statusFilter, setStatusFilter] = useAdminFilter(`${storageKey}:statusFilter`, STATUS_OPTIONS);
  const [dateFrom, setDateFrom] = useAdminDateFilter(`${storageKey}:dateFrom`);
  const [dateTo, setDateTo] = useAdminDateFilter(`${storageKey}:dateTo`);

  const methodOptions = useMemo(() => {
    const methods = Array.from(new Set(rows.map((r) => r.paymentMethod))).sort();
    return [{ value: "all", label: "Semua Metode" }, ...methods.map((m) => ({ value: m, label: m }))];
  }, [rows]);

  const [methodFilter, setMethodFilter] = useAdminFilter(`${storageKey}:methodFilter`, methodOptions);

  const resetFilters = () => {
    setSearch("");
    setTypeFilter("all");
    setStatusFilter("all");
    setMethodFilter("all");
    setDateFrom("");
    setDateTo("");
  };

  const filtered = useMemo(() => {
    let result = rows.filter(
      (r) => r.donorName.toLowerCase().includes(search.toLowerCase()) || r.label.toLowerCase().includes(search.toLowerCase()) || r.trackingCode.toLowerCase().includes(search.toLowerCase())
    );
    if (typeFilter !== "all") result = result.filter((r) => r.type === typeFilter);
    if (statusFilter !== "all") result = result.filter((r) => r.status === statusFilter);
    if (methodFilter !== "all") result = result.filter((r) => r.paymentMethod === methodFilter);
    if (dateFrom) result = result.filter((r) => r.createdAt >= new Date(dateFrom));
    if (dateTo) result = result.filter((r) => r.createdAt <= new Date(`${dateTo}T23:59:59`));
    return result;
  }, [rows, search, typeFilter, statusFilter, methodFilter, dateFrom, dateTo]);

  const { paginated, page, pageCount, enabled, setEnabled, setPage, startIndex } = usePagination(filtered, storageKey);

  async function handleExport() {
    if (exporting || filtered.length === 0) return;
    setExporting(true);
    setExportError(null);
    try {
      const buffer = await buildTransactionWorkbook(filtered);
      const blob = new Blob([new Uint8Array(buffer)], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" });
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `transaksi-lazsip-${new Date().toISOString().slice(0, 10)}.xlsx`;
      try {
        document.body.appendChild(link);
        link.click();
      } finally {
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
      }
    } catch {
      setExportError("Unduhan Excel belum berhasil. Silakan coba lagi.");
    } finally {
      setExporting(false);
    }
  }

  if (rows.length === 0) {
    return <AdminEmptyState message="Belum ada transaksi." />;
  }

  return (
    <div>
      <AdminFilterBar>
        <AdminSearchInput value={search} onChange={setSearch} placeholder="Cari kode, donatur, atau campaign..." />
        {showTypeFilter && (
          <AdminFilterSelect value={typeFilter} onChange={setTypeFilter} options={TYPE_OPTIONS} ariaLabel="Filter jenis" />
        )}
        <AdminFilterSelect value={statusFilter} onChange={setStatusFilter} options={STATUS_OPTIONS} ariaLabel="Filter status" />
        <AdminFilterSelect value={methodFilter} onChange={setMethodFilter} options={methodOptions} ariaLabel="Filter metode pembayaran" />
        <AdminDateInput value={dateFrom} onChange={setDateFrom} ariaLabel="Dari tanggal" />
        <AdminDateInput value={dateTo} onChange={setDateTo} ariaLabel="Sampai tanggal" />
        <AdminFilterResetButton onClick={resetFilters} />
      </AdminFilterBar>

      <div className="mb-3 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
        <p className="text-xs leading-relaxed text-lazsip-primary-800/50 dark:text-white/50">Menampilkan {formatNumericText(filtered.length)} dari {formatNumericText(rows.length)} transaksi.</p>
        <button
          type="button"
          onClick={handleExport}
          disabled={exporting || filtered.length === 0}
          aria-busy={exporting}
          className="inline-flex h-9 shrink-0 items-center justify-center gap-2 rounded-full bg-lazsip-primary-900 px-4 text-xs font-semibold text-white transition-colors hover:bg-lazsip-primary-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lazsip-primary-500 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-lazsip-primary-700 dark:hover:bg-lazsip-primary-600"
        >
          <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} className="h-4 w-4">
            <path strokeLinecap="round" strokeLinejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
          </svg>
          {exporting ? "Menyiapkan Excel…" : "Export Excel"}
        </button>
      </div>

      {exportError && <p role="alert" className="mb-3 text-sm text-red-700 dark:text-red-300">{exportError}</p>}

      {filtered.length === 0 ? (
        <AdminEmptyState message="Tidak ada transaksi yang cocok dengan filter." />
      ) : (
        <div className={panelClasses("overflow-hidden")}>
          <div className="overflow-x-auto">
            <table className="w-full min-w-190 text-left text-sm">
              <thead>
                <tr className="border-b border-lazsip-primary-100 bg-lazsip-primary-50/60 text-[11px] font-semibold uppercase tracking-wider text-lazsip-primary-700/70 dark:border-white/10 dark:bg-white/3 dark:text-white/50">
                  <th className="px-4 py-3.5 font-semibold">No.</th>
                  <th className="whitespace-nowrap px-4 py-3.5 font-semibold">Kode Pembayaran</th>
                  <th className="px-4 py-3.5 font-semibold">Jenis</th>
                  <th className="px-4 py-3.5 font-semibold">Donatur</th>
                  <th className="px-4 py-3.5 font-semibold">Nominal</th>
                  <th className="px-4 py-3.5 font-semibold">Metode</th>
                  <th className="px-4 py-3.5 font-semibold">Waktu</th>
                  <th className="px-4 py-3.5 font-semibold">Status</th>
                  <th className="px-4 py-3.5 text-right font-semibold">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-lazsip-primary-50 dark:divide-white/5">
                {paginated.map((row, index) => (
                  <tr key={`${row.type}-${row.id}`} className="transition-colors hover:bg-lazsip-primary-50/40 dark:hover:bg-white/3">
                    <td className="px-4 py-3.5 text-lazsip-primary-800/50 dark:text-white/40">{formatNumericText(startIndex + index + 1)}</td>
                    <td className="whitespace-nowrap px-4 py-3.5 font-mono text-xs text-lazsip-primary-900 dark:text-white/80">{row.trackingCode}</td>
                    <td className="px-4 py-3.5 font-medium text-lazsip-primary-900 dark:text-white">{row.label}{row.referralCode&&<div className="mt-2 rounded-lg bg-lazsip-primary-50 px-2 py-1.5 text-xs font-normal dark:bg-white/5"><p className="font-semibold text-lazsip-primary-800 dark:text-white/80">Kontributor: {row.contributorName} · {row.referralCode}</p><p className="mt-1 text-lazsip-primary-800/65 dark:text-white/60">Kotor {formatRupiah(row.amount)} · Bagian {formatRupiah(row.contributorCommission ?? 0)} · Bersih {formatRupiah(row.netAmount ?? row.amount)}</p></div>}</td>
                    <td className="px-4 py-3.5 text-lazsip-primary-800/60 dark:text-white/60">{row.donorName}</td>
                    <td className="px-4 py-3.5 text-lazsip-primary-800/60 dark:text-white/60">{formatRupiah(row.amount)}</td>
                    <td className="px-4 py-3.5 text-lazsip-primary-800/60 dark:text-white/60">{row.paymentMethod}</td>
                    <td className="px-4 py-3.5 text-lazsip-primary-800/50 dark:text-white/45">{formatDateTime(row.createdAt)}</td>
                    <td className="px-4 py-3.5">
                      <AdminBadge tone={STATUS_TONE[row.status]}>{STATUS_LABEL[row.status]}</AdminBadge>
                    </td>
                    <td className="px-4 py-3.5 text-right">
                      <div className="flex flex-col items-end gap-2">{(row.status === "pending" || row.status === "escrow") && <TransactionActions id={row.id} source={row.source} gateway={row.gateway} />}<DeleteTestTransaction row={row}/></div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <AdminPaginationBar
            enabled={enabled}
            onToggleEnabled={setEnabled}
            page={page}
            pageCount={pageCount}
            onPageChange={setPage}
            totalCount={filtered.length}
          />
        </div>
      )}
    </div>
  );
}
