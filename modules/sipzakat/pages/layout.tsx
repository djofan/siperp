import type { ReactNode } from 'react';
import { redirect } from 'next/navigation';
import { getSession } from '@/lib/auth';

export default async function Layout({ children }: {children: ReactNode}) {
  if (!await getSession()) redirect('/admin/login');
  return children;
}
