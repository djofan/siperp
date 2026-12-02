<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lazsip_contributors')) {
            Schema::create('lazsip_contributors', function (Blueprint $table): void {
                $table->string('id', 191)->primary();
                $table->string('referral_code', 40)->unique();
                $table->string('name', 191);
                $table->string('email', 191)->nullable();
                $table->string('phone', 30)->nullable();
                $table->text('profile')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('commission_rate')->default(0);
                $table->string('created_by', 191)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('lazsip_contributor_documents')) {
            Schema::create('lazsip_contributor_documents', function (Blueprint $table): void {
                $table->string('id', 191)->primary();
                $table->string('contributor_id', 191);
                $table->string('kind', 30);
                $table->string('name', 255);
                $table->string('path', 255);
                $table->unsignedInteger('size');
                $table->string('uploaded_by', 191);
                $table->timestamp('created_at');
                $table->timestamp('deleted_at')->nullable();
                $table->foreign('contributor_id')->references('id')->on('lazsip_contributors')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('lazsip_contributor_referrals')) {
            Schema::create('lazsip_contributor_referrals', function (Blueprint $table): void {
                $table->string('transaction_id', 191)->primary();
                $table->string('contributor_id', 191)->index();
                $table->string('referral_code', 40);
                $table->string('source', 10);
                $table->unsignedInteger('commission_rate');
                $table->unsignedBigInteger('commission_amount');
                $table->string('payout_id', 191)->nullable()->index();
                $table->timestamp('created_at');
                $table->foreign('contributor_id')->references('id')->on('lazsip_contributors')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('lazsip_contributor_payouts')) {
            Schema::create('lazsip_contributor_payouts', function (Blueprint $table): void {
                $table->string('id', 191)->primary();
                $table->string('contributor_id', 191)->index();
                $table->unsignedBigInteger('amount');
                $table->date('paid_at');
                $table->text('note')->nullable();
                $table->string('recorded_by', 191);
                $table->timestamp('created_at');
            });
        }
        // Preserve existing membership identities and referral links; no account or file is deleted.
        if (! Schema::hasTable('lazsip_affiliates') || ! Schema::hasColumn('lazsip_affiliates', 'referral_code')) {
            return;
        }
        DB::table('lazsip_affiliates')->join('users', 'users.id', '=', 'lazsip_affiliates.user_id')
            ->select('lazsip_affiliates.*', 'users.name', 'users.email', 'users.is_active as user_active')
            ->orderBy('lazsip_affiliates.id')->get()->each(function ($row): void {
                DB::table('lazsip_contributors')->insertOrIgnore([
                    'id' => $row->id, 'referral_code' => $row->referral_code, 'name' => $row->name,
                    'email' => $row->email, 'phone' => $row->phone, 'is_active' => $row->is_active && $row->user_active,
                    'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('lazsip_contributor_payouts');
        Schema::dropIfExists('lazsip_contributor_referrals');
        Schema::dropIfExists('lazsip_contributor_documents');
        Schema::dropIfExists('lazsip_contributors');
    }
};
