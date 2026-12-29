export type ReferenceKind = 'fund_types' | 'programs' | 'zakat_types' | 'institution_types' | 'jobs' | 'provinces' | 'regencies' | 'districts';
export interface Reference { kind: ReferenceKind; id: string; name: string; parentId: string | null }
export interface ReferenceOptions { items: Reference[]; receivingOfficers: string[] }
export type ZakatType = 'maal' | 'income' | 'fitrah';
export interface ZakatCalculation {
  type: ZakatType; period: 'monthly' | 'yearly' | null;
  baseAmount: string; nisabAnnual: string | null; nisabPeriod: string | null;
  ratePercent: string | null; amount: string; eligible: boolean;
  reason: 'ready' | 'below_nisab' | 'haul_pending';
}
export interface Muzakki {
  id: string; name: string; typeId: string | null; version: number; legacyId: string | null; archived: boolean;
  phone: string | null; email: string | null; address: string | null; gender: string | null;
  nik: string | null; npwp: string | null; npwz: string | null; birthPlace: string | null; birthDate: string | null;
  jobId: string | null; institutionId: string | null; provinceId: string | null; regencyId: string | null; districtId: string | null;
  haulDate: string | null; notes: string | null;
}
export interface Income {
  id: string; code: string; muzakkiId: string; muzakkiName: string | null; fundTypeId: string; programId: string | null;
  amount: string; baseAmount: string | null; ratePercent: string | null; date: string; status: 'paid' | 'waiting' | 'cancelled' | 'invalid'; notes: string | null; version: number; legacyId: string | null;
  receivingOfficerName: string | null;
  signatureAvailable: boolean;
}
export interface Overview {
  role: string; canWrite: boolean; canManage: boolean; muzakkiCount: number; incomeCount: number;
  paidAmount: string; waitingCount: number; byFund: {fundTypeId: string; count: number; amount: string}[];
}
export interface Page<T> { data: T[]; meta: { current_page: number; last_page: number; per_page: number; total: number }; links: {first: string | null; last: string | null; prev: string | null; next: string | null} }

