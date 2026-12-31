<?php

namespace App\Modules\Lazsip\Models;

use App\Modules\Core\Models\User;
use App\Support\HasPrismaCuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contributor extends Model
{
    use HasPrismaCuid, SoftDeletes;

    protected $table = 'lazsip_contributors';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected $casts = ['is_active' => 'boolean', 'login_managed' => 'boolean', 'commission_rate' => 'integer', 'zakat_commission_rate' => 'integer', 'campaign_commission_rate' => 'integer', 'profile' => 'encrypted:array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::creating(function (Contributor $row): void {
            $row->referral_code = 'LZS-'.strtoupper(bin2hex(random_bytes(5)));
        });
    }
}
