<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sipzakat_references', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 40);
            $t->string('reference_id', 100);
            $t->string('name');
            $t->string('parent_id', 100)->nullable();
            $t->longText('payload');
            $t->unique(['kind', 'reference_id']);
        });
        Schema::create('sipzakat_muzakkis', function (Blueprint $t) {
            $t->string('id', 100)->primary();
            $t->string('legacy_id', 100)->nullable()->unique();
            $t->string('name')->index();
            $t->string('type_id', 100)->nullable();
            $t->longText('payload');
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
        });
        Schema::create('sipzakat_incomes', function (Blueprint $t) {
            $t->string('id', 100)->primary();
            $t->string('legacy_id', 100)->nullable()->unique();
            // Legacy receipt codes were not unique. Preserve them without rewriting history.
            $t->string('code', 100)->index();
            $t->string('muzakki_id', 100);
            $t->foreign('muzakki_id')->references('id')->on('sipzakat_muzakkis')->restrictOnDelete();
            $t->string('fund_type_id', 100);
            $t->string('program_id', 100)->nullable();
            $t->unsignedBigInteger('amount');
            $t->date('date')->index();
            $t->string('status', 20)->index();
            $t->longText('payload');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });
        Schema::create('sipzakat_events', function (Blueprint $t) {
            $t->id();
            $t->string('actor_id', 191);
            $t->uuid('request_id');
            $t->string('operation', 100);
            $t->string('resource_id', 100);
            $t->string('fingerprint', 64);
            $t->longText('payload');
            $t->timestamp('created_at');
            $t->unique(['actor_id', 'request_id']);
        });
        Schema::create('sipzakat_legacy_rows', function (Blueprint $t) {
            $t->id();
            $t->string('source_table', 40);
            $t->string('source_id', 100);
            $t->string('source_hash', 64);
            $t->longText('payload');
            $t->unique(['source_table', 'source_id']);
        });
        DB::table('modules')->insertOrIgnore(['id' => 'module-sipzakat', 'slug' => 'sipzakat', 'name' => 'SIP Zakat', 'description' => 'Muzakki, penerimaan zakat dan laporan', 'is_active' => false]);
    }

    public function down(): void
    {
        // Financial records survive a code rollback. Deliberate removal is a separate operation.
        DB::table('modules')->where('slug', 'sipzakat')->update(['is_active' => false]);
    }
};
