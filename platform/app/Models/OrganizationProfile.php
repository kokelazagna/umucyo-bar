<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToOrganization;

/**
 * Table `organization_profiles` (D-143): the business details a bar prints on its documents, one row per
 * organization. Tenant-owned: scoped to the current organization. Written only by OrganizationController.
 */
class OrganizationProfile extends BaseModel
{
    use BelongsToOrganization;

    /** Text fields, in the order they are printed and exported. */
    public const FIELDS = ['legal_name', 'tin', 'phone', 'email', 'website', 'address', 'receipt_note'];

    protected $table = 'organization_profiles';

    protected $fillable = [...self::FIELDS, 'logo'];

    protected $hidden = ['logo'];

    /** For <img src>: the policy of the pages allows data: images, so no other address has to guard it. */
    public function logoUri(): ?string
    {
        return $this->logo === null ? null : 'data:image/png;base64,'.$this->logo;
    }
}
