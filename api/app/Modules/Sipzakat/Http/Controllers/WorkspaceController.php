<?php

namespace App\Modules\Sipzakat\Http\Controllers;

use App\Modules\Sipzakat\Http\Requests\CalculateRequest;
use App\Modules\Sipzakat\Http\Requests\ListRequest;
use App\Modules\Sipzakat\Http\Resources\IncomeResource;
use App\Modules\Sipzakat\Http\Resources\MuzakkiResource;
use App\Modules\Sipzakat\Http\Resources\SummaryResource;
use App\Modules\Sipzakat\Models\Income;
use App\Modules\Sipzakat\Models\Muzakki;
use App\Modules\Sipzakat\Services\ReceivingOfficers;
use App\Modules\Sipzakat\Services\SignatureTemplate;
use App\Modules\Sipzakat\Services\Workflow;
use App\Modules\Sipzakat\Services\ZakatCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkspaceController
{
    public function calculate(CalculateRequest $request, ZakatCalculator $calculator): SummaryResource
    {
        return new SummaryResource($calculator->calculate($request->validated()));
    }

    public function overview(ListRequest $request): SummaryResource
    {
        $query = $this->incomeQuery($request);
        $groups = (clone $query)->where('status', 'paid')->selectRaw('fund_type_id, COUNT(*) AS count, SUM(amount) AS amount')->groupBy('fund_type_id')->get();

        return new SummaryResource(['role' => $request->attributes->get('module_role'),
            'canWrite' => $request->attributes->get('module_role') !== 'viewer',
            'canManage' => in_array($request->attributes->get('module_role'), ['admin', 'superadmin'], true),
            'muzakkiCount' => Muzakki::whereNull('archived_at')->count(), 'incomeCount' => (clone $query)->count(),
            'paidAmount' => (string) (clone $query)->where('status', 'paid')->sum('amount'),
            'waitingCount' => (clone $query)->where('status', 'waiting')->count(),
            'byFund' => $groups->map(fn ($r) => ['fundTypeId' => $r->fund_type_id, 'count' => (int) $r->count, 'amount' => (string) $r->amount])->all()]);
    }

    public function references(Request $request): SummaryResource
    {
        $data = $request->validate(['kind' => ['sometimes', Rule::in(['fund_types', 'programs', 'zakat_types', 'institution_types', 'jobs', 'provinces', 'regencies', 'districts'])], 'parentId' => ['sometimes', 'string', 'max:100'], 'q' => ['sometimes', 'string', 'max:200']]);
        $kind = $data['kind'] ?? null;
        $query = DB::table('sipzakat_references')->orderBy('name')->orderBy('reference_id');
        if ($kind) {
            $query->where('kind', $kind);
            if (in_array($kind, ['regencies', 'districts'], true)) {
                abort_unless(isset($data['parentId']), 422, 'Pilih wilayah induk terlebih dahulu.');
            }
            if (isset($data['parentId'])) {
                $query->where('parent_id', $data['parentId']);
            }
            if (isset($data['q'])) {
                $query->where('name', 'like', '%'.$data['q'].'%');
            }
        } else {
            $query->whereIn('kind', ['fund_types', 'programs', 'zakat_types', 'institution_types', 'jobs', 'provinces']);
        }

        return new SummaryResource(['receivingOfficers' => ReceivingOfficers::NAMES, 'items' => $query->limit(300)->get(['kind', 'reference_id', 'name', 'parent_id'])->map(fn ($r) => ['kind' => $r->kind, 'id' => $r->reference_id, 'name' => $r->name, 'parentId' => $r->parent_id])->all()]);
    }

    public function createReference(Request $request, Workflow $workflow)
    {
        $workflow->writer($request, true);
        $data = $request->validate(['requestId' => ['required', 'uuid'], 'kind' => ['required', Rule::in(['fund_types', 'programs', 'zakat_types', 'institution_types', 'jobs'])], 'name' => ['required', 'string', 'max:191']]);
        $id = $workflow->run($request, 'reference.create', $data, function () use ($data) {
            $id = (string) Str::uuid();
            DB::table('sipzakat_references')->insert(['kind' => $data['kind'], 'reference_id' => $id, 'name' => trim($data['name']), 'payload' => '{}']);

            return [$id, null, ['kind' => $data['kind'], 'name' => $data['name']]];
        });

        return (new SummaryResource(['id' => $id]))->response()->setStatusCode(201)->header('Location', url('/api/v1/sipzakat/references?kind='.$data['kind']));
    }

    public function muzakkiIndex(ListRequest $request)
    {
        $q = Muzakki::query()->whereNull('archived_at');
        if ($search = $request->validated('q')) {
            $q->where('name', 'like', '%'.$search.'%');
        }

        return MuzakkiResource::collection($q->orderBy('name')->orderBy('id')->paginate($request->perPage())->withQueryString());
    }

    public function muzakkiShow(string $id): MuzakkiResource
    {
        return new MuzakkiResource(Muzakki::findOrFail($id));
    }

    public function saveMuzakki(Request $request, Workflow $workflow, ?string $id = null)
    {
        $workflow->writer($request);
        $rules = ['requestId' => ['required', 'uuid'], 'name' => [$id ? 'sometimes' : 'required', 'required', 'string', 'max:191'], 'typeId' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:191'], 'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ()-]{8,30}$/'], 'address' => ['nullable', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:5000']];
        foreach (['gender', 'nik', 'npwp', 'npwz', 'birthPlace', 'jobId', 'institutionId', 'provinceId', 'regencyId', 'districtId'] as $key) {
            $rules[$key] = ['nullable', 'string', 'max:191'];
        }
        foreach (['birthDate', 'haulDate'] as $key) {
            $rules[$key] = ['nullable', 'date_format:Y-m-d'];
        }
        if ($id) {
            $rules['version'] = ['required', 'integer', 'min:1'];
            $rules['reason'] = ['required', 'string', 'min:5', 'max:2000'];
        }
        $data = $request->validate($rules);
        $workflow->reference($data['typeId'] ?? null, 'zakat_types');
        foreach (['jobId' => 'jobs', 'institutionId' => 'institution_types', 'provinceId' => 'provinces', 'regencyId' => 'regencies', 'districtId' => 'districts'] as $field => $kind) {
            $workflow->reference($data[$field] ?? null, $kind);
        }
        $result = $workflow->run($request, 'muzakki.'.($id ?? 'create'), $data, function () use ($id, $data) {
            $m = $id ? Muzakki::lockForUpdate()->findOrFail($id) : new Muzakki(['id' => (string) Str::uuid(), 'version' => 0]);
            if ($id) {
                abort_unless($m->version === $data['version'], 409, 'Data muzakki telah berubah.');
            }
            $before = $id ? $m->getAttributes() : null;
            $payload = $m->payload ?? [];
            foreach (MuzakkiResource::FIELDS as $key) {
                if (array_key_exists($key, $data)) {
                    $payload[$key] = $data[$key];
                }
            }
            $m->fill(['name' => isset($data['name']) ? trim($data['name']) : $m->name, 'type_id' => array_key_exists('typeId', $data) ? $data['typeId'] : $m->type_id, 'payload' => $payload, 'version' => $m->version + 1])->save();

            return [$m->id, $before, $m->getAttributes()];
        });
        $resource = new MuzakkiResource(Muzakki::findOrFail($result));

        return $id ? $resource : $resource->response()->setStatusCode(201)->header('Location', url('/api/v1/sipzakat/muzakkis/'.$result));
    }

    private function incomeQuery(ListRequest $request)
    {
        $query = Income::query();
        $filter = $request->validated('filter', []);
        foreach (['status' => 'status', 'fundTypeId' => 'fund_type_id', 'muzakkiId' => 'muzakki_id'] as $key => $column) {
            if (isset($filter[$key])) {
                $query->where($column, $filter[$key]);
            }
        }
        if (isset($filter['from'])) {
            $query->whereDate('date', '>=', $filter['from']);
        }
        if (isset($filter['to'])) {
            $query->whereDate('date', '<=', $filter['to']);
        }
        if ($search = $request->validated('q')) {
            $query->where(fn ($q) => $q->where('code', 'like', '%'.$search.'%')->orWhereHas('muzakki', fn ($m) => $m->where('name', 'like', '%'.$search.'%')));
        }

        return $query;
    }

    public function incomeIndex(ListRequest $request)
    {
        return IncomeResource::collection($this->incomeQuery($request)->with('muzakki')->orderBy('date', $request->validated('sort') === 'date' ? 'asc' : 'desc')->orderBy('id')->paginate($request->perPage())->withQueryString());
    }

    public function incomeShow(string $id): IncomeResource
    {
        return new IncomeResource(Income::with('muzakki')->findOrFail($id));
    }

    public function incomeSignature(string $id, SignatureTemplate $template)
    {
        $bytes = $template->contentsFor(Income::findOrFail($id));

        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="irfandi-signature.png"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function saveIncome(Request $request, Workflow $workflow, ?string $id = null)
    {
        $workflow->writer($request);
        $required = $id ? 'sometimes' : 'required';
        $rules = ['requestId' => ['required', 'uuid'], 'muzakkiId' => [$required, 'required', 'string', 'max:100'], 'fundTypeId' => [$required, 'required', 'string', 'max:100'], 'programId' => ['nullable', 'string', 'max:100'],
            'amount' => [$required, 'required', 'string', 'regex:/^[1-9][0-9]{0,12}$/', function ($key, $value, $fail) {
                if ((int) $value > 9000000000000) {
                    $fail('Nominal melebihi batas.');
                }
            }],
            'date' => [$required, 'required', 'date_format:Y-m-d'], 'status' => [$required, 'required', Rule::in(['paid', 'waiting', 'cancelled', 'invalid'])], 'notes' => ['nullable', 'string', 'max:5000'],
            'baseAmount' => ['sometimes', 'nullable', 'string', 'regex:/^[1-9][0-9]{0,12}$/'], 'ratePercent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'receivingOfficerName' => ['sometimes', 'nullable', 'string', Rule::in(ReceivingOfficers::NAMES)]];
        if ($id) {
            $rules['version'] = ['required', 'integer', 'min:1'];
            $rules['reason'] = ['required', 'string', 'min:5', 'max:2000'];
        }
        $data = $request->validate($rules);
        $workflow->reference($data['fundTypeId'] ?? null, 'fund_types');
        $workflow->reference($data['programId'] ?? null, 'programs');
        $result = $workflow->run($request, 'income.'.($id ?? 'create'), $data, function () use ($id, $data) {
            $income = $id ? Income::lockForUpdate()->findOrFail($id) : new Income(['id' => (string) Str::uuid(), 'version' => 0]);
            if ($id) {
                abort_unless($income->version === $data['version'], 409, 'Penerimaan telah berubah.');
            }
            $muzakkiId = $data['muzakkiId'] ?? $income->muzakki_id;
            Muzakki::whereNull('archived_at')->findOrFail($muzakkiId);
            $before = $id ? $income->getAttributes() : null;
            $payload = $income->payload ?? [];
            if (array_key_exists('notes', $data)) {
                $payload['notes'] = $data['notes'];
            }
            if (array_key_exists('receivingOfficerName', $data)) {
                $payload['receivingOfficerName'] = $data['receivingOfficerName'];
            }
            foreach (['baseAmount', 'ratePercent'] as $key) {
                if (array_key_exists($key, $data)) $payload[$key] = $data[$key];
            }
            if (! $id) {
                $income->code = 'SZ-'.strtoupper(str_replace('-', '', $income->id));
            }
            $income->fill(['muzakki_id' => $muzakkiId, 'fund_type_id' => $data['fundTypeId'] ?? $income->fund_type_id,
                'program_id' => array_key_exists('programId', $data) ? $data['programId'] : $income->program_id,
                'amount' => $data['amount'] ?? $income->amount, 'date' => $data['date'] ?? $income->date, 'status' => $data['status'] ?? $income->status, 'payload' => $payload, 'version' => $income->version + 1])->save();

            return [$income->id, $before, $income->getAttributes()];
        });
        $resource = new IncomeResource(Income::with('muzakki')->findOrFail($result));

        return $id ? $resource : $resource->response()->setStatusCode(201)->header('Location', url('/api/v1/sipzakat/incomes/'.$result));
    }
}

