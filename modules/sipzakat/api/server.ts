import 'server-only';
import { apiRequest } from '@/lib/api';
import type { Income, Muzakki, Overview, ReferenceOptions } from '@/contracts/modules/sipzakat';

export const getOverview = () => apiRequest<Overview>('sipzakat/overview');
export const getReferences = () => apiRequest<ReferenceOptions>('sipzakat/references');
export const getIncome = (id: string) => apiRequest<Income>(`sipzakat/incomes/${encodeURIComponent(id)}`);
export const getMuzakki = (id: string) => apiRequest<Muzakki>(`sipzakat/muzakkis/${encodeURIComponent(id)}`);
