<?php

namespace App\Modules\Bantuan\Services;

use App\Modules\Bantuan\Models\Application;

final class StageOneReview
{
    public static function canApproveOwn(Application $row, string $userId, array $roles): bool
    {
        return $row->created_by === $userId
            && $row->verifier_id !== $userId
            && (bool) array_intersect($roles, ['call_center', 'approver', 'chair', 'survey_approver']);
    }
}
