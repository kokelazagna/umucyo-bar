{{-- Light / Dark / System. theme.js stores the choice and updates aria-checked; the server copy is saved from F1 on. --}}
<x-ui.dropdown id="ub-theme" label="Theme" icon="sun" :icon-only="true" variant="tertiary" data-ub-theme-menu>
    <x-ui.dropdown-item icon="sun" :checked="false" data-ub-theme-set="light">Light</x-ui.dropdown-item>
    <x-ui.dropdown-item icon="moon" :checked="false" data-ub-theme-set="dark">Dark</x-ui.dropdown-item>
    <x-ui.dropdown-item icon="monitor" :checked="true" data-ub-theme-set="system">System</x-ui.dropdown-item>
</x-ui.dropdown>
