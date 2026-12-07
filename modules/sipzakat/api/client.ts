import { describeApiProblem } from '@/lib/api-problem';

export async function request<T>(path: string, init: RequestInit = {}, unwrap = true): Promise<T> {
  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  if (init.body) headers.set('Content-Type', 'application/json');
  const response = await fetch(`/api/sipzakat/${path}`, { ...init, headers, credentials: 'same-origin', cache: 'no-store' });
  const body = await response.json().catch(() => null);
  if (!response.ok) throw new Error(response.status === 409 ? 'Data sudah berubah atau permintaan berbeda. Muat ulang sebelum mengoreksi kembali.' : describeApiProblem(body, response.status, 'Permintaan belum berhasil. Periksa koneksi lalu coba lagi.'));
  return (unwrap ? body.data : body) as T;
}
