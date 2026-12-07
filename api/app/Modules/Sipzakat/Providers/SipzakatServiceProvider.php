<?php

namespace App\Modules\Sipzakat\Providers;

use App\Modules\Sipzakat\Console\ImportLegacy;
use App\Modules\Sipzakat\Http\PrivateAccess;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class SipzakatServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ImportLegacy::class]);
        }
        config(['modules.account_management.sipzakat' => ['roles' => ['admin' => 'Admin SIP Zakat', 'operator' => 'Petugas penerimaan', 'viewer' => 'Pembaca laporan'], 'links' => [['label' => 'SIP Zakat', 'href' => '/admin/sipzakat']]]]);
        Route::prefix('api/v1/sipzakat')->middleware(['api', 'auth:sanctum', 'user.active', 'module.access:sipzakat', PrivateAccess::class])->group(__DIR__.'/../routes/api.php');
    }
}
