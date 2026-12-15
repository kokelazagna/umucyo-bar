<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `terms_acceptances` (D-129): a person accepted the terms of service for their bar. Written once, never changed.
 * Versions come from LegalText::version(), the person and the address from the server; nothing from the request.
 */
class TermsAcceptance extends BaseModel
{
    use AppendOnly, BelongsToOrganization;

    protected $table = 'terms_acceptances';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'terms_version', 'privacy_version', 'ip_address'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
