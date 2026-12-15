<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table `platform_password_resets` (D-120): one live reset per administrator; only the token's SHA-256 is stored. */
class PlatformPasswordReset extends BaseModel
{
    protected $table = 'platform_password_resets';

    protected $primaryKey = 'platform_admin_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['token_hash'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function platformAdmin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }
}
