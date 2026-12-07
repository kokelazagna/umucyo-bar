<?php

namespace App\Models;

use App\Enums\Theme;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `user_preferences` (B13 G8, D-056): one row per user, written by the
 * user only (auth/preferences). Not tenant-owned: a preference follows the
 * person across organizations. The table has `updated_at` only.
 */
class UserPreference extends BaseModel
{
    protected $table = 'user_preferences';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['theme'];

    protected function casts(): array
    {
        return ['theme' => Theme::class, 'updated_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
