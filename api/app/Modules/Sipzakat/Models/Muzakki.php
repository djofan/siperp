<?php

namespace App\Modules\Sipzakat\Models;

use Illuminate\Database\Eloquent\Model;

class Muzakki extends Model
{
    protected $table = 'sipzakat_muzakkis';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['payload' => 'encrypted:array', 'archived_at' => 'datetime'];
}
