<?php

use App\Modules\Core\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function performanceUser(string $role): User
{
    $user = (new User)->forceFill(['name' => 'Petugas '.$role, 'email' => Str::uuid().'@example.test', 'password_hash' => Hash::make('test-password-long'), 'is_active' => true, 'is_superadmin' => false]);
    $user->save();
    DB::table('module_access')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'module_id' => DB::table('modules')->where('slug', 'bantuan')->value('id'), 'role' => $role]);

    return $user;
}
function performanceApplication(User $creator, User $verifier, string $status = 'survey_assigned'): string
{
    $id = (string) Str::uuid();
    DB::table('bantuan_applications')->insert(['id' => $id, 'number' => 'BNT-'.Str::random(8), 'name' => 'PRIVATE APPLICANT', 'nik_hash' => hash('sha256', $id), 'applicant' => Crypt::encryptString('{"phone":"PRIVATE PHONE"}'), 'program' => 'Kesehatan', 'region' => 'Bogor', 'source' => 'online', 'status' => $status, 'created_by' => $creator->id, 'verifier_id' => $verifier->id, 'created_at' => now()->subDays(45), 'updated_at' => now()]);

    return $id;
}
function performanceEvent(string $application, User $actor, string $action, string $at, array $details = []): void
{
    DB::table('bantuan_events')->insert(['id' => (string) Str::uuid(), 'application_id' => $application, 'actor_id' => $actor->id, 'actor_role' => 'verifier', 'action' => $action, 'from_status' => null, 'to_status' => 'survey_assigned', 'details' => Crypt::encryptString(json_encode($details)), 'created_at' => $at]);
}

it('restricts the performance dashboard to the requested monitoring roles', function (string $role, bool $allowed) {
    $this->actingAs(performanceUser($role), 'sanctum')->getJson('/api/v1/bantuan/performance')->assertStatus($allowed ? 200 : 403);
})->with([['admin', true], ['call_center', true], ['observer', true], ['verifier', false], ['requester', false], ['approver', false], ['survey_approver', false], ['treasurer', false], ['chair', false], ['volunteer', false], ['fund_requester', false]]);

it('allows superadmin and authorized secondary roles without leaking audit details', function () {
    $cc = performanceUser('call_center');
    $worker = performanceUser('verifier');
    $id = performanceApplication($cc, $worker);
    performanceEvent($id, $worker, 'comment', now()->toDateTimeString(), ['secret' => 'PRIVATE DETAILS']);
    $response = $this->actingAs($cc, 'sanctum')->getJson('/api/v1/bantuan/performance?account='.$worker->id)->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    foreach (['PRIVATE APPLICANT', 'PRIVATE PHONE', 'PRIVATE DETAILS', 'password', 'email', 'details'] as $secret) {
        expect($response->getContent())->not->toContain($secret);
    }
    DB::table('bantuan_staff')->insert(['user_id' => $worker->id, 'roles' => json_encode(['verifier', 'observer'])]);
    $this->actingAs($worker, 'sanctum')->getJson('/api/v1/bantuan/performance')->assertOk();
    $admin = performanceUser('requester');
    $admin->forceFill(['is_superadmin' => true])->save();
    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/bantuan/performance')->assertOk();
});

it('keeps old active tasks outside the selected activity period and attributes reassignment correctly', function () {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(12, 0));
    $cc = performanceUser('call_center');
    $first = performanceUser('verifier');
    $second = performanceUser('verifier');
    $old = performanceApplication($cc, $first);
    performanceEvent($old, $cc, 'assign_survey', now()->subDays(40)->toDateTimeString(), ['verifierId' => $first->id]);
    $done = performanceApplication($cc, $second, 'survey_cc_review');
    performanceEvent($done, $cc, 'assign_survey', '2026-12-02 01:00:00', ['verifierId' => $first->id]);
    performanceEvent($done, $cc, 'assign_survey', '2026-12-03 01:00:00', ['verifierId' => $second->id]);
    performanceEvent($done, $second, 'survey_submit', '2026-12-04 01:00:00');
    performanceEvent($done, $second, 'survey_submit', '2026-12-05 01:00:00');
    $result = $this->actingAs($cc, 'sanctum')->getJson('/api/v1/bantuan/performance?from=2026-12-01&to=2026-12-08&account='.$second->id)->assertOk()->json('data');
    $rows = collect($result['accounts'])->keyBy('id');
    expect($rows[$first->id]['activeSurveys'])->toBe(1)->and($rows[$first->id]['overdueSurveys'])->toBe(1)
        ->and($rows[$first->id]['assignedSurveys'])->toBe(1)->and($rows[$first->id]['submittedSurveys'])->toBe(0)
        ->and($rows[$second->id]['submittedSurveys'])->toBe(1)->and($rows[$second->id]['averageSurveyHours'])->toEqual(24)
        ->and($rows[$second->id]['timedSubmissions'])->toBe(1)->and($rows[$second->id]['handledApplications'])->toBe(1);
    $this->travelBack();
});

it('counts created and submitted applications separately and paginates account audit', function () {
    $cc = performanceUser('call_center');
    $worker = performanceUser('verifier');
    $id = performanceApplication($cc, $worker, 'disbursed');
    DB::table('bantuan_applications')->where('id', $id)->update(['created_at' => now(), 'distributor_id' => $worker->id, 'distribution_type' => 'verifier']);
    performanceEvent($id, $worker, 'submit', now()->toDateTimeString());
    for ($i = 0; $i < 27; $i++) {
        performanceEvent($id, $worker, 'comment', now()->toDateTimeString());
    }
    $result = $this->actingAs($cc, 'sanctum')->getJson('/api/v1/bantuan/performance?account='.$worker->id.'&page=2')->assertOk()->json('data');
    $rows = collect($result['accounts'])->keyBy('id');
    expect($rows[$cc->id]['createdApplications'])->toBe(1)->and($rows[$cc->id]['submittedApplications'])->toBe(0)
        ->and($rows[$worker->id]['createdApplications'])->toBe(0)->and($rows[$worker->id]['submittedApplications'])->toBe(1)
        ->and($rows[$worker->id]['activeHandovers'])->toBe(1)->and($result['detail']['total'])->toBe(28)
        ->and($result['detail']['history'])->toHaveCount(3);
    DB::table('module_access')->where('user_id', $worker->id)->delete();
    $worker->forceFill(['is_active' => false])->save();
    $this->getJson('/api/v1/bantuan/performance?account='.$worker->id)->assertOk()->assertJsonPath('data.detail.account.active', false)->assertJsonPath('data.detail.account.roles', []);
});

it('validates performance filters and refuses unrelated account inspection', function () {
    $this->actingAs(performanceUser('observer'), 'sanctum');
    $this->getJson('/api/v1/bantuan/performance?from=2026-12-08&to=2026-11-01')->assertUnprocessable();
    $this->getJson('/api/v1/bantuan/performance?account=invalid')->assertNotFound();
    $this->getJson('/api/v1/bantuan/performance?page=0')->assertUnprocessable();
    $this->getJson('/api/v1/bantuan/performance?account='.Str::uuid())->assertNotFound();
});

it('lists created cases independently from audit and retains all old tasks through pagination', function () {
    $cc = performanceUser('call_center');
    $worker = performanceUser('verifier');
    for ($i = 0; $i < 27; $i++) {
        performanceApplication($cc, $worker);
    }
    $draft = performanceApplication($cc, $worker, 'draft');
    $result = $this->actingAs($cc, 'sanctum')->getJson('/api/v1/bantuan/performance?account='.$worker->id.'&taskPage=2')->assertOk()->json('data.detail');
    expect($result['taskTotal'])->toBe(27)->and($result['tasks'])->toHaveCount(2)->and($result['taskLastPage'])->toBe(2);
    $result = $this->getJson('/api/v1/bantuan/performance?from='.now()->subDays(60)->toDateString().'&account='.$cc->id.'&kind=created&casesPage=2')->assertOk()->json('data.detail');
    expect($result['account']['createdApplications'])->toBe(28)->and($result['caseTotal'])->toBe(28)->and($result['cases'])->toHaveCount(3)
        ->and($result['account']['activeIntakes'])->toBe(1)->and($result['taskTotal'])->toBe(1);
    $this->getJson('/api/v1/bantuan/performance?kind=invalid')->assertUnprocessable();
});

it('uses Jakarta calendar boundaries and preserves the same configured reminder deadline', function () {
    $this->travelTo(Carbon::parse('2026-12-08 12:00:00', 'UTC'));
    $cc = performanceUser('call_center');
    $worker = performanceUser('verifier');
    $id = performanceApplication($cc, $worker);
    performanceEvent($id, $worker, 'submit', '2026-12-01 16:59:59');
    performanceEvent($id, $worker, 'submit', '2026-12-01 17:00:00');
    performanceEvent($id, $cc, 'assign_survey', '2026-12-01 01:00:00', ['verifierId' => $worker->id]);
    performanceEvent($id, $cc, 'survey_return', '2026-12-07 01:00:00', ['verifierId' => $worker->id]);
    DB::table('bantuan_settings')->updateOrInsert(['key' => 'general'], ['value' => json_encode(['surveyReminderDays' => 3])]);
    $result = $this->actingAs($cc, 'sanctum')->getJson('/api/v1/bantuan/performance?from=2026-12-02&to=2026-12-02&account='.$worker->id)->assertOk()->json('data.detail');
    expect($result['account']['actions']['submit'])->toBe(1)->and($result['account']['overdueSurveys'])->toBe(0)
        ->and($result['tasks'][0]['dueAt'])->toBe('2026-12-10T01:00:00+00:00');
    $this->travelBack();
});
