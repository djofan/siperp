"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { BookOpen, Search, LayoutGrid, List, Pencil, ArrowUpRight, Trash2, UserRound, CalendarDays, FileText } from "lucide-react";
import { articleCategory, articleExcerpt, ARTICLE_CATEGORIES, type LazsipArticle } from "@/contracts/modules/lazsipArticles";
import { panelClasses } from "@/components/ui/panel";

export function ArticleList({ articles }: { articles: LazsipArticle[] }) {
  const router = useRouter();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [category, setCategory] = useState("");
  const [view, setView] = useState<"cards" | "list">("cards");
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState("");
  async function remove(article: LazsipArticle) {
    if (!window.confirm(`Hapus artikel “${article.title}”?`)) return;
    setBusy(article.id); setError("");
    try {
      const response = await fetch(`/api/lazsip/articles/${article.id}`, { method: "DELETE" });
      if (!response.ok) throw new Error("Artikel belum dapat dihapus. Coba lagi.");
      router.refresh();
    } catch (err) { setError(err instanceof Error ? err.message : "Gagal menghapus artikel."); }
    finally { setBusy(null); }
  }
  const filtered = articles.filter(item => `${item.title} ${item.author ?? ""}`.toLowerCase().includes(search.trim().toLowerCase()) && (!status || item.status === status) && (!category || item.category === category));
  const number = (value: number) => value.toLocaleString("id-ID");
  function date(value: Date) {
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? "Tanggal belum tersedia" : new Intl.DateTimeFormat("id-ID", { day: "numeric", month: "short", year: "numeric", timeZone: "Asia/Jakarta" }).format(parsed);
  }
  function actions(item: LazsipArticle) {
    return <div className="flex shrink-0 items-center gap-1.5">
      <Link href={`/admin/lazsip/artikel/${item.id}`} aria-label={`Edit ${item.title}`} className="inline-flex items-center gap-2 rounded-xl bg-lazsip-primary-50 px-3 py-2 text-xs font-semibold text-lazsip-primary-900 transition-colors hover:bg-lazsip-primary-100 dark:bg-white/10 dark:text-white dark:hover:bg-white/15"><Pencil size={14} aria-hidden="true"/>Edit</Link>
      {item.status === "published" && <Link href={`/lazsip/artikel/${item.id}`} target="_blank" rel="noopener noreferrer" aria-label={`Lihat artikel ${item.title} (tab baru)`} title="Lihat artikel" className="rounded-xl p-2 text-foreground/60 dark:text-white/65 transition-colors hover:bg-foreground/5 hover:text-foreground"><ArrowUpRight size={17} aria-hidden="true"/></Link>}
      <button type="button" disabled={busy !== null} onClick={() => remove(item)} aria-label={`Hapus ${item.title}`} title="Hapus artikel" className="rounded-xl p-2 text-red-600 transition-colors hover:bg-red-500/10 disabled:opacity-40 dark:text-red-400"><Trash2 size={16} aria-hidden="true"/></button>
    </div>;
  }
  function badge(item: LazsipArticle) {
    return <span className={`inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold ${item.status === "published" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : "bg-amber-500/10 text-amber-700 dark:text-amber-300"}`}><span className="h-1.5 w-1.5 rounded-full bg-current"/>{item.status === "published" ? "Terbit" : "Draft"}</span>;
  }
  return <div className="space-y-5">
    <div className="grid grid-cols-3 gap-3">{[["Total artikel", articles.length, BookOpen], ["Sudah terbit", articles.filter(item=>item.status === "published").length, FileText], ["Masih draft", articles.filter(item=>item.status === "draft").length, Pencil]].map(([label,count,Icon])=>{const StatIcon=Icon as typeof BookOpen;return <div key={String(label)} className={panelClasses("flex items-center gap-3 p-3 sm:p-4")}><span className="hidden rounded-xl bg-lazsip-primary-500/10 p-2.5 text-lazsip-primary-700 sm:block dark:text-lazsip-primary-300"><StatIcon size={18} aria-hidden="true"/></span><div><p className="text-[11px] text-foreground/55 sm:text-xs">{String(label)}</p><p className="mt-1 text-xl font-bold text-foreground">{number(Number(count))}</p></div></div>;})}</div>
    <div className={panelClasses("space-y-4 p-3 sm:p-4")}>
      <div className="flex flex-wrap gap-2.5">
        <div className="relative w-full min-w-0 basis-full sm:flex-1 sm:basis-64"><Search size={17} className="pointer-events-none absolute left-3.5 top-3 text-foreground/40" aria-hidden="true"/><input aria-label="Cari artikel" value={search} onChange={e => setSearch(e.target.value)} placeholder="Cari judul atau penulis..." className="w-full rounded-xl bg-foreground/5 py-2.5 pl-10 pr-3 text-sm text-foreground outline-none focus:ring-2 focus:ring-lazsip-primary-500/40"/></div>
        <select aria-label="Filter kategori" value={category} onChange={e=>setCategory(e.target.value)} className="min-w-0 flex-1 basis-[calc(50%-0.5rem)] rounded-xl bg-foreground/5 px-3 py-2.5 text-sm text-foreground sm:basis-auto sm:flex-none"><option value="">Semua kategori</option>{ARTICLE_CATEGORIES.map(item=><option key={item.value} value={item.value}>{item.label}</option>)}</select>
        <select aria-label="Filter status" value={status} onChange={e => setStatus(e.target.value)} className="min-w-0 flex-1 basis-[calc(50%-0.5rem)] rounded-xl bg-foreground/5 px-3 py-2.5 text-sm text-foreground sm:basis-auto sm:flex-none"><option value="">Semua status</option><option value="draft">Draft</option><option value="published">Terbit</option></select>
      </div>
      <div className="flex flex-wrap items-center justify-between gap-3"><p aria-live="polite" className="text-xs text-foreground/55">Menampilkan <strong className="text-foreground">{number(filtered.length)}</strong> dari {number(articles.length)} artikel</p><div role="group" aria-label="Mode tampilan" className="flex rounded-xl bg-foreground/5 p-1">{([{key:"cards",label:"Kartu",icon:LayoutGrid},{key:"list",label:"Daftar",icon:List}] as const).map(({key,label,icon:Icon})=><button key={key} type="button" aria-pressed={view===key} onClick={()=>setView(key)} className={`inline-flex items-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold transition-colors ${view===key?"bg-surface text-foreground shadow-sm":"text-foreground/50 hover:text-foreground dark:text-white/60 dark:hover:text-white"}`}><Icon size={15} aria-hidden="true"/>{label}</button>)}</div></div>
    </div>
    {error && <p role="alert" className="text-sm text-red-600">{error}</p>}
    {busy && <p role="status" className="text-xs text-foreground/60">Menghapus artikel...</p>}
    {!filtered.length ? <div className={panelClasses("flex flex-col items-center px-5 py-12 text-center")}><BookOpen size={30} className="mb-4 text-foreground/25"/><h3 className="font-semibold text-foreground">{articles.length ? "Artikel tidak ditemukan" : "Belum ada artikel"}</h3><p className="mt-2 text-sm text-foreground/55">{articles.length ? "Coba kata kunci lain atau reset filter pencarian." : "Mulai bagikan informasi fiqih dan panduan untuk pembaca."}</p>{articles.length ? <button type="button" onClick={()=>{setSearch("");setStatus("");setCategory("");}} className="mt-5 text-sm font-semibold text-foreground">Reset filter</button> : <Link href="/admin/lazsip/artikel/baru" className="mt-5 text-sm font-semibold text-foreground">+ Tambah artikel pertama</Link>}</div> :
      <div className={view === "cards" ? "grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-3" : "space-y-2"}>{filtered.map(item => <article key={item.id} className={panelClasses(view === "cards" ? "flex h-full min-w-0 flex-col p-5 transition-shadow hover:shadow-md" : "flex min-w-0 flex-col gap-4 p-4 sm:flex-row sm:items-center sm:gap-5")}>
        {view === "cards" ? <>
          <div className="mb-5 flex items-center justify-between gap-2"><span className="rounded-lg bg-lazsip-primary-500/10 p-2.5 text-lazsip-primary-700 dark:text-lazsip-primary-300"><BookOpen size={20} aria-hidden="true"/></span>{badge(item)}</div>
          <p className="text-[11px] font-semibold uppercase tracking-wide text-lazsip-primary-700 dark:text-lazsip-primary-300">{articleCategory(item.category)}</p>
          <Link href={`/admin/lazsip/artikel/${item.id}`} className="mt-2 text-foreground hover:underline"><h3 className="line-clamp-2 min-h-[2.75em] break-words text-lg font-bold leading-snug">{item.title}</h3></Link>
          <p className="mt-2 line-clamp-2 min-h-[3.25em] break-words text-sm leading-relaxed text-foreground/55">{articleExcerpt(item.content) || "Isi artikel belum ditambahkan."}</p>
          <div className="mb-4 mt-5 flex flex-wrap gap-x-4 gap-y-2 text-xs text-foreground/50"><span className="inline-flex min-w-0 items-center gap-1.5"><UserRound size={13} aria-hidden="true"/><span className="truncate">{item.author || "Penulis belum diisi"}</span></span><span className="inline-flex items-center gap-1.5"><CalendarDays size={13} aria-hidden="true"/>{date(item.createdAt)}</span></div>
          <div className="mt-auto pt-2">{actions(item)}</div>
        </> : <>
          <div className="hidden rounded-xl bg-lazsip-primary-500/10 p-3 text-lazsip-primary-700 sm:block dark:text-lazsip-primary-300"><BookOpen size={22} aria-hidden="true"/></div>
          <div className="min-w-0 flex-1"><div className="mb-1.5 flex flex-wrap items-center gap-2"><span className="text-xs font-medium text-lazsip-primary-700 dark:text-lazsip-primary-300">{articleCategory(item.category)}</span>{badge(item)}</div><Link href={`/admin/lazsip/artikel/${item.id}`} className="text-foreground hover:underline"><h3 className="line-clamp-2 break-words text-sm font-bold sm:text-base">{item.title}</h3></Link><p className="mt-1.5 line-clamp-1 text-xs text-foreground/50">{item.author || "Penulis belum diisi"} · Dibuat {date(item.createdAt)}</p></div>
          {actions(item)}
        </>}
      </article>)}</div>}
  </div>;
}
