<?php

use App\Modules\Academy\Providers\AcademyServiceProvider;
use App\Modules\Bantuan\Providers\BantuanServiceProvider;
use App\Modules\Core\Providers\CoreServiceProvider;
use App\Modules\Keuangan\Providers\KeuanganServiceProvider;
use App\Modules\Lazsip\Providers\LazsipServiceProvider;
use App\Modules\Ojol\Providers\OjolServiceProvider;
use App\Modules\Payment\Providers\PaymentServiceProvider;
use App\Modules\Rapat\Providers\RapatServiceProvider;
use App\Modules\Sarsip\Providers\SarsipServiceProvider;
use App\Modules\Sip\Providers\SipServiceProvider;
use App\Modules\Sipzakat\Providers\SipzakatServiceProvider;
use App\Modules\Tanwir\Providers\TanwirServiceProvider;
use App\Modules\Teknisi\Providers\TeknisiServiceProvider;

return ['providers' => [
    CoreServiceProvider::class,
    KeuanganServiceProvider::class,
    PaymentServiceProvider::class,
    LazsipServiceProvider::class,
    SipServiceProvider::class,
    AcademyServiceProvider::class,
    SarsipServiceProvider::class,
    TanwirServiceProvider::class,
    OjolServiceProvider::class,
    TeknisiServiceProvider::class,
    BantuanServiceProvider::class,
    RapatServiceProvider::class,
    SipzakatServiceProvider::class,
]];
