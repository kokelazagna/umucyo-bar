@props(['organization', 'memberships' => [], 'membershipId'])
{{-- Shown only with more than one usable membership. The API re-checks the switch; the page reloads. --}}
@if (count($memberships) > 1)
    <x-ui.dropdown id="ub-org" :label="$organization['name']" icon="building-2" variant="tertiary" align="start" class="ub-org-switcher">
        @foreach ($memberships as $m)
            <x-ui.dropdown-item :checked="$m['membership_id'] === $membershipId" data-ub-switch-org="{{ $m['membership_id'] }}">
                {{ $m['organization']['name'] }} <span class="ub-muted">· {{ ucfirst(str_replace('_', ' ', $m['role'])) }}</span>
            </x-ui.dropdown-item>
        @endforeach
    </x-ui.dropdown>
@else
    <span class="ub-org-name"><x-ui.icon name="building-2" size="sm" /> <span>{{ $organization['name'] }}</span></span>
@endif
