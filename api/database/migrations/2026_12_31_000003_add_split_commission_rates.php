<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { if (Schema::hasTable('lazsip_contributors')) { Schema::table('lazsip_contributors', fn(Blueprint $t) => [$t->unsignedInteger('zakat_commission_rate')->default(0), $t->unsignedInteger('campaign_commission_rate')->default(0)]); DB::table('lazsip_contributors')->update(['zakat_commission_rate'=>DB::raw('commission_rate'),'campaign_commission_rate'=>DB::raw('commission_rate')]); } }
 public function down(): void { if (Schema::hasTable('lazsip_contributors')) Schema::table('lazsip_contributors', fn(Blueprint $t) => $t->dropColumn(['zakat_commission_rate','campaign_commission_rate'])); }
};
