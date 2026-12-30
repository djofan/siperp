<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('sip_news', 'division')) {
            Schema::table('sip_news', function (Blueprint $table): void {
                $table->string('division', 32)->nullable()->after('status')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sip_news', 'division')) {
            Schema::table('sip_news', fn (Blueprint $table) => $table->dropColumn('division'));
        }
    }
};
