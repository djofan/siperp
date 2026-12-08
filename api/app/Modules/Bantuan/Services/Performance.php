<?php

namespace App\Modules\Bantuan\Services;

use App\Modules\Bantuan\Models\Application;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class Performance
{
    public function report(array $input): array
    {
        $from = Carbon::parse($input['from'] ?? now('Asia/Jakarta')->subDays(29)->toDateString(), 'Asia/Jakarta')->startOfDay();
        $to = Carbon::parse($input['to'] ?? now('Asia/Jakarta')->toDateString(), 'Asia/Jakarta')->endOfDay();
        abort_if($from->gt($to), 422, 'Tanggal awal tidak boleh melewati tanggal akhir.');
        $start = $from->copy()->setTimezone(config('app.timezone'))->toDateTimeString();
        $end = $to->copy()->setTimezone(config('app.timezone'))->toDateTimeString();
        $people = DB::table('module_access')->join('modules', 'modules.id', '=', 'module_access.module_id')
            ->join('users', 'users.id', '=', 'module_access.user_id')
            ->leftJoin('bantuan_staff', 'bantuan_staff.user_id', '=', 'users.id')
            ->where('modules.slug', 'bantuan')->select('users.id', 'users.name', 'users.code', 'users.is_active', 'module_access.role', 'bantuan_staff.roles', 'bantuan_staff.region')->get();
        $rows = [];
        foreach ($people as $person) {
            $rows[$person->id] = $this->person($person, Access::expandRoles($person->role, $person->roles));
        }
        // Keep historical staff visible even after module access is removed.
        $historical = DB::table('users')->whereNotIn('id', array_keys($rows))
            ->where(function ($query) {
                $query->whereIn('id', DB::table('bantuan_events')->select('actor_id')->whereNotNull('actor_id'))
                    ->orWhereIn('id', DB::table('bantuan_applications')->select('created_by'))
                    ->orWhereIn('id', DB::table('bantuan_applications')->select('verifier_id')->whereNotNull('verifier_id'))
                    ->orWhereIn('id', DB::table('bantuan_applications')->select('distributor_id')->whereNotNull('distributor_id'));
            })
            ->select('id', 'name', 'code', 'is_active')->get();
        foreach ($historical as $person) {
            $rows[$person->id] = $this->person($person, []);
        }
        foreach (DB::table('bantuan_applications')->whereBetween('created_at', [$start, $end])->selectRaw('created_by, COUNT(*) as total')->groupBy('created_by')->get() as $created) {
            if (isset($rows[$created->created_by])) {
                $rows[$created->created_by]['createdApplications'] = (int) $created->total;
            }
        }
        foreach (DB::table('bantuan_events')->whereBetween('created_at', [$start, $end])->whereNotNull('application_id')
            ->selectRaw('actor_id, COUNT(DISTINCT application_id) as handled')->groupBy('actor_id')->get() as $handled) {
            if (isset($rows[$handled->actor_id])) {
                $rows[$handled->actor_id]['handledApplications'] = (int) $handled->handled;
            }
        }
        foreach (['submit' => 'submittedApplications', 'handover' => 'completedHandovers'] as $action => $metric) {
            foreach (DB::table('bantuan_events')->where('action', $action)->whereBetween('created_at', [$start, $end])
                ->selectRaw('actor_id, COUNT(DISTINCT application_id) as total')->groupBy('actor_id')->get() as $item) {
                if (isset($rows[$item->actor_id])) {
                    $rows[$item->actor_id][$metric] = (int) $item->total;
                }
            }
        }
        $events = DB::table('bantuan_events')->whereBetween('created_at', [$start, $end])
            ->selectRaw('actor_id, action, COUNT(*) as total, MAX(created_at) as latest')->groupBy('actor_id', 'action')->get();
        foreach ($events as $event) {
            if (! isset($rows[$event->actor_id])) {
                continue;
            }
            $row = &$rows[$event->actor_id];
            $row['actions'][$event->action] = (int) $event->total;
            $row['activityCount'] += (int) $event->total;
            if (! $row['lastActivityAt'] || $event->latest > $row['lastActivityAt']) {
                $row['lastActivityAt'] = $event->latest;
            }
            unset($row);
        }
        $settings = json_decode(DB::table('bantuan_settings')->where('key', 'general')->value('value'), true);
        $days = max(1, (int) ($settings['surveyReminderDays'] ?? 5));
        $deadlines = DB::table('bantuan_events')->whereIn('action', ['assign_survey', 'survey_return', 'survey_again'])
            ->whereIn('application_id', DB::table('bantuan_applications')->select('id')->where('status', 'survey_assigned')->whereNotNull('verifier_id'))
            ->selectRaw('application_id, MAX(created_at) as assigned')->groupBy('application_id')->pluck('assigned', 'application_id');
        $assignments = [];
        $submitted = [];
        $durations = [];
        $episode = [];
        // Encrypted audit details never leave Laravel. A reassignment closes the old episode.
        foreach (DB::table('bantuan_events')->whereIn('action', ['assign_survey', 'survey_submit', 'survey_decline', 'survey_return', 'survey_again', 'review1_reconsider', 'reopen'])
            ->where('created_at', '<=', $end)
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('created_at', [$start, $end])->orWhereIn('application_id',
                    DB::table('bantuan_events as period_events')->select('application_id')->where('action', 'survey_submit')->whereBetween('created_at', [$start, $end]));
            })->orderBy('created_at')->orderBy('id')->cursor() as $event) {
            if (in_array($event->action, ['review1_reconsider', 'reopen', 'survey_decline'], true)) {
                unset($episode[$event->application_id]);

                continue;
            }
            if (in_array($event->action, ['assign_survey', 'survey_return', 'survey_again'], true)) {
                try {
                    $details = json_decode(Crypt::decryptString($event->details), true);
                } catch (\Throwable) {
                    unset($episode[$event->application_id]);

                    continue;
                }
                $owner = $details['verifierId'] ?? null;
                if (! $owner) {
                    unset($episode[$event->application_id]);

                    continue;
                }
                $episode[$event->application_id] = ['owner' => $owner, 'at' => $event->created_at];
                if ($event->action === 'assign_survey' && $event->created_at >= $start) {
                    $assignments[$owner][$event->application_id] = true;
                }
            } elseif ($event->created_at >= $start && isset($rows[$event->actor_id])) {
                $submitted[$event->actor_id][$event->application_id] = true;
                $task = $episode[$event->application_id] ?? null;
                if ($task && $task['owner'] === $event->actor_id) {
                    $durations[$event->actor_id][] = max(0, Carbon::parse($task['at'])->diffInSeconds(Carbon::parse($event->created_at)));
                }
                unset($episode[$event->application_id]);
            } else {
                unset($episode[$event->application_id]);
            }
        }
        $tasks = [];
        $statusCounts = [];
        foreach (DB::table('bantuan_applications')->select('id', 'number', 'status', 'verifier_id', 'distributor_id', 'distribution_type', 'disbursed_at', 'created_by', 'created_at')->cursor() as $application) {
            $statusCounts[$application->status] = ($statusCounts[$application->status] ?? 0) + 1;
            $intake = in_array($application->status, ['draft', 'needs_data'], true);
            $owner = $intake ? $application->created_by : ($application->status === 'survey_assigned' ? $application->verifier_id
                : ($application->status === 'disbursed' ? $application->distributor_id : null));
            if (! $owner || ! isset($rows[$owner])) {
                continue;
            }
            $survey = $application->status === 'survey_assigned';
            $assigned = $intake ? $application->created_at : ($survey ? ($deadlines[$application->id] ?? null) : $application->disbursed_at);
            $due = $survey && $assigned ? Carbon::parse($assigned)->addDays($days) : null;
            $overdue = $due ? $due->lte(now()) : false;
            $rows[$owner][$intake ? 'activeIntakes' : ($survey ? 'activeSurveys' : 'activeHandovers')]++;
            if ($overdue) {
                $rows[$owner]['overdueSurveys']++;
            }
            $tasks[$owner][] = ['id' => $application->id, 'number' => $application->number, 'status' => $application->status,
                'assignedAt' => $assigned, 'dueAt' => $due?->toIso8601String(), 'overdue' => $overdue];
        }
        $shared = ['call_center' => ['screening', 'survey_assignment', 'survey_cc_review', 'approved'],
            'survey_approver' => ['review1'], 'approver' => ['review1', 'survey_submitted', 'review2', 'bypass_review'],
            'chair' => ['review1', 'survey_submitted', 'review2', 'bypass_review'],
            'fund_requester' => ['fund_ready', 'fund_submitted'], 'treasurer' => ['fund_approved', 'delivery_failed']];
        $proposalQueue = Application::where('status', 'screening')->select('id', 'applicant', 'created_by', 'intake_role', 'verifier_id')->get()->filter(fn ($application) => ProposalReview::isProposal($application));
        foreach ($rows as $id => &$row) {
            $row['assignedSurveys'] = count($assignments[$id] ?? []);
            $row['submittedSurveys'] = count($submitted[$id] ?? []);
            $times = $durations[$id] ?? [];
            $row['averageSurveyHours'] = $times ? round(array_sum($times) / count($times) / 3600, 1) : null;
            $row['timedSubmissions'] = count($times);
            $states = array_unique(array_merge([], ...array_map(fn ($role) => $shared[$role] ?? [], $row['roles'])));
            $row['sharedQueue'] = array_sum(array_map(fn ($status) => $statusCounts[$status] ?? 0, $states));
            if (! in_array('call_center', $row['roles'], true) && array_intersect($row['roles'], ['approver', 'chair', 'survey_approver'])) {
                $row['sharedQueue'] += $proposalQueue->filter(fn ($proposal) => ProposalReview::eligible($proposal, $id, $row['roles']))->count();
            }
        }
        unset($row);
        $detail = null;
        if (! empty($input['account'])) {
            $id = $input['account'];
            abort_unless(isset($rows[$id]), 404, 'Akun petugas tidak ditemukan dalam modul pengajuan.');
            $history = DB::table('bantuan_events as e')->leftJoin('bantuan_applications as a', 'a.id', '=', 'e.application_id')
                ->where('e.actor_id', $id)->whereBetween('e.created_at', [$start, $end])->orderByDesc('e.created_at')->orderByDesc('e.id')
                ->select('e.id', 'e.action', 'e.application_id as applicationId', 'a.number', 'e.from_status as fromStatus', 'e.to_status as toStatus', 'e.created_at as createdAt')
                ->paginate(25, ['*'], 'page', $input['page'] ?? 1);
            $kind = $input['kind'] ?? 'handled';
            $cases = DB::table('bantuan_applications as a');
            if ($kind === 'created') {
                $cases->where('a.created_by', $id)->whereBetween('a.created_at', [$start, $end]);
            } else {
                $actions = DB::table('bantuan_events')->select('application_id')->where('actor_id', $id)->whereBetween('created_at', [$start, $end]);
                if ($kind !== 'handled') {
                    $actions->where('action', $kind === 'submitted' ? 'submit' : 'handover');
                }
                $cases->whereIn('a.id', $actions);
            }
            $casePage = $cases->orderByDesc('a.created_at')->orderBy('a.id')->select('a.id', 'a.number', 'a.status', 'a.created_at as createdAt', 'a.completed_at as completedAt')
                ->paginate(25, ['*'], 'casesPage', $input['casesPage'] ?? 1);
            $caseItems = array_map(function ($item) {
                $item->createdAt = Carbon::parse($item->createdAt)->toIso8601String();
                $item->completedAt = $item->completedAt ? Carbon::parse($item->completedAt)->toIso8601String() : null;

                return $item;
            }, $casePage->items());
            $personal = $tasks[$id] ?? [];
            usort($personal, fn ($a, $b) => ((int) $b['overdue'] <=> (int) $a['overdue']) ?: strcmp($a['assignedAt'] ?? '9999', $b['assignedAt'] ?? '9999') ?: strcmp($a['id'], $b['id']));
            $taskPage = (int) ($input['taskPage'] ?? 1);
            $detail = ['taskPage' => $taskPage, 'taskLastPage' => max(1, (int) ceil(count($personal) / 25)), 'cases' => $caseItems, 'caseTotal' => $casePage->total(), 'casePage' => $casePage->currentPage(), 'caseLastPage' => $casePage->lastPage(), 'kind' => $kind,
                'account' => $rows[$id], 'tasks' => array_slice($personal, ($taskPage - 1) * 25, 25), 'taskTotal' => count($tasks[$id] ?? []),
                'history' => $history->items(), 'total' => $history->total(), 'lastPage' => $history->lastPage(), 'page' => $history->currentPage()];
        }
        foreach ($rows as &$row) {
            $row['lastActivityAt'] = $row['lastActivityAt'] ? Carbon::parse($row['lastActivityAt'])->toIso8601String() : null;
        }
        unset($row);
        if ($detail) {
            $detail['account'] = $rows[$input['account']];
            $detail['history'] = array_map(function ($event) {
                $event->createdAt = Carbon::parse($event->createdAt)->toIso8601String();

                return $event;
            }, $detail['history']);
            $detail['tasks'] = array_map(function ($task) {
                $task['assignedAt'] = $task['assignedAt'] ? Carbon::parse($task['assignedAt'])->toIso8601String() : null;

                return $task;
            }, $detail['tasks']);
        }
        $accounts = array_values($rows);
        usort($accounts, fn ($a, $b) => strcasecmp($a['name'], $b['name']) ?: strcmp($a['id'], $b['id']));

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'generatedAt' => now()->toIso8601String(),
            'surveyReminderDays' => $days, 'accounts' => $accounts, 'detail' => $detail];
    }

    private function person(object $person, array $roles): array
    {
        return ['id' => $person->id, 'name' => $person->name, 'code' => $person->code, 'active' => (bool) $person->is_active,
            'roles' => $roles, 'region' => $person->region ?? null, 'createdApplications' => 0, 'handledApplications' => 0, 'submittedApplications' => 0, 'completedHandovers' => 0, 'activityCount' => 0, 'actions' => [], 'lastActivityAt' => null,
            'activeIntakes' => 0, 'activeSurveys' => 0, 'activeHandovers' => 0, 'overdueSurveys' => 0];
    }
}
