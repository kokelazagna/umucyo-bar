<?php

namespace App\Http\Controllers\Auth;

use App\Models\Membership;
use App\Models\User;

/** The JSON describing the signed-in user and the current organization. No secrets. */
final class SessionPayload
{
    public static function for(User $user, Membership $current): array
    {
        $memberships = Membership::forUser($user)->with(['organization', 'role'])->orderBy('id')->get()
            ->filter(fn (Membership $m) => $m->isUsable())
            ->map(fn (Membership $m) => [
                'membership_id' => $m->id,
                'organization' => ['id' => $m->organization->id, 'name' => $m->organization->name, 'slug' => $m->organization->slug],
                'role' => $m->role->name,
            ])->values()->all();

        return [
            'user' => ['id' => $user->id, 'full_name' => $user->full_name, 'username' => $user->username, 'email' => $user->email],
            'organization' => ['id' => $current->organization->id, 'name' => $current->organization->name, 'slug' => $current->organization->slug],
            'membership_id' => $current->id,
            'role' => $current->role->name,
            'memberships' => $memberships,
        ];
    }
}
