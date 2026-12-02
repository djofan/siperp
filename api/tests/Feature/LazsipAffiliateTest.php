<?php

use App\Modules\Core\Models\User;
use App\Modules\Lazsip\Models\Affiliate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('modules')->insert(['id' => 'affiliate-retired', 'slug' => 'lazsip', 'name' => 'LAZSIP', 'is_active' => true]);
});

it('retires self service affiliate registration login and profile APIs without creating accounts', function () {
    foreach ([['post', 'affiliate/registrations'], ['post', 'affiliate/sessions'], ['get', 'affiliate/me'], ['put', 'affiliate/me']] as [$method,$path]) {
        $this->{$method.'Json'}('/api/v1/lazsip/'.$path, [])->assertGone();
    }
    expect(User::count())->toBe(0)->and(Affiliate::count())->toBe(0);
});

it('preserves legacy accounts and referral identities when migrating to admin managed contributors', function () {
    $migration = require database_path('migrations/2026_12_02_000001_create_lazsip_contributors.php');
    $migration->down();
    $user = new User;
    $user->forceFill(['name' => 'Legacy affiliate', 'email' => 'legacy@example.test', 'password_hash' => bcrypt('legacy-password-test'), 'is_active' => true, 'is_superadmin' => false])->save();
    $affiliate = new Affiliate;
    $affiliate->forceFill(['user_id' => $user->id, 'phone' => '081234567890', 'is_active' => true])->save();
    $migration->up();
    DB::table('lazsip_contributors')->where('id', $affiliate->id)->update(['commission_rate' => 250]);
    $migration->up();
    expect(DB::table('lazsip_contributors')->where('id', $affiliate->id)->value('commission_rate'))->toBe(250);
    $this->assertDatabaseHas('lazsip_contributors', ['id' => $affiliate->id, 'name' => 'Legacy affiliate', 'referral_code' => $affiliate->referral_code]);
    $this->assertDatabaseHas('users', ['id' => $user->id]);
    $this->assertDatabaseHas('lazsip_affiliates', ['id' => $affiliate->id]);
    $this->getJson('/api/v1/lazsip/affiliate/referrals/'.$affiliate->referral_code)->assertOk()->assertJsonPath('data.referralCode', $affiliate->referral_code)->assertJsonMissingPath('data.email');
    DB::table('lazsip_contributors')->where('id', $affiliate->id)->update(['is_active' => false]);
    $this->getJson('/api/v1/lazsip/affiliate/referrals/'.$affiliate->referral_code)->assertUnprocessable();
});
