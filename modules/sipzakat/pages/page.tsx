import Link from 'next/link';
import { ApiError } from '@/lib/api';
import { getOverview, getReferences } from '../api/server';
import Workspace from '../components/Workspace';

export default async function Page() {
  let data: Awaited<ReturnType<typeof load>>;
  try {
    data = await load();
  } catch (error) {
    return <main className="mx-auto max-w-xl p-8"><h1>SIP Zakat belum dapat dibuka</h1><p>{error instanceof ApiError && error.status === 403 ? 'Akun Anda belum memiliki akses. Hubungi Superadmin untuk mengatur akses SIP Zakat.' : 'Layanan belum tersedia. Periksa koneksi lalu coba kembali.'}</p><Link href="/admin">Kembali ke ERP</Link></main>;
  }
  return <Workspace initialOverview={data.overview} initialReferences={data.references.items} receivingOfficers={data.references.receivingOfficers}/>;
}

async function load() {
  const [overview, references] = await Promise.all([getOverview(), getReferences()]);
  return {overview, references};
}
