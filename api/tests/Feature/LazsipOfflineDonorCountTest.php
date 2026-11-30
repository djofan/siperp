<?php

use App\Modules\Core\Models\User;
use App\Modules\Lazsip\Models\LazsipCampaign;
use App\Modules\Lazsip\Services\CampaignService;
use App\Modules\Payment\Models\PaymentTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('modules')->insert(['id'=>'offline-lazsip','slug'=>'lazsip','name'=>'LAZSIP','is_active'=>true]);
    $this->admin = new User;
    $this->admin->forceFill(['name'=>'Admin','password_hash'=>bcrypt('test-password-long'),'is_active'=>true,'is_superadmin'=>false])->save();
    DB::table('module_access')->insert(['id'=>Str::uuid(),'user_id'=>$this->admin->id,'module_id'=>'offline-lazsip','role'=>'admin']);
    $this->input = ['title'=>'Campaign uji','description'=>'Keterangan campaign','isPinned'=>false,'status'=>'active'];
});

it('saves historical donor counts and preserves omitted updates while supporting zero', function () {
    $id = $this->actingAs($this->admin,'sanctum')->postJson('/api/v1/lazsip/campaigns',[...$this->input,'offlineDonorCount'=>40])->assertCreated()->json('id');
    $this->getJson('/api/v1/lazsip/campaigns/'.$id)->assertOk()->assertJsonPath('data.offlineDonorCount',40)->assertJsonPath('data.recordedDonorCount',0)->assertJsonPath('data.donorCount',40);
    $this->putJson('/api/v1/lazsip/campaigns/'.$id,$this->input)->assertOk();
    expect(LazsipCampaign::findOrFail($id)->offlineDonorCount)->toBe(40);
    $this->putJson('/api/v1/lazsip/campaigns/'.$id,[...$this->input,'offlineDonorCount'=>0])->assertOk();
    $this->getJson('/api/v1/lazsip/campaigns/'.$id)->assertOk()->assertJsonPath('data.donorCount',0);
});

it('rejects invalid counts and unauthorized writes', function () {
    $this->postJson('/api/v1/lazsip/campaigns',[...$this->input,'offlineDonorCount'=>10])->assertUnauthorized();
    $this->actingAs($this->admin,'sanctum');
    foreach ([-1,1.5,'abc',2147483648] as $count) {
        $this->postJson('/api/v1/lazsip/campaigns',[...$this->input,'offlineDonorCount'=>$count])->assertUnprocessable();
    }
    DB::table('module_access')->where('user_id',$this->admin->id)->delete();
    $this->postJson('/api/v1/lazsip/campaigns',[...$this->input,'offlineDonorCount'=>10])->assertForbidden();
});

it('adds unique paid donors automatically without duplicating repeat or legacy donors', function () {
    $campaign = new LazsipCampaign;
    $campaign->forceFill([...$this->input,'targetAmount'=>0,'currentAmount'=>0,'offlineDonorCount'=>40])->save();
    foreach (['a','b','c'] as $id) DB::table('payment_donors')->insert(['id'=>$id,'name'=>'Test '.$id]);
    DB::table('payment_destination_accounts')->insert(['id'=>'offline-account','module_source'=>'lazsip','fund_type'=>'infak','bank_name'=>'Test','account_number'=>'123','account_name'=>'Test']);
    DB::table('lazsip_donations')->insert(['id'=>'legacy','campaign_id'=>$campaign->id,'donor_id'=>'a','amount'=>100,'payment_method'=>'manual','status'=>'paid']);
    $payment = function ($id,$donor,$status) use ($campaign) {
        $row = new PaymentTransaction;
        $row->forceFill(['id'=>$id,'trackingCode'=>'LZS-'.$id,'moduleSource'=>'lazsip','sourceType'=>'campaign','sourceId'=>$campaign->id,'fundType'=>'infak','donorId'=>$donor,'destinationAccountId'=>'offline-account','amount'=>50,'paymentMethod'=>'iPaymu','gateway'=>'ipaymu','gatewayState'=>'settled','status'=>$status])->save();
        return $row;
    };
    $payment('one','a','paid'); $payment('two','a','paid'); $payment('three','b','paid');
    $pending = $payment('four','c','pending');
    $view = app(CampaignService::class)->representation($campaign);
    expect($view['recordedDonorCount'])->toBe(2)->and($view['donorCount'])->toBe(42)->and($view['currentAmount'])->toBe(250);
    $pending->forceFill(['status'=>'paid'])->save();
    expect(app(CampaignService::class)->representation($campaign)['donorCount'])->toBe(43);
});
