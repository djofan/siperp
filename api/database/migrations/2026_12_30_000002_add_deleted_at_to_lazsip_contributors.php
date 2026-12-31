<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lazsip_contributors') && ! Schema::hasColumn('lazsip_contributors', 'deleted_at')) {
            Schema::table('lazsip_contributors', function (Blueprint $table): void {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lazsip_contributors') && Schema::hasColumn('lazsip_contributors', 'deleted_at')) {
            Schema::table('lazsip_contributors', function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
