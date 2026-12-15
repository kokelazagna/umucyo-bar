@props(['user', 'role', 'profile' => null, 'settings' => null, 'logout' => null, 'logoutTo' => null])
{{-- Top-bar account menu: who is signed in, profile, sign out. The platform console passes its own links and sign-out. --}}
@php($initials = collect(preg_split('/\s+/', trim((string) $user['full_name'])))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode(''))
<div class="ub-dropdown" data-ub-dropdown>
    <button type="button" class="ub-user-btn" id="ub-user-btn" aria-haspopup="menu" aria-expanded="false" aria-controls="ub-user-menu">
        <span class="ub-avatar" aria-hidden="true">{{ $initials ?: '?' }}</span>
        <span class="ub-user-btn__text"><span class="ub-user-btn__name">{{ $user['full_name'] }}</span><span class="ub-user-btn__role">{{ ucfirst(str_replace('_', ' ', $role)) }}</span></span>
        <x-ui.icon name="chevron-down" size="sm" />
        <span class="ub-visually-hidden">Account menu</span>
    </button>
    <ul class="ub-dropdown__menu" id="ub-user-menu" role="menu" aria-labelledby="ub-user-btn" hidden>
        <li role="none" class="ub-dropdown__header"><span class="ub-user-btn__name">{{ $user['full_name'] }}</span><span class="ub-muted">{{ $user['email'] ?: $user['username'] }}</span></li>
        <x-ui.dropdown-item :separator="true" />
        <x-ui.dropdown-item href="{{ $profile ?? route('profile') }}" icon="user">{{ $settings ? 'Profile' : 'Profile and settings' }}</x-ui.dropdown-item>
        @if ($settings)<x-ui.dropdown-item href="{{ $settings }}" icon="settings">Settings</x-ui.dropdown-item>@endif
        <x-ui.dropdown-item :separator="true" />
        <x-ui.dropdown-item icon="log-out" data-ub-logout="{{ $logout }}" data-ub-logout-to="{{ $logoutTo }}">Sign out</x-ui.dropdown-item>
    </ul>
</div>
