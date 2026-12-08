<?php

namespace App\Support\View;

use App\Http\Controllers\Auth\SessionPayload;
use App\Models\UserPreference;
use App\Support\Tenancy\CurrentMembership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * F1: what the application shell shows for the signed-in member: user, current
 * organization and role, the other usable memberships (switcher), the theme
 * preference and the navigation filtered by the role's abilities. Everything
 * comes from the server session and the current membership (CLAUDE.md §7).
 */
final class Shell
{
    /** @return array<string, mixed>|null null when nobody is signed in with a membership (galleries, guests) */
    public static function for(Request $request): ?array
    {
        if ($request->attributes->has('ub.shell')) {
            return $request->attributes->get('ub.shell'); // once per request (layout and page share it)
        }
        $user = $request->user();
        $membership = CurrentMembership::current()->get();
        if ($user === null || $membership === null) {
            return null;
        }

        $payload = SessionPayload::for($user, $membership);

        $shell = [
            'user' => $payload['user'],
            'organization' => $payload['organization'],
            'role' => $payload['role'],
            'membership_id' => $payload['membership_id'],
            'memberships' => $payload['memberships'],
            'theme' => (string) (UserPreference::query()->find($user->id)?->theme?->value ?? 'system'),
            'nav' => self::navigation($request),
        ];
        $request->attributes->set('ub.shell', $shell);

        return $shell;
    }

    /** @return list<array{label: string, items: list<array<string, mixed>>}> */
    public static function navigation(?Request $request = null): array
    {
        $current = $request?->route()?->getName();
        $groups = [];
        foreach ((array) config('navigation') as $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                if (! collect($item['abilities'])->contains(fn (string $ability) => Gate::allows($ability))) {
                    continue;
                }
                $route = $item['route'] ?? null;
                $ready = $route !== null && Route::has($route);
                $items[] = [
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'href' => $ready ? route($route) : null,
                    'current' => $ready && $current === $route,
                    'phase' => $ready ? null : ($item['phase'] ?? null),
                ];
            }
            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    /** A same-origin path to return to after sign-in, or null (no open redirects). */
    public static function safeReturn(?string $path): ?string
    {
        if (! is_string($path) || $path === '' || strlen($path) > 500) {
            return null;
        }
        if (! str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('/[\x00-\x1F]/', $path)) {
            return null;
        }
        if (str_starts_with($path, '/api/') || str_starts_with($path, '/login')) {
            return null;
        }

        return $path;
    }
}
