@props(['user', 'role'])
{{-- Top-bar account menu: who is signed in, profile, sign out. --}}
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
        <x-ui.dropdown-item href="{{ route('profile') }}" icon="user">Profile and settings</x-ui.dropdown-item>
        <x-ui.dropdown-item :separator="true" />
        <x-ui.dropdown-item icon="log-out" data-ub-logout>Sign out</x-ui.dropdown-item>
    </ul>
</div>
