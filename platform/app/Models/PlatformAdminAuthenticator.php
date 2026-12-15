<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `platform_admin_authenticators` (D-120): an administrator's authenticator app. Written only by SecondFactor. */
class PlatformAdminAuthenticator extends BaseModel
{
    protected $table = 'platform_admin_authenticators';

    protected $primaryKey = 'platform_admin_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['secret', 'confirmed_at', 'last_used_step'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'confirmed_at' => 'datetime', 'last_used_step' => 'integer', 'created_at' => 'datetime'];
    }

    public function platformAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }
}
