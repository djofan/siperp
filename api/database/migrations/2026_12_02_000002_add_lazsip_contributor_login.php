<?php

use App\Modules\Core\Auth\AccountCodes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lazsip_contributors', 'user_id')) {
            Schema::table('lazsip_contributors', function (Blueprint $table): void {
                $table->string('user_id', 191)->nullable()->unique();
                $table->boolean('login_managed')->default(false);
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
        if (! Schema::hasColumn('lazsip_contributors', 'login_code')) {
            Schema::table('lazsip_contributors', function (Blueprint $table): void {
                $table->string('login_code', 32)->nullable()->unique();
            });
        }
        if (Schema::hasTable('lazsip_affiliates')) {
            DB::table('lazsip_affiliates')->orderBy('id')->get(['id', 'user_id'])->each(function ($row): void {
                if (DB::table('users')->where('id', $row->user_id)->exists()
                    && ! DB::table('lazsip_contributors')->where('user_id', $row->user_id)->exists()) {
                    DB::table('lazsip_contributors')->where('id', $row->id)->whereNull('user_id')->update(['user_id' => $row->user_id, 'login_managed' => false]);
                }
            });
        }
        DB::transaction(function (): void {
            DB::table('lazsip_contributors')->whereNotNull('user_id')->whereNull('login_code')->orderBy('id')->get(['id', 'user_id'])->each(function ($row): void {
                $code = AccountCodes::next('lazsip-contributor');
                AccountCodes::register($row->user_id, $code);
                DB::table('lazsip_contributors')->where('id', $row->id)->update(['login_code' => $code]);
            });
        });
    }

    public function down(): void
    {
        Schema::table('lazsip_contributors', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropUnique(['login_code']);
            $table->dropColumn(['user_id', 'login_managed', 'login_code']);
        });
    }
};
