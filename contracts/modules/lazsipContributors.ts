export interface ContributorDocument { id:string; kind:"ktp"|"sk"|"supporting"|"payout"; name:string; size:number; createdAt:Date }
export interface ContributorPayout { id:string; amount:number; paidAt:string; note:string|null; createdAt:Date }
export interface LazsipContributor {
  id:string; name:string; email:string|null; phone:string|null; isActive:boolean; commissionPercent:number; zakatCommissionPercent?:number; campaignCommissionPercent?:number;
  referralCode:string; referralPath:string; createdAt:Date; paidTransactionCount:number; paidZakatAmount:number; commissionDue:number; commissionPaid:number;
  profile?:Record<string,string|null>; documents?:ContributorDocument[]; payouts?:ContributorPayout[];
  hasLogin?:boolean; loginCode?:string|null; loginManaged?:boolean;
}
export interface ContributorOverview {
  name:string;email:string|null;loginCode:string;phone:string|null;joinedAt:Date;referralCode:string;referralPath:string;commissionPercent:number;
  paidTransactionCount:number;paidZakatAmount:number;pendingTransactionCount:number;failedTransactionCount:number;commissionDue:number;commissionPaid:number;
  monthlyPerformance:{month:string;amount:number;transactionCount:number;commission:number}[];
  bank:{bankName:string|null;accountNumber:string|null;accountName:string|null};
}
export interface OwnContributorTransaction {trackingCode:string;amount:number;status:string;isSimulation:boolean;paidAt:Date|null;createdAt:Date;commissionPercent:number;commissionAmount:number;commissionStatus:'paid'|'unpaid'|'ineligible';source:'link'|'code';sourceType:'zakat'|'campaign';sourceId:string}
export interface ContributorProof {id:string;name:string;createdAt:Date}
export interface ContributorTransaction { id:string; trackingCode:string; amount:number; status:string; gateway:string; paidAt:Date|null; createdAt:Date; commissionRate:number; commissionAmount:number; payoutId:string|null; source:"link"|"code" }
