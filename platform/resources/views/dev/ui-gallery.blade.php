{{--
    F0 component gallery (/_ui, APP_ENV=local only). Every x-ui component and state, in the real shell.
    Values on this page are layout samples, not business data.
--}}
@php
    $swatches = [
        'Surfaces' => ['--ub-bg' => 'Background', '--ub-surface' => 'Surface', '--ub-surface-raised' => 'Raised', '--ub-surface-sunken' => 'Sunken', '--ub-border' => 'Border', '--ub-border-input' => 'Input border'],
        'Text' => ['--ub-text' => 'Text', '--ub-text-muted' => 'Muted', '--ub-text-placeholder' => 'Placeholder', '--ub-primary' => 'Primary', '--ub-primary-soft' => 'Primary soft', '--ub-selected' => 'Selected'],
        'Status' => ['--ub-success' => 'Success', '--ub-warning' => 'Warning', '--ub-danger' => 'Danger', '--ub-info' => 'Info', '--ub-success-soft' => 'Success soft', '--ub-danger-soft' => 'Danger soft'],
        'Charts' => ['--ub-chart-1' => 'Chart 1', '--ub-chart-2' => 'Chart 2', '--ub-chart-3' => 'Chart 3', '--ub-chart-4' => 'Chart 4', '--ub-chart-5' => 'Chart 5'],
    ];
    $icons = ['layout-dashboard', 'shopping-cart', 'utensils-crossed', 'receipt', 'package', 'boxes', 'truck', 'wallet', 'users', 'hand-coins', 'banknote', 'chart-column', 'user-cog', 'scroll-text', 'settings', 'database-backup', 'search', 'plus', 'pencil', 'trash-2', 'download', 'printer', 'calendar', 'wifi-off', 'refresh-cw'];
@endphp
<x-layouts.app title="Component gallery">
    <style nonce="{{ Vite::cspNonce() }}">
        @foreach (collect($swatches)->collapse()->keys() as $token)
            [data-swatch="{{ $token }}"] { background: var({{ $token }}); }
        @endforeach
    </style>
    <x-slot:nav>
        <x-ui.nav-group label="Gallery">
            <x-ui.nav-link href="{{ route('dev.ui-gallery') }}" icon="boxes" :current="true">Components</x-ui.nav-link>
            <x-ui.nav-link href="{{ route('dev.ui-reference') }}" icon="layout-dashboard">Design reference</x-ui.nav-link>
        </x-ui.nav-group>
        <x-ui.nav-group label="Foundations">
            <x-ui.nav-link href="#colours" icon="settings">Colours and type</x-ui.nav-link>
            <x-ui.nav-link href="#brand" icon="boxes">Brand and icons</x-ui.nav-link>
        </x-ui.nav-group>
        <x-ui.nav-group label="Components">
            <x-ui.nav-link href="#buttons" icon="shopping-cart">Buttons</x-ui.nav-link>
            <x-ui.nav-link href="#forms" icon="pencil">Forms</x-ui.nav-link>
            <x-ui.nav-link href="#containers" icon="package">Containers</x-ui.nav-link>
            <x-ui.nav-link href="#overlays" icon="receipt">Overlays</x-ui.nav-link>
            <x-ui.nav-link href="#navigation" icon="truck">Navigation</x-ui.nav-link>
            <x-ui.nav-link href="#data" icon="chart-column">Data</x-ui.nav-link>
            <x-ui.nav-link href="#feedback" icon="info">Feedback</x-ui.nav-link>
            <x-ui.nav-link href="#states" icon="inbox">Page states</x-ui.nav-link>
        </x-ui.nav-group>
    </x-slot:nav>

    <x-slot:actions>
        <x-ui.button variant="tertiary" icon="search" label="Search (from F1)" disabled />
    </x-slot:actions>

    <x-ui.page-header title="Component gallery" description="Every F0 component and state in both themes. Values are layout samples, not business data.">
        <x-slot:breadcrumbs><x-ui.breadcrumbs :items="['Developer' => '#', 'Component gallery' => null]" /></x-slot:breadcrumbs>
        <x-slot:actions>
            <x-ui.button icon="moon" data-ub-theme-set="dark">Dark</x-ui.button>
            <x-ui.button icon="sun" data-ub-theme-set="light">Light</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- ---------------------------------------------------------------- Foundations --}}
    <x-ui.section id="colours" title="Colours and type" description="Semantic tokens. Components never use raw values.">
        <div class="ub-stack">
            @foreach ($swatches as $group => $tokens)
                <div>
                    <span class="ub-gallery__label">{{ $group }}</span>
                    <div class="ub-gallery__demo">
                        @foreach ($tokens as $token => $name)
                            <div class="ub-swatch"><span class="ub-swatch__chip" data-swatch="{{ $token }}"></span><span>{{ $name }}</span><code class="ub-muted">{{ $token }}</code></div>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <x-ui.card title="Type scale" description="Inter, 14 px base, tabular figures for amounts.">
                <div class="ub-stack">
                    <h1>Heading 1 · Sales overview</h1>
                    <h2>Heading 2 · Today’s takings</h2>
                    <h3>Heading 3 · Payment methods</h3>
                    <p>Body text at 14 px. Stock is kept in the base unit; crates and packs convert with the product’s factor.</p>
                    <p class="ub-muted">Muted text for hints and secondary information.</p>
                    <p class="ub-money">@money(1500) · @money('1234567.50') · @money(0)</p>
                    <p class="ub-num">@datetime('2026-12-07 12:05:00') · @date(now())</p>
                </div>
            </x-ui.card>
        </div>
    </x-ui.section>

    <x-ui.section id="brand" title="Brand and icons">
        <div class="ub-grid">
            <x-ui.card title="Logo">
                <div class="ub-gallery__demo">
                    <x-ui.logo />
                    <x-ui.logo variant="ink" />
                    <span class="ub-gallery__brand-tile"><x-ui.logo variant="mono" /></span>
                    <x-ui.logo :mark-only="true" />
                </div>
            </x-ui.card>
            <x-ui.card title="Icons" description="Lucide (ISC), one inline sprite, 1.75 stroke.">
                <div class="ub-gallery__demo">
                    @foreach ($icons as $icon)
                        <x-ui.tooltip :text="$icon"><span tabindex="0"><x-ui.icon :name="$icon" :label="$icon" /></span></x-ui.tooltip>
                    @endforeach
                </div>
            </x-ui.card>
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Buttons --}}
    <x-ui.section id="buttons" title="Buttons" description="One primary action per area. Danger only for destructive actions.">
        <x-ui.card>
            <div class="ub-stack">
                <div><span class="ub-gallery__label">Variants</span>
                    <div class="ub-gallery__demo">
                        <x-ui.button variant="primary" icon="plus">New sale</x-ui.button>
                        <x-ui.button>Secondary</x-ui.button>
                        <x-ui.button variant="tertiary">Tertiary</x-ui.button>
                        <x-ui.button variant="danger" icon="trash-2">Cancel sale</x-ui.button>
                        <x-ui.button variant="danger-outline">Void round</x-ui.button>
                        <x-ui.link href="#buttons">Text link</x-ui.link>
                    </div>
                </div>
                <div><span class="ub-gallery__label">Sizes</span>
                    <div class="ub-gallery__demo">
                        <x-ui.button variant="primary" size="sm">Small</x-ui.button>
                        <x-ui.button variant="primary">Medium</x-ui.button>
                        <x-ui.button variant="primary" size="lg">Large</x-ui.button>
                        <x-ui.button variant="primary" size="xl" icon="banknote">Charge (POS)</x-ui.button>
                    </div>
                </div>
                <div><span class="ub-gallery__label">States</span>
                    <div class="ub-gallery__demo">
                        <x-ui.button variant="primary" :loading="true">Saving</x-ui.button>
                        <x-ui.button variant="primary" :disabled="true">Disabled</x-ui.button>
                        <x-ui.button :disabled="true">Disabled</x-ui.button>
                        <x-ui.button icon="pencil" label="Edit" />
                        <x-ui.button variant="tertiary" icon="ellipsis" label="More actions" />
                        <x-ui.button href="#buttons" icon="download">Link as button</x-ui.button>
                    </div>
                </div>
                <div class="ub-gallery__narrow"><x-ui.button variant="primary" size="lg" :block="true">Full width</x-ui.button></div>
            </div>
        </x-ui.card>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Forms --}}
    <x-ui.section id="forms" title="Forms" description="Label above, hint and error linked with aria-describedby, error text never colour-only.">
        <div class="ub-grid">
            <x-ui.card title="Text fields">
                <form class="ub-stack">
                    <x-ui.input name="name" label="Product name" placeholder="e.g. Primus 72 cl" hint="Shown on receipts." :required="true" />
                    <x-ui.input name="email" type="email" label="E-mail" value="owner@example" error="Enter a valid e-mail address." />
                    <x-ui.input name="code" label="Code (read only)" value="PRD-0042" readonly />
                    <x-ui.input name="disabled" label="Disabled" value="Not editable" disabled />
                    <x-ui.select name="category" label="Category" placeholder="Choose a category" :options="['1' => 'Beers', '2' => 'Soft drinks', '3' => 'Spirits']" />
                    <x-ui.textarea name="note" label="Note" hint="Optional." rows="3" />
                </form>
            </x-ui.card>
            <x-ui.card title="Amounts and quantities">
                <form class="ub-stack">
                    <x-ui.money-input name="amount" label="Amount received" value="1,500" />
                    <x-ui.money-input name="opening" label="Opening float" error="The amount must be zero or more." value="-200" />
                    <x-ui.quantity-input name="qty" label="Quantity" :value="2" :min="1" :max="99" unit="bottles" />
                    <x-ui.radio-group name="payment" legend="Payment method" variant="segmented" value="cash"
                        :options="['cash' => 'Cash', 'mobile_money' => 'Mobile Money', 'bank' => 'Bank', 'card' => 'Card']" />
                    <x-ui.radio-group name="unit" legend="Sell by" value="base" :options="['base' => ['Bottle', 'Base unit'], 'crate' => ['Crate', '× 12 bottles']]" />
                </form>
            </x-ui.card>
            <x-ui.card title="Choices and filters">
                <form class="ub-stack">
                    <x-ui.checkbox name="track" label="Track stock for this product" :checked="true" />
                    <x-ui.checkbox name="archived" label="Show archived" hint="Archived products cannot be sold." />
                    <x-ui.checkbox name="locked" label="Disabled option" :disabled="true" />
                    <x-ui.switch name="compact" label="Compact tables" />
                    <x-ui.switch name="sound" label="Checkout sound" :checked="true" />
                </form>
                <div class="ub-stack ub-gallery__spaced">
                    <x-ui.search name="q" label="Search products" placeholder="Search products…" value="primus" />
                    <x-ui.date-range :from="now()->startOfMonth()->format('Y-m-d')" :to="now()->format('Y-m-d')" />
                </div>
            </x-ui.card>
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Containers --}}
    <x-ui.section id="containers" title="Containers" description="Stat cards show one real metric each; these are layout samples.">
        <div class="ub-stack">
            <div class="ub-grid">
                <x-ui.stat-card label="Sample metric" value="1,500" unit="RWF" trend="up" trend-label="Higher than the previous period" />
                <x-ui.stat-card label="Sample count" value="42" trend="down" trend-label="Lower than the previous period" />
                <x-ui.stat-card label="Sample flat" value="0" unit="RWF" trend="flat" trend-label="No change" />
                <x-ui.stat-card label="Loading metric" :loading="true" />
            </div>
            <x-ui.card title="Card with actions" description="Header without a divider; footer for secondary information.">
                <x-slot:actions><x-ui.button size="sm" icon="download">Export</x-ui.button></x-slot:actions>
                <p>Card body. Cards group one topic; avoid walls of cards.</p>
                <x-slot:footer><span class="ub-muted">Footer</span></x-slot:footer>
            </x-ui.card>
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Overlays --}}
    <x-ui.section id="overlays" title="Overlays" description="Native dialog: focus is trapped, Esc closes, focus returns to the opener.">
        <x-ui.card>
            <div class="ub-gallery__demo">
                <x-ui.button data-ub-open="demo-modal">Open modal</x-ui.button>
                <x-ui.button data-ub-open="demo-drawer">Open drawer</x-ui.button>
                <x-ui.button variant="danger-outline" data-ub-open="demo-confirm">Open confirm dialog</x-ui.button>
                <x-ui.tooltip text="Tooltips add detail; they never hold essential information.">
                    <x-ui.button variant="tertiary" icon="info">Hover or focus me</x-ui.button>
                </x-ui.tooltip>
            </div>
        </x-ui.card>
        <x-ui.modal id="demo-modal" title="Edit product" description="Changes apply to new sales only.">
            <div class="ub-stack">
                <x-ui.input name="m_name" label="Product name" value="Primus 72 cl" />
                <x-ui.money-input name="m_price" label="Selling price" value="1,500" />
            </div>
            <x-slot:footer>
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button variant="primary" data-ub-close>Save</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
        <x-ui.drawer id="demo-drawer" title="Sale details" description="Layout sample.">
            <x-ui.key-value :items="['Receipt' => 'S-000123', 'Cashier' => 'Sample user', 'Payment' => 'Cash', 'Status' => 'Completed']" />
        </x-ui.drawer>
        <x-ui.confirm-dialog id="demo-confirm" title="Cancel sale S-000123?" message="The stock returns to inventory and the sale is marked cancelled. This cannot be undone." confirm-label="Cancel sale" cancel-label="Keep sale" />
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Navigation --}}
    <x-ui.section id="navigation" title="Navigation">
        <x-ui.card>
            <div class="ub-stack">
                <x-ui.breadcrumbs :items="['Inventory' => '#navigation', 'Products' => '#navigation', 'Primus 72 cl' => null]" />
                <x-ui.tabs id="demo-tabs" label="Product sections" :tabs="['overview' => 'Overview', 'units' => 'Units', 'history' => 'Price history']">
                    <x-ui.tab-panel tabs="demo-tabs" name="overview" :active="true"><p>Overview panel. Use the arrow keys to move between tabs.</p></x-ui.tab-panel>
                    <x-ui.tab-panel tabs="demo-tabs" name="units"><p>Units panel.</p></x-ui.tab-panel>
                    <x-ui.tab-panel tabs="demo-tabs" name="history"><p>Price history panel.</p></x-ui.tab-panel>
                </x-ui.tabs>
                <div class="ub-gallery__demo">
                    <x-ui.dropdown id="demo-menu" label="Actions">
                        <x-ui.dropdown-item icon="pencil">Edit</x-ui.dropdown-item>
                        <x-ui.dropdown-item icon="printer">Print receipt</x-ui.dropdown-item>
                        <x-ui.dropdown-item :separator="true" />
                        <x-ui.dropdown-item icon="trash-2" :danger="true">Cancel sale</x-ui.dropdown-item>
                    </x-ui.dropdown>
                    <x-ui.dropdown id="demo-menu-2" label="More actions" :icon-only="true" align="start">
                        <x-ui.dropdown-item icon="download">Export CSV</x-ui.dropdown-item>
                        <x-ui.dropdown-item icon="download">Export Excel</x-ui.dropdown-item>
                    </x-ui.dropdown>
                </div>
                <x-ui.pagination :current="3" :last="12" :total="287" :per-page="25" label="sales" />
            </div>
        </x-ui.card>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Data --}}
    <x-ui.section id="data" title="Data display">
        <div class="ub-stack">
            <x-ui.card title="Table" :flush="true">
                <x-ui.table caption="Sample products" :caption-hidden="true">
                    <x-slot:head>
                        <x-ui.th href="#data" direction="asc">Product</x-ui.th>
                        <x-ui.th>Category</x-ui.th>
                        <x-ui.th :numeric="true" href="#data">Stock</x-ui.th>
                        <x-ui.th :numeric="true">Price</x-ui.th>
                        <x-ui.th>Status</x-ui.th>
                    </x-slot:head>
                    @foreach ([['Primus 72 cl', 'Beers', 48, 1500, 'success', 'In stock'], ['Fanta 30 cl', 'Soft drinks', 6, 600, 'warning', 'Low stock'], ['Waragi 20 cl', 'Spirits', 0, 2500, 'danger', 'Out of stock'], ['Mützig 33 cl', 'Beers', 120, 1200, 'neutral', 'Archived']] as [$product, $category, $stock, $price, $variant, $status])
                        <tr>
                            <td>{{ $product }}</td>
                            <td>{{ $category }}</td>
                            <td class="ub-num">{{ $stock }}</td>
                            <td class="ub-num">@money($price)</td>
                            <td><x-ui.badge :variant="$variant" :dot="true">{{ $status }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                    <x-slot:foot><tr><th scope="row" colspan="3">Sample total</th><td class="ub-num">@money(5800)</td><td></td></tr></x-slot:foot>
                </x-ui.table>
            </x-ui.card>
            <div class="ub-grid">
                <x-ui.card title="Badges">
                    <div class="ub-gallery__demo">
                        <x-ui.badge>Draft</x-ui.badge>
                        <x-ui.badge variant="primary">Open</x-ui.badge>
                        <x-ui.badge variant="success" :dot="true">Completed</x-ui.badge>
                        <x-ui.badge variant="warning" :dot="true">Pending sync</x-ui.badge>
                        <x-ui.badge variant="danger" :dot="true">Cancelled</x-ui.badge>
                        <x-ui.badge variant="info">Served</x-ui.badge>
                    </div>
                </x-ui.card>
                <x-ui.card title="Key–value">
                    <x-ui.key-value :items="['Organization' => 'Sample bar', 'Time zone' => 'Africa/Kigali', 'Currency' => 'RWF']" />
                </x-ui.card>
                <x-ui.card title="Timeline">
                    <x-ui.timeline>
                        <x-ui.timeline-item time="12:05" datetime="2026-12-07T12:05:00+02:00" meta="Sample user">Round served</x-ui.timeline-item>
                        <x-ui.timeline-item time="11:40" datetime="2026-12-07T11:40:00+02:00" meta="Sample user">Round drafted</x-ui.timeline-item>
                        <x-ui.timeline-item time="11:30" datetime="2026-12-07T11:30:00+02:00">Tab opened</x-ui.timeline-item>
                    </x-ui.timeline>
                </x-ui.card>
            </div>
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Feedback --}}
    <x-ui.section id="feedback" title="Feedback">
        <div class="ub-stack">
            <x-ui.alert title="Information">The cash session opened at 08:00.</x-ui.alert>
            <x-ui.alert variant="success" title="Saved">The purchase was confirmed and stock was added.</x-ui.alert>
            <x-ui.alert variant="warning" title="Low stock">3 products are below their alert level.</x-ui.alert>
            <x-ui.alert variant="danger" title="Could not save">Stock is not sufficient for Fanta 30 cl.</x-ui.alert>
            <x-ui.card title="Toasts, spinner and skeleton">
                <div class="ub-gallery__demo">
                    <x-ui.button data-demo-toast="success">Success toast</x-ui.button>
                    <x-ui.button data-demo-toast="info">Info toast</x-ui.button>
                    <x-ui.button data-demo-toast="warning">Warning toast</x-ui.button>
                    <x-ui.button data-demo-toast="danger">Error toast (stays)</x-ui.button>
                    <x-ui.spinner size="sm" />
                    <x-ui.spinner />
                    <x-ui.spinner size="lg" />
                </div>
                <x-ui.skeleton :title="true" :lines="3" class="ub-gallery__spaced" />
            </x-ui.card>
            <x-ui.card title="Connection and sync status">
                <div class="ub-stack">
                    <x-ui.offline-bar state="online" :static="true" />
                    <x-ui.offline-bar state="offline" :pending="3" :static="true" />
                    <x-ui.offline-bar state="syncing" :pending="2" :static="true" />
                    <x-ui.offline-bar state="attention" :pending="1" :static="true"><x-ui.button size="sm">Review</x-ui.button></x-ui.offline-bar>
                </div>
            </x-ui.card>
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Page states --}}
    <x-ui.section id="states" title="Page states" description="Empty, no results, success, permission denied and error.">
        <div class="ub-grid">
            <x-ui.card><x-ui.empty-state title="No products yet" text="Add your first product to start selling.">
                <x-slot:actions><x-ui.button variant="primary" icon="plus">Add product</x-ui.button></x-slot:actions>
            </x-ui.empty-state></x-ui.card>
            <x-ui.card><x-ui.empty-state variant="no-results" title="No products match “waragi”" text="Try another name or clear the filters.">
                <x-slot:actions><x-ui.button>Clear filters</x-ui.button></x-slot:actions>
            </x-ui.empty-state></x-ui.card>
            <x-ui.card><x-ui.success-state title="Sale completed" text="Receipt S-000123 is ready.">
                <x-slot:actions><x-ui.button icon="printer">Print receipt</x-ui.button><x-ui.button variant="primary">New sale</x-ui.button></x-slot:actions>
            </x-ui.success-state></x-ui.card>
            <x-ui.card><x-ui.forbidden-state>
                <x-slot:actions><x-ui.button href="#states">Back to dashboard</x-ui.button></x-slot:actions>
            </x-ui.forbidden-state></x-ui.card>
            <x-ui.card><x-ui.error-state reference="ERR-7F3A">
                <x-slot:actions><x-ui.button icon="refresh-cw">Try again</x-ui.button></x-slot:actions>
            </x-ui.error-state></x-ui.card>
        </div>
    </x-ui.section>

    <x-slot:toasts>
        <x-ui.toast variant="success" title="Welcome">This toast was rendered by the server and leaves after 5 seconds.</x-ui.toast>
    </x-slot:toasts>
    <script type="module" nonce="{{ Vite::cspNonce() }}">
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-demo-toast]');
            if (!button || !window.ub) return;
            const variant = button.dataset.demoToast;
            const text = { success: 'Sale S-000123 completed.', info: 'The cash session is open.', warning: 'Fanta 30 cl is low on stock.', danger: 'The sale could not be saved. Try again.' }[variant];
            window.ub.toast(text, { variant });
        });
    </script>
</x-layouts.app>
