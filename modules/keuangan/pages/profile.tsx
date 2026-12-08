import { redirect } from 'next/navigation';
import { getSession } from '@/lib/auth';
import { FinanceProfile } from '../components/FinanceProfile';

export default async function ProfilePage() {
  const session = await getSession();
  if (!session) redirect('/admin/login');

  return <FinanceProfile initialName={session.name} code={session.code ?? '—'}/>;
}
