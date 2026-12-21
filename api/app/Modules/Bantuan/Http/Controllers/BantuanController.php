<?php

namespace App\Modules\Bantuan\Http\Controllers;

use App\Modules\Bantuan\Models\Application;
use App\Modules\Bantuan\Services\Access;
use App\Modules\Bantuan\Services\ApplicationQuery;
use App\Modules\Bantuan\Services\Intake;
use App\Modules\Bantuan\Services\Journal;
use App\Modules\Bantuan\Services\Workflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BantuanController
{
    private function settings(): array
    {
        return ['surveyReminderDays' => 5, ...json_decode(DB::table('bantuan_settings')->where('key', 'general')->value('value'), true, 512, JSON_THROW_ON_ERROR)];
    }

    public function viewer(Request $request, Access $access)
    {
        return response()->json(['data' => ['id' => $request->user()->id, 'name' => $request->user()->name,
            'role' => $access->role($request), 'roles' => $access->roles($request), 'canBypass' => $access->bypass($request),
            'canChooseModules' => $request->user()->is_superadmin || DB::table('module_access')->where('user_id', $request->user()->id)->where('role', 'admin')->exists(),
            'settings' => $this->settings()]]);
    }

    public function switchRole(Request $request, Access $access, Journal $journal)
    {
        $role = $request->validate(['role' => 'required|string|max:50'])['role'];
        abort_unless(in_array($role, $access->roles($request), true), 403, 'Peran ini tidak diberikan kepada akun Anda.');
        DB::table('bantuan_active_roles')->updateOrInsert(['session_key' => $access->sessionKey($request)], ['user_id' => $request->user()->id, 'role' => $role]);
        $journal->record($request, null, 'switch_role', null, ['role' => $role]);
        return response()->json(['data' => ['role' => $role]]);
    }

    private function summary(Application $row): array
    {
        $applicant = $row->applicant ?? [];
        $location = \App\Modules\Bantuan\Services\AddressSummary::make($applicant, $row->region);
        return ['id' => $row->id, 'number' => $row->number, 'name' => $row->name, 'status' => $row->status,
            'intakeType' => $applicant['intakeType'] ?? 'new',
            'manualVerifierName' => $row->manual_process['verifier']['name'] ?? null,
            'manualDistributorName' => $row->manual_process['distributor']['name'] ?? null,
            'shortLocation' => mb_substr($location ?: trim((string) $row->region), 0, 100),
            'createdBy' => $row->created_by, 'intakeRole' => $row->intake_role,
            'program' => $row->program, 'region' => $row->region, 'source' => $row->source, 'amount' => $row->amount,
            'verifierId' => $row->verifier_id, 'distributorId' => $row->distributor_id, 'distributionType' => $row->distribution_type,
            'version' => $row->version, 'createdAt' => $row->created_at->toIso8601String(), 'updatedAt' => $row->updated_at->toIso8601String(),
            'disbursedAt' => $row->disbursed_at?->toDateString(), 'completedAt' => $row->completed_at?->toDateString()];
    }

    private function applicantHistory(Request $request, Access $access, string $nikHash, ?string $excludeId = null)
    {
        $rows = $access->scope(Application::query(), $request)->where('nik_hash', $nikHash)
            ->when($excludeId, fn ($query) => $query->where('id', '!=', $excludeId))
            ->latest('created_at')->orderBy('id')->get(['id', 'number', 'program', 'status', 'amount', 'created_at', 'created_by', 'intake_role', 'source', 'disbursed_at', 'completed_at', 'handover']);
        $creators = DB::table('users')->whereIn('id', $rows->pluck('created_by')->filter()->unique())->pluck('name', 'id');

        return $rows->map(fn ($item) => [
            'id' => $item->id, 'number' => $item->number, 'program' => $item->program,
            'status' => $item->status, 'amount' => $item->amount,
            'createdAt' => $item->created_at->toIso8601String(),
            'createdByName' => $creators[$item->created_by] ?? null, 'intakeRole' => $item->intake_role,
            'source' => $item->source, 'disbursedAt' => $item->disbursed_at?->toDateString(),
            'completedAt' => $item->completed_at?->toDateString(),
            'handedOverAt' => $item->handover['date'] ?? null,
            'handedOverAmount' => isset($item->handover['amount']) ? (int) $item->handover['amount'] : null,
        ]);
    }

    public function index(Request $request, Access $access, ApplicationQuery $listing)
    {
        $data = $listing->filters($request);
        $query = $listing->build($request, $access, $data);
        $rows = $listing->ordered(clone $query, $data)->paginate($data['perPage'] ?? 20);
        $surveySubmissions = DB::table('bantuan_events')
            ->whereIn('application_id', $rows->getCollection()->where('status', 'survey_cc_review')->pluck('id'))
            ->where('action', 'survey_submit')->groupBy('application_id')
            ->selectRaw('application_id, MAX(created_at) as submitted_at')->pluck('submitted_at', 'application_id');
        $rejected = $rows->getCollection()->filter(fn ($row) => str_starts_with($row->status, 'rejected'));
        $rejections = $rejected->isEmpty() ? collect() : DB::table('bantuan_events')
            ->whereIn('application_id', $rejected->pluck('id'))->where('to_status', 'like', 'rejected%')
            ->whereColumn('from_status', '!=', 'to_status')->orderByDesc('created_at')->orderByDesc('id')
            ->get(['application_id', 'to_status', 'details'])->groupBy('application_id');
        $scope = $access->scope(Application::query(), $request);
        $options = ['programs' => (clone $scope)->whereNotNull('program')->distinct()->orderBy('program')->pluck('program'),
            'regions' => (clone $scope)->whereNotNull('region')->where('region', '!=', '')->distinct()->orderBy('region')->pluck('region')];

        $summary = ! empty($data['summary']) ? [
            'total' => $rows->total(), 'byStatus' => (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'approvedAmount' => (int) (clone $query)->whereNotIn('status', ['cancelled', 'rejected_t2', 'rejected_bypass', 'returned'])->sum('amount'),
            'disbursedAmount' => (int) (clone $query)->whereIn('status', ['disbursed', 'completed', 'delivery_failed'])->sum('amount'),
            'completedAmount' => (int) (clone $query)->where('status', 'completed')->cursor()->sum(fn ($row) => $row->handover['amount'] ?? $row->amount),
            'overdue' => (clone $query)->where('status', 'disbursed')->where('disbursed_at', '<', now()->subDays($this->settings()['distributionDays']))->count(),
        ] : null;
        return response()->json(['data' => $rows->getCollection()->map(function ($row) use ($rejections, $surveySubmissions, $access, $request) {
            $event = $rejections->get($row->id)?->firstWhere('to_status', $row->status);
            $reason = $event ? (json_decode(Crypt::decryptString($event->details), true)['reason'] ?? null) : null;
            if ($reason && !$access->sensitive($request, $row)) $reason = preg_replace('/[0-9]{7,}/', '********', $reason);
            $submittedAt = $surveySubmissions->get($row->id);
            return [...$this->summary($row), 'rejectionReason'=>$reason,
                'surveySubmittedAt' => $submittedAt ? \Carbon\CarbonImmutable::parse($submittedAt, config('app.timezone'))->toIso8601String() : null];
        }), 'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'per_page' => $rows->perPage(), 'filterOptions' => $options, 'summary' => $summary]);
    }

    public function show(Request $request, string $id, Access $access)
    {
        // Monitoring grants read access only; mutations still use Access::find and workflow rules.
        $row = $access->canMonitor($request)
            ? Application::query()->where(function ($query) use ($access, $request) {
                $query->whereIn('status', Access::ONGOING)->orWhereIn('id', $access->scope(Application::query(), $request)->select('id'));
            })->findOrFail($id)
            : $access->find($request, $id);
        $applicant = $row->applicant;
        $sensitive = $access->sensitive($request, $row);
        $canSeeInternalNotes = $access->canSeeInternalNotes($request, $row);
        if (! $sensitive) {
            $private = $applicant;
            $applicant = ['name' => $applicant['name'], 'nik' => substr($applicant['nik'], 0, 6).'xxxxxxxxxx',
                'city' => ($applicant['city'] ?? null), 'district' => ($applicant['district'] ?? null), 'publicationConsent' => $applicant['publicationConsent'] ?? false];
            if ($access->has($request, ['treasurer']) && $row->distribution_type === 'direct') {
                foreach (['street', 'rtRw', 'village', 'phone'] as $field) $applicant[$field] = $private[$field] ?? null;
            }
        }
        $duplicates = $access->scope(Application::query(), $request)->where('nik_hash', $row->nik_hash)->where('id', '!=', $row->id)->count();
        $documents = DB::table('bantuan_documents')->where('application_id', $id)->whereNull('deleted_at');
        if (! $sensitive) {
            $documents->whereNotIn('kind', ['ktp', 'kk', 'supporting', 'sktm', 'face', 'survey_recipient', 'survey_front', 'survey_inside', 'survey_environment', 'survey_other']);
        }
        $events = DB::table('bantuan_events')->leftJoin('users', 'users.id', '=', 'bantuan_events.actor_id')->where('application_id', $id)
            ->orderBy('bantuan_events.created_at')->get(['bantuan_events.id', 'action', 'from_status', 'to_status', 'actor_role', 'bantuan_events.created_at', 'users.name as actorName', 'details'])
            ->map(function ($event) use ($sensitive, $canSeeInternalNotes) {
                $details = json_decode(Crypt::decryptString($event->details), true);
                $event->manual = $sensitive ? ($details['manual'] ?? null) : null;
                $event->reason = $details['reason'] ?? null;
                if ($event->action === 'comment' && ! $canSeeInternalNotes) $event->reason = null;
                $event->previousAmount = $details['previousAmount'] ?? null;
                $event->amount = $details['amount'] ?? null;
                if ($event->reason && ! $sensitive) {
                    $event->reason = preg_replace('/[0-9]{7,}/', '********', $event->reason);
                }
                unset($event->details);

                return $event;
            });

        $funding = DB::table('bantuan_funding_request_items')->join('bantuan_funding_requests', 'bantuan_funding_requests.id', '=', 'bantuan_funding_request_items.funding_request_id')
            ->where('active_application_id', $row->id)->first(['bantuan_funding_requests.id', 'bantuan_funding_requests.number']);
        return response()->json(['data' => [...$this->summary($row), 'applicant' => $applicant, 'fundingRequest' => $funding,
            'surveyDeadline' => app(\App\Modules\Bantuan\Services\Reminders::class)->surveyDeadline($row),
              'manualProcess' => $sensitive ? $row->manual_process : ($access->has($request, ['treasurer'])
                  ? ['transferRecipient' => $row->manual_process['transferRecipient'] ?? null] : null),
              'surveyLocation' => $sensitive ? $row->survey_location : null,
            'bypassReason' => $row->bypass_reason, 'survey' => $sensitive ? $row->survey : null, 'handover' => $row->handover,
            'fundReference' => $row->fund_reference, 'duplicateCount' => $duplicates,
            'duplicateApplications' => $this->applicantHistory($request, $access, $row->nik_hash, $row->id),
            'documents' => $documents->get(['id', 'kind', 'mime', 'created_at', 'used_at', 'caption', 'photo_location'])->map(function ($doc) { $doc->location = \App\Modules\Bantuan\Services\PhotoLocation::present($doc->photo_location); unset($doc->photo_location); $doc->caption = $doc->caption ? Crypt::decryptString($doc->caption) : null; return $doc; }), 'events' => $events]])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, Intake $intake)
    {
        $row = $intake->save($request);

        return response()->json(['data' => $this->summary($row)], 201);
    }

    public function update(Request $request, string $id, Intake $intake)
    {
        return response()->json(['data' => $this->summary($intake->save($request, $id))]);
    }

    public function manualProcess(Request $request, string $id, \App\Modules\Bantuan\Services\ManualProcesses $manual)
    {
        $manual->record($request, $id);
        return $this->show($request, $id, app(Access::class));
    }

    public function action(Request $request, string $id, string $action, Workflow $workflow)
    {
        return response()->json(['data' => $this->summary($workflow->perform($request, $id, $action))]);
    }

    public function destroy(Request $request, string $id, Access $access, \App\Modules\Bantuan\Services\ApplicationDeletion $deletion)
    {
        $access->allow($request, ['call_center', 'verifier', 'requester']);
        $input = $request->validate(['version' => 'required|integer|min:1', 'confirmation' => 'nullable|string']);
        $paths = DB::transaction(function () use ($request, $id, $access, $input, $deletion) {
            $row = $access->find($request, $id, true);
            abort_unless($access->has($request, ['admin', 'call_center']) || $row->created_by === $request->user()->id, 403, 'Hanya draft sendiri yang dapat dihapus.');
            abort_unless($row->version === $input['version'], 409, 'Data sudah berubah. Muat ulang terlebih dahulu.');
            if ($row->status !== 'draft') {
                abort_unless($access->has($request, ['admin', 'call_center']), 409, 'Pengajuan sudah dikirim. Gunakan Batalkan pengajuan, bukan hapus.');
                abort_unless(($input['confirmation'] ?? '') === $row->number, 422, 'Ketik nomor pengajuan untuk mengonfirmasi hapus permanen.');
            }

            return $deletion->records([$row->id]);
        });
        $deletion->files($paths);

        return response()->json(['ok' => true]);
    }

    public function batch(Request $request, Workflow $workflow)
    {
        $input = $request->validate(['action' => 'required|in:approve,fund_submit,fund_approve,fund_reject,disburse',
            'items' => 'required|array|min:1|max:50', 'items.*.id' => 'required|uuid|distinct', 'items.*.version' => 'required|integer|min:1',
            'items.*.amount' => 'nullable|integer|min:1', 'items.*.transferAmount' => 'nullable|integer|min:1']);
        $results = DB::transaction(function () use ($request, $input, $workflow) {
            $result = [];
            if ($input['action'] === 'disburse') {
                app(Access::class)->allow($request, ['treasurer']);
                $rows = app(Access::class)->scope(Application::query(), $request)->whereIn('id', array_column($input['items'], 'id'))->orderBy('id')->lockForUpdate()->get();
                $request->validate(['totalAmount' => 'required|integer|min:1']);
                abort_unless($rows->count() === count($input['items']) && $rows->every(fn ($row) => $row->distribution_type === 'verifier')
                    && $rows->pluck('distributor_id')->unique()->count() === 1, 422, 'Pencairan massal hanya untuk satu Verifikator penyalur.');
                abort_unless((int) $request->input('totalAmount') === (int) $rows->sum('amount'), 422, 'Total transfer harus sesuai jumlah nominal semua penerima.');
            }
            // A stable lock order prevents concurrent batch deadlocks.
            $items = collect($input['items'])->sortBy('id');
            foreach ($items as $item) {
                $copy = clone $request;
                $copy->merge($item);
                $result[] = $this->summary($workflow->perform($copy, $item['id'], $input['action']));
            }

            return $result;
        }, 3);

        return response()->json(['data' => $results]);
    }

    public function duplicate(Request $request, Access $access, Intake $intake)
    {
        $access->allow($request, ['call_center', 'verifier', 'requester']);
        $data = $request->validate(['nik' => 'required|digits:16', 'excludeId' => 'nullable|uuid']);
        $hash = $intake->nikHash($data['nik']);
        return response()->json(['data' => ['count' => $access->scope(Application::query(), $request)->where('nik_hash', $hash)
            ->when($data['excludeId'] ?? null, fn ($query, $id) => $query->where('id', '!=', $id))->count(),
            'applications' => $this->applicantHistory($request, $access, $hash, $data['excludeId'] ?? null)]]);
    }

    public function searchApplicants(Request $request, Access $access, Intake $intake)
    {
        $access->allow($request, ['call_center', 'verifier', 'requester']);
        $data = $request->validate(['query' => 'required|string|min:2|max:191', 'excludeId' => 'nullable|uuid']);
        $term = trim($data['query']);
        if (strlen($term) < 2 || (ctype_digit($term) && strlen($term) !== 16)) return response()->json(['data' => []]);
        $query = $access->scopeSensitive(Application::query(), $request)
            ->when($data['excludeId'] ?? null, fn ($q, $id) => $q->where('id', '!=', $id));
        if (ctype_digit($term)) $query->where('nik_hash', $intake->nikHash($term));
        else $query->where('name', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%');
        $people = $query->latest('created_at')->orderBy('id')->limit(100)->get()->unique('nik_hash')->take(12);
        return response()->json(['data' => $people->map(fn ($row) => ['id' => $row->id, 'name' => $row->name,
            'nikLabel' => substr($row->applicant['nik'], 0, 6).'••••••'.substr($row->applicant['nik'], -4),
            'program' => $row->program, 'createdAt' => $row->created_at->toIso8601String()])->values()]);
    }

    public function document(Request $request, string $id, Access $access, Journal $journal)
    {
        return DB::transaction(function () use ($request, $id, $access, $journal) {
            $row = $access->find($request, $id, true);
            $data = $request->validate(['kind' => 'required|in:face,ktp,kk,supporting,sktm,survey_recipient,survey_front,survey_inside,survey_environment,survey_other,transfer,handover,certificate,receipt,education_other,handover_supporting,return',
                'file' => \App\Modules\Bantuan\Services\Attachment::RULES, 'clientId' => 'nullable|uuid', 'caption' => 'nullable|string|max:1000']);
            $photoLocation = \App\Modules\Bantuan\Services\PhotoLocation::fromRequest($request);
            $kind = $data['kind'];
            $access->documentRole($request, $row, $kind);
            $additionalReport = ($row->applicant['intakeType'] ?? null) === 'other'
                && $row->status === 'completed' && in_array($kind, ['supporting', 'receipt'], true);
            abort_if(in_array($row->status, ['completed', 'returned', 'cancelled'], true) && !$additionalReport && !$access->has($request, ['admin']), 409, 'Pengajuan sudah ditutup. Dokumen tidak dapat ditambahkan.');
            $docId = $data['clientId'] ?? (string) Str::uuid();
            $existing = DB::table('bantuan_documents')->where('id', $docId)->first();
            if ($existing) {
                abort_unless($existing->application_id === $id && $existing->uploaded_by === $request->user()->id && $existing->kind === $kind && ! $existing->deleted_at, 409, 'Identitas unggahan sudah digunakan.');
                return response()->json(['data' => ['id' => $existing->id, 'kind' => $existing->kind]]);
            }
            $path = 'bantuan/'.$row->id.'/'.$docId.'.enc';
            $written = Storage::disk('local')->put($path, Crypt::encryptString(file_get_contents($data['file']->getRealPath())));
            abort_unless($written, 503, 'Penyimpanan dokumen gagal.');
            DB::table('bantuan_documents')->insert(['id' => $docId, 'application_id' => $id, 'kind' => $kind, 'path' => $path,
                'photo_location' => $photoLocation, 'caption' => isset($data['caption']) ? Crypt::encryptString($data['caption']) : null, 'mime' => $data['file']->getMimeType(), 'uploaded_by' => $request->user()->id, 'created_at' => now()]);
            $journal->record($request, $row, 'upload_document', $row->status, ['documentId' => $docId, 'kind' => $kind]);

            return response()->json(['data' => ['id' => $docId, 'kind' => $kind]], 201);
        });
    }

    public function download(Request $request, string $id, Access $access, Journal $journal)
    {
        $doc = DB::table('bantuan_documents')->where('id', $id)->whereNull('deleted_at')->firstOrFail();
        $row = $access->find($request, $doc->application_id);
        if (in_array($doc->kind, ['face', 'ktp', 'kk', 'supporting', 'sktm'], true) || str_starts_with($doc->kind, 'survey_')) {
            abort_unless($access->sensitive($request, $row), 403);
        }
        $journal->record($request, $row, 'read_document', $row->status, ['documentId' => $id]);
        $bytes = Crypt::decryptString(Storage::disk('local')->get($doc->path));

        return response($bytes, 200, \App\Modules\Bantuan\Services\Attachment::headers($doc->mime, $doc->id));
    }

    public function dashboard(Request $request, Access $access, ApplicationQuery $listing)
    {
        $q = $listing->build($request, $access, $listing->filters($request));
        $days = $this->settings()['distributionDays'];

        return response()->json(['data' => [
            'santunanTasks' => $this->santunanTasks($request, $access),
            'personal' => [
                'created' => (clone $q)->where('created_by', $request->user()->id)->count(),
                'surveyed' => DB::table('bantuan_events')->where('actor_id', $request->user()->id)->where('action', 'survey_submit')->whereIn('application_id', (clone $q)->select('bantuan_applications.id'))->distinct()->count('application_id'),
                'distributed' => (clone $q)->where('status', 'completed')->where('distributor_id', $request->user()->id)->count(),
                'distributedAmount' => (int) (clone $q)->where('status', 'completed')->where('distributor_id', $request->user()->id)->cursor()->sum(fn ($row) => $row->handover['amount'] ?? $row->amount),
            ],
            'total' => (clone $q)->count(), 'byStatus' => (clone $q)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'taskCounts' => [
                'stage_one_review' => $access->has($request, ['admin', 'call_center', 'approver', 'chair', 'survey_approver']) ? $listing->task(clone $q, $request, $access, 'stage_one_review')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status') : [],
                'proposal_review' => $access->has($request, ['admin', ...\App\Modules\Bantuan\Services\ProposalReview::ROLES]) ? $listing->task(clone $q, $request, $access, 'proposal_review')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status') : [],
                'survey' => $listing->task(clone $q, $request, $access, 'survey')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
                'distribution' => $listing->task(clone $q, $request, $access, 'distribution')->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            ],
            'byProgram' => (clone $q)->selectRaw('program, COUNT(*) as total')->groupBy('program')->pluck('total', 'program'),
            'bySource' => (clone $q)->selectRaw('source, COUNT(*) as total')->groupBy('source')->pluck('total', 'source'),
            'approvedAmount' => (int) (clone $q)->whereNotIn('status', ['cancelled', 'rejected_t2', 'rejected_bypass', 'returned'])->sum('amount'),
            'disbursedAmount' => (int) (clone $q)->whereIn('status', ['disbursed', 'completed', 'delivery_failed'])->sum('amount'),
            'completedAmount' => (int) (clone $q)->where('status', 'completed')->cursor()->sum(fn ($row) => $row->handover['amount'] ?? $row->amount),
            'overdue' => (clone $q)->where('status', 'disbursed')->where('disbursed_at', '<', now()->subDays($days))->count(),
            'tickets' => (clone $q)->where('status', 'fund_approved')->selectRaw('distributor_id, distribution_type, COUNT(*) as total, SUM(amount) as amount')->groupBy('distributor_id', 'distribution_type')->get(),
        ]]);
    }

    private function santunanTasks(Request $request, Access $access): array
    {
        $open = DB::table('bantuan_santunan')->where('distribution_status', 'process');
        $transfer = $access->has($request, ['admin', 'treasurer'])
            ? (clone $open)->where('transfer_status', 'pending')->count() : 0;
        $handover = 0;
        if ($access->has($request, ['admin', 'volunteer', 'verifier'])) {
            $query = (clone $open)->where('transfer_status', 'transferred');
            if (! $access->has($request, ['admin'])) {
                $query->where(function ($assigned) use ($request, $access) {
                    $assigned->whereRaw('1 = 0');
                    if ($access->has($request, ['volunteer'])) {
                        $assigned->orWhere('volunteer_id', $request->user()->id);
                    }
                    $assigned->orWhere('companion_id', $request->user()->id);
                });
            }
            $handover = $query->count();
        }

        return ['transfer_pending' => $transfer, 'handover_pending' => $handover];
    }

    public function notifications(Request $request)
    {
        return response()->json(['data' => DB::table('bantuan_notifications')->where('user_id', $request->user()->id)->latest('created_at')->limit(50)->get()]);
    }

    public function export(Request $request, Access $access, ApplicationQuery $listing)
    {
        $access->allow($request, ['approver', 'chair', 'fund_requester', 'treasurer']);
        $filters = $listing->filters($request);
        app(Journal::class)->record($request, null, 'export_summary', null);

        return response()->streamDownload(function () use ($request, $access, $listing, $filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nomor', 'Nama', 'Program', 'Wilayah', 'Jalur', 'Status', 'Nominal', 'Tanggal'], ',', '"', '');
            foreach ($listing->ordered($listing->build($request, $access, $filters), $filters)->cursor() as $row) {
                $values = [$row->number, $row->name, $row->program, $row->region, $row->source, $row->status, $row->amount, $row->created_at->toDateString()];
                fputcsv($out, array_map(fn ($v) => preg_match('/^[=+@\\-\\t\\r]/u', (string) $v) ? "'".$v : $v, $values), ',', '"', '');
            }
            fclose($out);
        }, 'ringkasan-bantuan-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    public function readAllNotifications(Request $request)
    {
        $readAt = now();
        DB::table('bantuan_notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => $readAt]);
        return response()->json(['data' => ['read_at' => $readAt->toIso8601String()]]);
    }

    public function readNotification(Request $request, string $id)
    {
        DB::table('bantuan_notifications')->where('id', $id)->where('user_id', $request->user()->id)->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function audit(Request $request, Access $access)
    {
        $access->allow($request, ['chair']);
        $filters = $request->validate(['search' => 'nullable|string|max:191', 'role' => 'nullable|string|max:50', 'action' => 'nullable|string|max:100',
            'from' => 'nullable|date_format:Y-m-d', 'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])]]);
        $query = DB::table('bantuan_events')->leftJoin('users', 'users.id', '=', 'bantuan_events.actor_id')
            ->leftJoin('bantuan_applications', 'bantuan_applications.id', '=', 'bantuan_events.application_id')
            ->select(['bantuan_events.*', 'users.name as actorName', 'bantuan_applications.number as applicationNumber']);
        if (! empty($filters['role'])) $query->where('actor_role', $filters['role']);
        if (! empty($filters['action'])) $query->where('action', $filters['action']);
        if (! empty($filters['from'])) $query->whereDate('bantuan_events.created_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->whereDate('bantuan_events.created_at', '<=', $filters['to']);
        if (! empty($filters['search'])) $query->where(fn ($q) => $q->where('users.name', 'like', '%'.$filters['search'].'%')->orWhere('bantuan_applications.number', 'like', '%'.$filters['search'].'%'));
        $rows = $query->orderByDesc('bantuan_events.created_at')->orderBy('bantuan_events.id')->paginate(30);
        $rows->setCollection($rows->getCollection()->map(function ($event) {
            $event->details = json_decode(Crypt::decryptString($event->details), true);

            return $event;
        }));

        return response()->json($rows);
    }

    public function master(Request $request, Access $access, Journal $journal)
    {
        $access->allow($request, []);
        if ($request->isMethod('PUT')) {
            $input = $request->validate(['programs' => 'required|array|min:1|max:30', 'programs.*' => 'required|string|max:191',
                'regions' => 'present|array|max:100', 'regions.*' => 'required|string|max:191', 'housing' => 'required|array|min:1|max:20',
                'housing.*' => 'required|string|max:191', 'minimumSurveyPhotos' => 'required|integer|min:5|max:30',
                'distributionDays' => 'required|integer|min:1|max:365', 'surveyReminderDays' => 'sometimes|integer|min:1|max:365', 'closingText' => 'nullable|string|max:10000']);
            $input['surveyReminderDays'] ??= $this->settings()['surveyReminderDays'];
            DB::transaction(function () use ($request, $input, $journal) {
                DB::table('bantuan_settings')->where('key', 'general')->update(['value' => json_encode($input)]);
                $journal->record($request, null, 'update_settings', null, $input);
            });
        }

        return response()->json(['data' => $this->settings()]);
    }
}
