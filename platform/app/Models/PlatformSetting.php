<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `platform_settings` (D-120): saved values over config/billing.php. Written only by PlatformSettings. */
class PlatformSetting extends BaseModel
{
    protected $table = 'platform_settings';

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['name', 'value', 'updated_by'];

    protected function casts(): array
    {
        return ['updated_at' => 'datetime'];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'updated_by');
    }
}
