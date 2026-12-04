<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets TenantContext from the membership EnsureActiveMembership resolved.
 * Every tenant model query after this point is scoped (B2 OrganizationScope).
 */
class SetTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $membership = CurrentMembership::current()->get();
        if ($membership === null) {
            abort(403);
        }

        TenantContext::current()->set((int) $membership->organization_id);

        return $next($request);
    }
}
