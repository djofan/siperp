<?php

namespace App\Modules\Lazsip\Services;

use App\Modules\Lazsip\Models\LazsipCampaign;
use App\Modules\Lazsip\Models\LazsipCampaignAdjustment;
use App\Modules\Lazsip\Models\LazsipDonation;
use App\Modules\Payment\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;

class CampaignService
{
    public function representation(LazsipCampaign $row): array
    {
        $legacy = LazsipDonation::where('campaign_id', $row->id)->where('status', 'paid');
        $payments = PaymentTransaction::where('module_source', 'lazsip')->where('source_type', 'campaign')->where('source_id', $row->id)->where('status', 'paid');
        $adjustments = LazsipCampaignAdjustment::where('campaign_id', $row->id)->sum('amount');

        $donors = (clone $legacy)->select('donor_id')->union((clone $payments)->select('donor_id'));
        $recordedDonorCount = DB::query()->fromSub($donors, 'campaign_donors')->whereNotNull('donor_id')->count();
        $offlineDonorCount = (int) ($row->offlineDonorCount ?? 0);

        return [...$row->toArray(), 'uniqueCode' => $row->uniqueCode ?? '', 'currentAmount' => (int) ((clone $legacy)->sum('amount') + (clone $payments)->sum('amount') + $adjustments), 'offlineDonorCount' => $offlineDonorCount, 'recordedDonorCount' => $recordedDonorCount, 'donorCount' => $offlineDonorCount + $recordedDonorCount];
    }
}
