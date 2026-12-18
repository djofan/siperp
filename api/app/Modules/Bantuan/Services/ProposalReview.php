<?php

namespace App\Modules\Bantuan\Services;

use App\Modules\Bantuan\Models\Application;
use Illuminate\Http\Request;

class ProposalReview
{
    public const ROLES = ['call_center', 'approver', 'chair', 'survey_approver'];

    public static function isProposal(Application $row): bool
    {
        return ($row->applicant['intakeType'] ?? null) === 'other';
    }

    public static function eligible(Application $row, string $userId, array $roles): bool
    {
        if (in_array('admin', $roles, true)) {
            return true;
        }
        if (! array_intersect($roles, self::ROLES)) {
            return false;
        }
        if (StageOneReview::canApproveOwn($row, $userId, $roles)) return true;
        if ($row->created_by === $userId && $row->intake_role === 'requester') {
            return false;
        }

        return in_array('call_center', $roles, true) || ($row->created_by !== $userId && $row->verifier_id !== $userId);
    }

    public static function ids(Request $request, Access $access): array
    {
        $roles = $access->roles($request);
        if (! array_intersect($roles, ['admin', ...self::ROLES])) {
            return [];
        }
        $ids = [];
        foreach ($access->scope(Application::query(), $request)->where('status', 'screening')
            ->select('id', 'applicant', 'created_by', 'intake_role', 'verifier_id')->cursor() as $row) {
            if (self::isProposal($row) && self::eligible($row, $request->user()->id, $roles)) {
                $ids[] = $row->id;
            }
        }

        return $ids;
    }
}
