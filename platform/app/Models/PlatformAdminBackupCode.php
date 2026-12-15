<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `platform_admin_backup_codes` (D-120): one-time codes, stored as keyed hashes. Written only by SecondFactor. */
class PlatformAdminBackupCode extends BaseModel
{
    protected $table = 'platform_admin_backup_codes';

    public $timestamps = false;

    protected $fillable = ['platform_admin_id', 'code_hash', 'used_at'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function platformAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }
}
