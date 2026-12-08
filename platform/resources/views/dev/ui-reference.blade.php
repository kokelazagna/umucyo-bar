{{--
    F0 design reference gallery (/_ui/reference, APP_ENV=local only; P-073).
    Pattern compositions for the main module screens, built only from tokens and shared x-ui components.
    Inspired by (not copied from) Linear, Stripe Dashboard, Shopify Admin, Square POS and Toast.
    Every figure on this page is a layout sample, not business data; real screens take figures from report services only.
--}}
@php
    $days = ['Mon' => 412000, 'Tue' => 388500, 'Wed' => 455000, 'Thu' => 503500, 'Fri' => 781000, 'Sat' => 926500, 'Sun' => 640000];
    $methods = [['Cash', 2310000, 'primary'], ['Mobile Money', 1388000, 'primary'], ['Card', 241000, 'primary'], ['Credit', 167500, 'warning']];
    $methodsTotal = array_sum(array_column($methods, 1));
    $products = [
        ['Primus 72 cl', 'Beers', 'Bottle · crate of 12', 148, 40, 1500],
        ['Mützig 33 cl', 'Beers', 'Bottle · crate of 24', 26, 48, 1200],
        ['Fanta Orange 30 cl', 'Soft drinks', 'Bottle · crate of 24', 9, 24, 600],
        ['Waragi 20 cl', 'Spirits', 'Bottle', 0, 12, 2500],
        ['Brochette (goat)', 'Kitchen', 'Portion', null, null, 2000],
    ];
    $tiles = [
        ['Primus 72 cl', 1500, 148, 'bottles', false], ['Mützig 33 cl', 1200, 26, 'bottles', false], ['Amstel 33 cl', 1300, 7, 'bottles', true],
        ['Fanta Orange 30 cl', 600, 9, 'bottles', true], ['Inyange water 50 cl', 500, 64, 'bottles', false], ['Waragi 20 cl', 2500, 0, 'bottles', false],
        ['Brochette (goat)', 2000, null, null, false], ['Chips (portion)', 1500, null, null, false],
    ];
@endphp
<x-layouts.app title="Design reference">
    <x-slot:nav>
        <x-ui.nav-group label="Gallery">
            <x-ui.nav-link href="{{ route('dev.ui-gallery') }}" icon="boxes">Components</x-ui.nav-link>
            <x-ui.nav-link href="{{ route('dev.ui-reference') }}" icon="layout-dashboard" :current="true">Design reference</x-ui.nav-link>
        </x-ui.nav-group>
        <x-ui.nav-group label="Patterns">
            <x-ui.nav-link href="#dashboard" icon="chart-column">Dashboard</x-ui.nav-link>
            <x-ui.nav-link href="#inventory" icon="package">Inventory list</x-ui.nav-link>
            <x-ui.nav-link href="#pos" icon="shopping-cart">Point of sale</x-ui.nav-link>
            <x-ui.nav-link href="#tables" icon="utensils-crossed">Table floor</x-ui.nav-link>
            <x-ui.nav-link href="#cash" icon="wallet">Cash count</x-ui.nav-link>
        </x-ui.nav-group>
    </x-slot:nav>

    <x-ui.page-header title="Design reference" description="How the shared components compose into the main screens. All figures are layout samples.">
        <x-slot:breadcrumbs><x-ui.breadcrumbs :items="['Developer' => route('dev.ui-gallery'), 'Design reference' => null]" /></x-slot:breadcrumbs>
    </x-ui.page-header>

    <x-ui.section title="What each reference teaches" id="principles">
        <x-ui.card :flush="true">
            <x-ui.table caption="Reference products and what Umucyo Bar takes from them" :caption-hidden="true">
                <x-slot:head><x-ui.th>Reference</x-ui.th><x-ui.th>What we take</x-ui.th><x-ui.th>Where it shows</x-ui.th></x-slot:head>
                <tr><td>Linear</td><td>Quiet surfaces, tight type scale, consistent spacing and keyboard-first interactions</td><td>Shell, navigation, every component</td></tr>
                <tr><td>Stripe Dashboard</td><td>Figures first: tabular numbers, honest charts, transaction tables that read at a glance</td><td>Dashboard, reports, cash</td></tr>
                <tr><td>Shopify Admin</td><td>List toolbars with saved views, filters and clear stock status</td><td>Products, inventory, customers, suppliers</td></tr>
                <tr><td>Square POS</td><td>Large touch tiles, one clear order panel, a single dominant charge action</td><td>Point of sale</td></tr>
                <tr><td>Toast</td><td>Table status visible from across the room, rounds and tabs per table</td><td>Tables and tabs</td></tr>
            </x-ui.table>
        </x-ui.card>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Dashboard --}}
    <x-ui.section id="dashboard" title="Dashboard" description="Stripe-like: the period first, four figures, one honest chart, then the detail.">
        <div class="ub-ref-frame ub-stack">
            <x-ui.filter-bar>
                <div class="ub-chips" role="group" aria-label="Period">
                    <x-ui.chip>Today</x-ui.chip>
                    <x-ui.chip :pressed="true">This week</x-ui.chip>
                    <x-ui.chip>This month</x-ui.chip>
                    <x-ui.chip>Custom</x-ui.chip>
                </div>
                <x-slot:actions>
                    <x-ui.button icon="download">Export</x-ui.button>
                    <x-ui.button variant="primary" icon="shopping-cart">Open POS</x-ui.button>
                </x-slot:actions>
            </x-ui.filter-bar>
            <div class="ub-grid">
                <x-ui.stat-card label="Sales" value="4,106,500" unit="RWF" trend="up" trend-label="12% more than last week" />
                <x-ui.stat-card label="Gross profit" value="1,284,000" unit="RWF" trend="up" trend-label="8% more than last week" />
                <x-ui.stat-card label="Expenses" value="356,000" unit="RWF" trend="down" trend-label="4% less than last week" />
                <x-ui.stat-card label="Open tabs" value="6" trend="flat" trend-label="Same as yesterday" />
            </div>
            <div class="ub-grid ub-grid--wide">
                <x-ui.card title="Sales by day" description="Completed sales this week, in RWF.">
                    <x-ui.chart-bar :data="$days" caption="Sales by day, this week" format="money" />
                </x-ui.card>
                <x-ui.card title="Payment methods" description="Share of this week’s sales.">
                    <ul class="ub-breakdown">
                        @foreach ($methods as [$name, $amount, $variant])
                            <li>
                                <div class="ub-breakdown__row"><span>{{ $name }}</span><span class="ub-breakdown__value ub-num">@money($amount)</span></div>
                                <x-ui.meter :value="$amount" :max="$methodsTotal" :label="$name" :variant="$variant" />
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>
            </div>
            <x-ui.card title="Recent sales" :flush="true">
                <x-slot:actions><x-ui.link href="#dashboard">View all</x-ui.link></x-slot:actions>
                <x-ui.table caption="Recent sales" :caption-hidden="true">
                    <x-slot:head><x-ui.th>Receipt</x-ui.th><x-ui.th>Time</x-ui.th><x-ui.th>Cashier</x-ui.th><x-ui.th>Payment</x-ui.th><x-ui.th :numeric="true">Total</x-ui.th><x-ui.th>Status</x-ui.th></x-slot:head>
                    @foreach ([['S-000231', '21:42', 'Cash', 7500, 'success', 'Completed'], ['S-000230', '21:35', 'Mobile Money', 12000, 'success', 'Completed'], ['S-000229', '21:18', 'Credit', 9000, 'warning', 'On credit'], ['S-000228', '20:57', 'Cash', 3000, 'danger', 'Cancelled']] as [$receipt, $time, $method, $total, $variant, $status])
                        <tr><td class="ub-tabular">{{ $receipt }}</td><td class="ub-tabular">{{ $time }}</td><td>Sample user</td><td>{{ $method }}</td><td class="ub-num">@money($total)</td><td><x-ui.badge :variant="$variant" :dot="true">{{ $status }}</x-ui.badge></td></tr>
                    @endforeach
                </x-ui.table>
            </x-ui.card>
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Inventory --}}
    <x-ui.section id="inventory" title="Inventory list" description="Shopify-like: saved views as tabs, one toolbar, stock in the base unit with its packs.">
        <div class="ub-ref-frame">
            <x-ui.tabs id="inv-views" label="Product views" :tabs="['all' => 'All products', 'low' => 'Low stock', 'out' => 'Out of stock', 'archived' => 'Archived']">
                <x-ui.tab-panel tabs="inv-views" name="all" :active="true">
                    <x-ui.filter-bar count="Showing 5 of 87 products">
                        <x-ui.search name="inv_q" label="Search products" placeholder="Search by name or code…" />
                        <x-ui.dropdown id="inv-cat" label="Category" align="start">
                            <x-ui.dropdown-item :checked="true">All categories</x-ui.dropdown-item>
                            <x-ui.dropdown-item :checked="false">Beers</x-ui.dropdown-item>
                            <x-ui.dropdown-item :checked="false">Soft drinks</x-ui.dropdown-item>
                            <x-ui.dropdown-item :checked="false">Spirits</x-ui.dropdown-item>
                        </x-ui.dropdown>
                        <x-slot:actions>
                            <x-ui.button icon="download">Export</x-ui.button>
                            <x-ui.button variant="primary" icon="plus">Add product</x-ui.button>
                        </x-slot:actions>
                    </x-ui.filter-bar>
                    <x-ui.card :flush="true">
                        <x-ui.table caption="Products" :caption-hidden="true">
                            <x-slot:head>
                                <x-ui.th href="#inventory" direction="asc">Product</x-ui.th>
                                <x-ui.th>Category</x-ui.th>
                                <x-ui.th :numeric="true" href="#inventory">In stock</x-ui.th>
                                <x-ui.th>Level</x-ui.th>
                                <x-ui.th :numeric="true">Price</x-ui.th>
                                <x-ui.th><span class="ub-visually-hidden">Actions</span></x-ui.th>
                            </x-slot:head>
                            @foreach ($products as $i => [$name, $category, $units, $stock, $alert, $price])
                                @php
                                    [$variant, $status] = match (true) {
                                        $stock === null => ['neutral', 'Not tracked'],
                                        $stock <= 0 => ['danger', 'Out of stock'],
                                        $stock <= $alert => ['warning', 'Low stock'],
                                        default => ['success', 'In stock'],
                                    };
                                @endphp
                                <tr>
                                    <td><span class="ub-order-line__name">{{ $name }}</span><br><span class="ub-muted">{{ $units }}</span></td>
                                    <td>{{ $category }}</td>
                                    <td class="ub-num">{{ $stock ?? '—' }}</td>
                                    <td><x-ui.badge :variant="$variant" :dot="$stock !== null">{{ $status }}</x-ui.badge></td>
                                    <td class="ub-num">@money($price)</td>
                                    <td>
                                        <x-ui.dropdown id="inv-row-{{ $i }}" label="Actions for {{ $name }}" :icon-only="true" variant="tertiary">
                                            <x-ui.dropdown-item icon="pencil">Edit</x-ui.dropdown-item>
                                            <x-ui.dropdown-item icon="boxes">Adjust stock</x-ui.dropdown-item>
                                            <x-ui.dropdown-item icon="scroll-text">Stock movements</x-ui.dropdown-item>
                                        </x-ui.dropdown>
                                    </td>
                                </tr>
                            @endforeach
                        </x-ui.table>
                        <x-slot:footer><x-ui.pagination :current="1" :last="18" :total="87" :per-page="5" label="products" /></x-slot:footer>
                    </x-ui.card>
                </x-ui.tab-panel>
                <x-ui.tab-panel tabs="inv-views" name="low"><x-ui.empty-state variant="no-results" title="Layout sample" text="Each saved view reuses the same toolbar and table." /></x-ui.tab-panel>
                <x-ui.tab-panel tabs="inv-views" name="out"><x-ui.empty-state title="Nothing is out of stock" text="Products at zero appear here." /></x-ui.tab-panel>
                <x-ui.tab-panel tabs="inv-views" name="archived"><x-ui.empty-state title="No archived products" /></x-ui.tab-panel>
            </x-ui.tabs>
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- POS --}}
    <x-ui.section id="pos" title="Point of sale" description="Square-like: categories and search on top, large tiles, one order panel, one dominant charge action.">
        <div class="ub-ref-frame ub-stack">
            <div class="ub-pos">
                <div class="ub-pos__catalogue">
                    <x-ui.search name="pos_q" label="Search products" placeholder="Search products…" />
                    <div class="ub-chips" role="group" aria-label="Categories">
                        <x-ui.chip :pressed="true" :count="42">All</x-ui.chip>
                        <x-ui.chip :count="14">Beers</x-ui.chip>
                        <x-ui.chip :count="11">Soft drinks</x-ui.chip>
                        <x-ui.chip :count="9">Spirits</x-ui.chip>
                        <x-ui.chip :count="8">Kitchen</x-ui.chip>
                    </div>
                    <div class="ub-pos__tiles">
                        @foreach ($tiles as [$name, $price, $stock, $unit, $low])
                            <x-ui.product-tile :name="$name" :price="$price" :stock="$stock" :unit="$unit" :low="$low" />
                        @endforeach
                    </div>
                </div>
                <aside class="ub-order" aria-labelledby="pos-order-title">
                    <div class="ub-order__head">
                        <h3 id="pos-order-title">Current order</h3>
                        <x-ui.button variant="tertiary" size="sm" icon="trash-2">Clear</x-ui.button>
                    </div>
                    <ul class="ub-order__lines">
                        <x-ui.order-line id="ol-1" name="Primus 72 cl" :quantity="4" :price="1500" unit="bottle" />
                        <x-ui.order-line id="ol-2" name="Fanta Orange 30 cl" :quantity="2" :price="600" unit="bottle" />
                        <x-ui.order-line id="ol-3" name="Brochette (goat)" :quantity="3" :price="2000" unit="portion" />
                    </ul>
                    <dl class="ub-order__totals">
                        <div><dt>Items</dt><dd>9</dd></div>
                        <div><dt>Discount</dt><dd>@money(0)</dd></div>
                        <div class="ub-order__grand"><dt>Total</dt><dd>@money(13200)</dd></div>
                    </dl>
                    <div class="ub-order__pay">
                        <x-ui.radio-group name="pos_payment" legend="Payment method" variant="segmented" value="cash"
                            :options="['cash' => 'Cash', 'mobile_money' => 'Mobile Money', 'card' => 'Card', 'credit' => 'Credit']" />
                        <x-ui.button variant="primary" size="xl" :block="true" icon="banknote">Charge @money(13200)</x-ui.button>
                    </div>
                </aside>
            </div>
            <x-ui.offline-bar state="offline" :pending="2" :static="true" />
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Tables --}}
    <x-ui.section id="tables" title="Table floor" description="Toast-like: every table’s state readable at a distance, in words and with a coloured rule.">
        <div class="ub-ref-frame">
            <x-ui.filter-bar count="6 open tabs · 2 tables with rounds to serve">
                <div class="ub-chips" role="group" aria-label="Areas">
                    <x-ui.chip :pressed="true">All areas</x-ui.chip>
                    <x-ui.chip>Terrace</x-ui.chip>
                    <x-ui.chip>Inside</x-ui.chip>
                    <x-ui.chip>VIP</x-ui.chip>
                </div>
                <x-slot:actions><x-ui.button variant="primary" icon="plus">Open tab</x-ui.button></x-slot:actions>
            </x-ui.filter-bar>
            <div class="ub-floor">
                <x-ui.table-tile name="T1" status="open" since="19:05" :total="18500" />
                <x-ui.table-tile name="T2" status="drafts" since="19:40" :total="9000" :drafts="1" />
                <x-ui.table-tile name="T3" status="free" :seats="4" />
                <x-ui.table-tile name="T4" status="open" since="20:12" :total="32000" />
                <x-ui.table-tile name="T5" status="free" :seats="6" />
                <x-ui.table-tile name="T6" status="drafts" since="20:31" :total="4500" :drafts="2" />
                <x-ui.table-tile name="VIP 1" status="open" since="18:50" :total="76000" />
                <x-ui.table-tile name="Bar 1" status="free" :seats="2" />
            </div>
        </div>
    </x-ui.section>

    {{-- ---------------------------------------------------------------- Cash --}}
    <x-ui.section id="cash" title="Cash count" description="Stripe-like reconciliation: expected, counted and the difference, each labelled.">
        <div class="ub-ref-frame">
            <div class="ub-grid ub-grid--wide">
                <x-ui.card title="Close cash session" description="Opened today at 08:00 by Sample user.">
                    <div class="ub-stack">
                        <x-ui.key-value :items="['Opening float' => \App\Support\View\Format::money(50000), 'Cash sales' => \App\Support\View\Format::money(2310000), 'Deposits' => \App\Support\View\Format::money(0), 'Withdrawals and expenses' => \App\Support\View\Format::money(-120000)]" />
                        <x-ui.money-input name="counted" label="Counted cash" value="2,238,000" hint="Count the drawer before closing." />
                        <x-ui.alert variant="warning" title="Difference: −2,000 RWF">Expected @money(2240000), counted @money(2238000). Add a note before closing.</x-ui.alert>
                    </div>
                    <x-slot:footer>
                        <div class="ub-form-actions">
                            <x-ui.button>Cancel</x-ui.button>
                            <x-ui.button variant="primary">Close session</x-ui.button>
                        </div>
                    </x-slot:footer>
                </x-ui.card>
                <x-ui.card title="Session activity">
                    <x-ui.timeline>
                        <x-ui.timeline-item time="21:10" meta="Sample user">Expense recorded · @money(20000)</x-ui.timeline-item>
                        <x-ui.timeline-item time="17:45" meta="Sample user">Withdrawal · @money(100000)</x-ui.timeline-item>
                        <x-ui.timeline-item time="08:00" meta="Sample user">Session opened · float @money(50000)</x-ui.timeline-item>
                    </x-ui.timeline>
                </x-ui.card>
            </div>
        </div>
    </x-ui.section>
</x-layouts.app>
