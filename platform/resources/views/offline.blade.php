{{-- F7: shown by the service worker when there is no connection and the page has no saved copy.
     Kept on the device, so it holds nothing about the person or the bar. --}}
<x-layouts.error title="No connection">
    <div data-ub-offline-page>
        <x-ui.empty-state title="No connection" text="This page needs the connection. What you saved on this device is safe and is sent when the connection is back.">
            <x-slot:actions>
                <x-ui.button variant="primary" icon="shopping-cart" href="/pos" data-ub-offline-pos hidden>Point of sale</x-ui.button>
                <x-ui.button icon="refresh-cw" data-ub-offline-retry>Try again</x-ui.button>
            </x-slot:actions>
        </x-ui.empty-state>
    </div>
</x-layouts.error>
