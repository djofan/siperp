import Link from 'next/link';
import { notFound } from 'next/navigation';
import { ApiError } from '@/lib/api';
import { getIncome, getMuzakki, getReferences } from '../api/server';
import ReceiptDocument from '../components/ReceiptDocument';
import s from '../receipt.module.css';

export default async function Receipt({params}: {params: Promise<{id: string}>}) {
  const {id} = await params;
  let data: Awaited<ReturnType<typeof load>>;
  try {
    data = await load(id);
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) notFound();
    return <main className={s.page}><h1>Bukti belum dapat dibuka</h1><p>Akses tidak tersedia atau layanan sedang bermasalah. Coba kembali melalui akun yang memiliki akses SIP Zakat.</p><Link href="/admin/sipzakat">Kembali</Link></main>;
  }
  const {income, muzakki, items} = data;
  return <ReceiptDocument income={income} muzakki={muzakki} references={items}/>;
}

async function load(id: string) {
  const income = await getIncome(id);
  const [muzakki, {items}] = await Promise.all([getMuzakki(income.muzakkiId), getReferences()]);
  return {income, muzakki, items};
}
