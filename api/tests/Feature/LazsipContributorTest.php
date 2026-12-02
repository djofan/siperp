<?php

use App\Modules\Core\Models\User;
use App\Modules\Lazsip\Models\Contributor;
use App\Modules\Payment\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('modules')->insert(['id' => 'contributors-lazsip', 'slug' => 'lazsip', 'name' => 'LAZSIP', 'is_active' => true]);
    $this->admin = new User;
    $this->admin->forceFill(['name' => 'Contributor Admin', 'password_hash' => bcrypt('test-password-long'), 'is_active' => true, 'is_superadmin' => false])->save();
    DB::table('module_access')->insert(['id' => Str::uuid(), 'user_id' => $this->admin->id, 'module_id' => 'contributors-lazsip', 'role' => 'admin']);
    $this->input = ['name' => 'Kontributor Uji', 'phone' => '081234567890', 'email' => 'kontributor@example.test', 'isActive' => true, 'commissionPercent' => 2,
        'loginPassword' => 'test-contributor-pass', 'loginPassword_confirmation' => 'test-contributor-pass',
        'profile' => ['nik' => '3271000000000001', 'address' => 'Alamat uji', 'bankName' => 'BSI', 'accountNumber' => '123456789', 'accountName' => 'Kontributor Uji']];
});

it('allows only LAZSIP administrators to manage encrypted contributor profiles', function () {
    $this->postJson('/api/v1/lazsip/contributors', $this->input)->assertUnauthorized();
    $this->actingAs($this->admin, 'sanctum');
    $id = $this->postJson('/api/v1/lazsip/contributors', $this->input)->assertCreated()->assertJsonPath('data.commissionPercent', 2)->json('data.id');
    $row = Contributor::findOrFail($id);
    expect($row->referral_code)->toStartWith('LZS-')->and($row->profile['nik'])->toBe('3271000000000001');
    expect(DB::table('lazsip_contributors')->where('id', $id)->value('profile'))->not->toContain('3271000000000001');
    $this->getJson('/api/v1/lazsip/contributors/'.$id)->assertOk()->assertJsonPath('data.profile.bankName', 'BSI');
    $this->putJson('/api/v1/lazsip/contributors/'.$id, [...$this->input, 'referralCode' => 'CHANGE', 'commissionPercent' => 3])->assertOk();
    expect($row->refresh()->referral_code)->not->toBe('CHANGE')->and($row->commission_rate)->toBe(300);
    $this->postJson('/api/v1/lazsip/contributors', [...$this->input, 'commissionPercent' => 100.01])->assertUnprocessable();
    DB::table('module_access')->where('user_id', $this->admin->id)->update(['role' => 'viewer']);
    $this->getJson('/api/v1/lazsip/contributors')->assertForbidden();
    $this->postJson('/api/v1/lazsip/contributors', $this->input)->assertForbidden();
    DB::table('users')->where('id', $this->admin->id)->update(['is_superadmin' => true]);
    $this->admin->refresh();
    $this->getJson('/api/v1/lazsip/contributors')->assertOk();
});

it('keeps contributor documents private with authenticated removal and replacement', function () {
    Storage::fake('local');
    $id = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/lazsip/contributors', $this->input)->json('data.id');
    $url = '/api/v1/lazsip/contributors/'.$id.'/documents';
    $doc = $this->post($url, ['kind' => 'ktp', 'file' => UploadedFile::fake()->create('ktp.pdf', 150, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated()->json('id');
    $path = DB::table('lazsip_contributor_documents')->where('id', $doc)->value('path');
    expect($path)->toEndWith('.enc');
    Storage::disk('local')->assertExists($path);
    $this->get($url.'/'.$doc)->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
    DB::table('module_access')->where('user_id', $this->admin->id)->update(['role' => 'viewer']);
    $this->get($url.'/'.$doc)->assertForbidden();
    $this->deleteJson($url.'/'.$doc)->assertForbidden();
    DB::table('module_access')->where('user_id', $this->admin->id)->update(['role' => 'admin']);
    $this->deleteJson($url.'/'.$doc)->assertOk();
    $this->get($url.'/'.$doc)->assertNotFound();
    Storage::disk('local')->assertExists($path);
    $this->post($url, ['kind' => 'ktp', 'file' => UploadedFile::fake()->create('replacement.pdf', 500)], ['Accept' => 'application/json'])->assertCreated();
    $this->post($url, ['kind' => 'supporting', 'file' => UploadedFile::fake()->create('large.pdf', 10241)], ['Accept' => 'application/json'])->assertUnprocessable();
});

function contributorCheckoutSetup(): array
{
    Queue::fake();
    config(['payment.gateway' => 'simulation']);
    DB::table('payment_destination_accounts')->insert(['id' => 'contributor-account', 'module_source' => 'lazsip', 'fund_type' => 'zakat', 'bank_name' => 'Test', 'account_number' => '123', 'account_name' => 'Test']);
    DB::table('lazsip_payment_fee_refs')->insert(['id' => 'contributor-method', 'method' => 'Test', 'fee_amount' => 0, 'fee_percentage' => 0]);

    return ['moduleSource' => 'lazsip', 'sourceType' => 'zakat', 'fundType' => 'zakat', 'zakatType' => 'maal', 'amount' => 100000000, 'donorName' => 'Donatur Test', 'donorPhone' => '081234567891', 'paymentMethod' => 'Test'];
}

it('attributes manual codes and signed links with immutable commission snapshots and idempotency', function () {
    $id = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/lazsip/contributors', $this->input)->json('data.id');
    $contributor = Contributor::findOrFail($id);
    $input = contributorCheckoutSetup();
    $url = '/api/v1/lazsip/contributors/referrals/'.$contributor->referral_code;
    $referral = $this->getJson($url)->assertOk()->assertJsonMissingPath('data.name')->assertJsonMissingPath('data.profile')->json('data');
    $checkout = app(CheckoutService::class);
    $one = $checkout->create([...$input, 'referralCode' => strtolower($referral['referralCode']), 'referralToken' => $referral['referralToken']], 'one');
    expect(DB::table('lazsip_contributor_referrals')->where('transaction_id', $one->id)->value('commission_amount'))->toBe(2000000);
    expect($checkout->create([...$input, 'referralCode' => strtolower($referral['referralCode']), 'referralToken' => $referral['referralToken']], 'one')->id)->toBe($one->id);
    $contributor->forceFill(['commission_rate' => 300])->save();
    expect(DB::table('lazsip_contributor_referrals')->where('transaction_id', $one->id)->value('commission_rate'))->toBe(200);
    $plain = $checkout->create($input, 'direct');
    expect($plain->id)->not->toBe($one->id);
    expect(DB::table('lazsip_contributor_referrals')->where('transaction_id', $plain->id)->exists())->toBeFalse();
    $different = clone $contributor;
    $different->user_id = null;
    $different->login_code = null;
    $different->id = null;
    $different->exists = false;
    $different->save();
    $other = $checkout->create([...$input, 'referralCode' => $different->referral_code], 'other');
    expect($other->id)->not->toBe($one->id);
    $response = $this->postJson('/api/v1/payment/checkout', [...$input, 'referralCode' => 'INVALID'], ['Idempotency-Key' => 'bad-code']);
    $response->assertUnprocessable();
    $this->postJson('/api/v1/payment/checkout', [...$input, 'referralCode' => $different->referral_code, 'referralToken' => $referral['referralToken']], ['Idempotency-Key' => 'tampered'])->assertUnprocessable();
    $this->postJson('/api/v1/payment/checkout', [...$input, 'referralCode' => $contributor->referral_code, 'referralToken' => 'bad-token'], ['Idempotency-Key' => 'bad-token'])->assertUnprocessable();
    $contributor->forceFill(['is_active' => false])->save();
    $this->postJson('/api/v1/payment/checkout', [...$input, 'referralCode' => $contributor->referral_code], ['Idempotency-Key' => 'disabled'])->assertUnprocessable();
});

it('records only eligible paid production commissions once without touching gateway funds', function () {
    $id = $this->actingAs($this->admin, 'sanctum')->postJson('/api/v1/lazsip/contributors', $this->input)->json('data.id');
    $contributor = Contributor::findOrFail($id);
    $input = contributorCheckoutSetup();
    $checkout = app(CheckoutService::class);
    $paid = $checkout->create([...$input, 'referralCode' => $contributor->referral_code], 'payout');
    $url = '/api/v1/lazsip/contributors/'.$id;
    $data = ['transactionIds' => [$paid->id], 'paidAt' => now()->toDateString(), 'confirmed' => true, 'note' => 'Transfer manual BSI'];
    $this->postJson($url.'/payouts', $data)->assertConflict();
    $paid->forceFill(['status' => 'paid', 'gateway' => 'simulation'])->save();
    $this->postJson($url.'/payouts', $data)->assertConflict();
    $paid->forceFill(['gateway' => 'ipaymu', 'paidAt' => now()])->save();
    $this->getJson($url)->assertOk()->assertJsonPath('data.commissionDue', 2000000)->assertJsonPath('data.paidZakatAmount', 100000000);
    $this->postJson($url.'/payouts', $data)->assertCreated();
    $this->getJson($url)->assertOk()->assertJsonPath('data.commissionDue', 0)->assertJsonPath('data.commissionPaid', 2000000);
    $this->postJson($url.'/payouts', $data)->assertConflict();
    expect(DB::table('lazsip_contributor_payouts')->count())->toBe(1);
});
