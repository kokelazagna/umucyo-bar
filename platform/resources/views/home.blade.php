{{--
    F1 home (until the dashboard arrives in F3): who is signed in, where, and which modules the role
    will get in which phase. No figures: real figures come with the dashboard from report services.
--}}
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $first = \Illuminate\Support\Str::before(trim((string) $shell['user']['full_name']), ' ') ?: $shell['user']['username'];
    $modules = collect($shell['nav'])->flatMap(fn ($g) => collect($g['items'])->map(fn ($i) => $i + ['group' => $g['label']]))->reject(fn ($i) => $i['label'] === 'Home');
@endphp
<x-layouts.app title="Home">
    <x-ui.page-header :title="$greeting.', '.$first" :description="'You are signed in to '.$shell['organization']['name'].' as '.str_replace('_', ' ', $shell['role']).'.'">
        <x-slot:actions><x-ui.button href="{{ route('profile') }}" icon="user">Profile and settings</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="ub-grid ub-grid--wide">
        <x-ui.card title="Your workspace" description="The new Umucyo Bar arrives module by module. Your role gives you these modules:" :flush="true">
            <x-ui.table caption="Modules for your role" :caption-hidden="true">
                <x-slot:head><x-ui.th>Module</x-ui.th><x-ui.th class="ub-hide-narrow">Area</x-ui.th><x-ui.th>Status</x-ui.th></x-slot:head>
                @foreach ($modules as $module)
                    <tr>
                        <td><span class="ub-row ub-row--tight"><x-ui.icon :name="$module['icon']" size="sm" />
                            @if ($module['href'])<a class="ub-link" href="{{ $module['href'] }}">{{ $module['label'] }}</a>@else{{ $module['label'] }}@endif</span></td>
                        <td class="ub-muted ub-hide-narrow">{{ $module['group'] }}</td>
                        <td>@if ($module['href'])<x-ui.badge variant="success">Ready</x-ui.badge>@else<x-ui.badge variant="info">Arrives in {{ $module['phase'] }}</x-ui.badge>@endif</td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
        <x-ui.card title="Your account">
            <x-ui.key-value :items="[
                'Name' => $shell['user']['full_name'],
                'Username' => $shell['user']['username'],
                'Organization' => $shell['organization']['name'],
                'Role' => ucfirst(str_replace('_', ' ', $shell['role'])),
            ]" />
            <x-slot:footer>
                <div class="ub-row">
                    <x-ui.button size="sm" href="{{ route('profile') }}#password" icon="key-round">Change password</x-ui.button>
                    <x-ui.button size="sm" href="{{ route('profile') }}#appearance" icon="palette">Appearance</x-ui.button>
                </div>
            </x-slot:footer>
        </x-ui.card>
    </div>
</x-layouts.app>
