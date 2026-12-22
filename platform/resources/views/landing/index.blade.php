{{--
    D-123, redesigned D-127 (owner: professional, a real light and a real dark theme, no gradients). One theme for the
    whole page, light by default, with the same switch as the app. Pictures: the real app with an invented sample bar.
    Every claim here must be true of the app today: no customer numbers, offline only what F7 does (docs/reports/F7B_OFFLINE_REPORT.md), no EBM claim, and mobile
    money is recorded, not collected. Prices: D-109 (config/landing.php). Roles: App\Support\Auth\Abilities.
--}}
@php
    $register = \App\Http\Controllers\Auth\RegistrationController::open() ? route('register') : null;
    $whatsapp = preg_replace('/\D/', '', (string) config('landing.whatsapp'));
    $email = (string) config('landing.email');
    $demo = $whatsapp !== ''
        ? 'https://wa.me/'.$whatsapp.'?text='.rawurlencode('Hello, I would like a demo of ServeGrid.')
        : ($email !== '' ? 'mailto:'.$email.'?subject='.rawurlencode('ServeGrid demo') : (app()->isLocal() ? '#contact' : null)); // no contact yet: no demo button online
    $days = config('landing.trial_days');
    $description = 'ServeGrid is a hospitality management platform made in Rwanda: table orders, bills, stock, cash and reports in one place, priced in RWF.';
    $tour = [
        ['orders', 'Tables and orders', 'Take the order at the table, on a phone.', [
            'Waiters see only their own tables',
            'Every round is sent once and stays on the bill',
            'Move a tab to another table, or merge two',
        ]],
        ['stock', 'Stock and purchases', 'Buy in crates, sell in bottles, and the count stays right.', [
            'Every sale, delivery and breakage has a name and a time',
            'Low stock is marked before you run out',
            'The average cost follows each delivery',
        ]],
        ['reports', 'Reports', 'Know what you made last night before you open today.', [
            'Sales, cost of goods, expenses and net profit',
            'What sold best, and who owes you',
            'Download to Excel or print',
        ]],
    ];
    // How it holds up on a busy night. Measured in docs/reports/PERFORMANCE_P0_BASELINE_2026-12-21.md (P5, P6); offline: F7a/F7b.
    $qualities = [
        ['Keeps working offline', 'When the internet drops, a phone or computer that is already signed in keeps taking orders, sales and expenses. They are sent when the connection is back.'],
        ['Never counted twice', 'Every order and payment carries its own key. If it is sent twice, or the answer gets lost on the way, it is still recorded once.'],
        ['Installs like an app', 'Add it to the home screen of a phone or tablet, or to a computer. It opens in its own window, without the browser bar.'],
        ['Quick on any phone', 'The point of sale stays quick on an ordinary phone, even with hundreds of products. Tested with 100 people in 10 bars working at once: no request refused.'],
        ['Your bar only', 'Each bar’s records are kept apart from every other bar’s. What a person may do is checked on the server for every action, not only by hiding buttons.'],
        ['A name on every change', 'Sales, cancellations, discounts, stock counts and cash are recorded with who did it and when. Records are cancelled, never deleted.'],
        ['Light or dark', 'A light and a dark theme, or the one your device uses. Large buttons for fingers, and it also works with a keyboard.'],
        ['Your data stays yours', 'The owner can download all of the bar’s data at any time, and every report goes to Excel or the printer.'],
    ];
    // Before and after (owner, 2026-12-22): only what the app does today.
    $before = [
        ['Orders on paper, carried to the bar', 'Every round on the table’s bill, sent once from the waiter’s phone'],
        ['Stock counted in a notebook', 'Stock taken off with every sale, in bottles, from deliveries in crates'],
        ['The cash counted by eye at night', 'What should be in the drawer, against what was counted'],
        ['Who owes what, on scraps of paper', 'Each customer’s debts and payments, with a statement to print'],
        ['Phoning in for the night’s numbers', 'Sales, costs and profit on the owner’s phone, in the morning or right now'],
    ];
    $steps = [
        ['Sign up and set up', 'Add your products with their prices, your areas and tables, and your staff.'],
        ['Sign in on your phones', 'Each person signs in with their own account, on the phone, tablet or computer you already have.'],
        ['Take the first order', 'The waiter picks the table, the cashier takes the payment, and stock and cash follow by themselves.'],
    ];
    $roles = ['Waiter', 'Cashier', 'Stock manager', 'Manager', 'Owner'];
    $access = [
        ['Take table orders', [1, 1, 0, 1, 1]],
        ['Take payments, open and close the till', [0, 1, 0, 1, 1]],
        ['Customers and their debts', [0, 1, 0, 1, 1]],
        ['Products, deliveries and stock', [0, 0, 1, 1, 1]],
        ['Discounts and cancelled sales', [0, 0, 0, 1, 1]],
        ['Profit reports', [0, 0, 0, 1, 1]],
        ['Staff accounts and activity history', [0, 0, 0, 0, 1]],
    ];
    $faq = [
        ['Do I need special equipment?', 'No. It runs in the browser of the phone, tablet or computer you already have. If you want paper receipts, use a printer your computer can print to.'],
        ['Can staff use their own phones?', 'Yes. Each person has their own account and sees only what their job needs.'],
        ['What happens when the internet goes down?', 'You keep selling. On a phone or computer that is already signed in, you can take table orders, sell at the counter, settle the bills that were already open in cash or mobile money, and record expenses. It is all sent when the connection is back. Card, bank and credit sales, stock and reports need the connection.'],
        ['Does it give EBM receipts?', 'Not yet. ServeGrid prints its own receipts for you and your guest. Keep using your EBM for tax receipts.'],
        ['Can I bring my product list?', 'Yes. You can type it in yourself, or we load your products and prices with you as part of set-up and training.'],
        ['Who can see my figures?', 'Only the people you add, each according to their role. Every bar’s records are kept apart from every other bar’s.'],
        ['What if I stop?', 'Your data stays yours: the owner can download all of it at any time.'],
    ];
    $structured = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'SoftwareApplication', 'name' => 'ServeGrid', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'description' => $description,
            'publisher' => ['@type' => 'Organization', 'name' => config('product.company')],
            'offers' => array_map(fn ($p) => ['@type' => 'Offer', 'name' => $p['name'], 'price' => $p['month'], 'priceCurrency' => 'RWF'], array_values(config('landing.plans')))],
        ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($q) => ['@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faq)],
    ]];
@endphp
<x-layouts.base title="Hospitality management platform in Rwanda" theme="light" body-class="lp">
    <x-slot:head>
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ route('home') }}">
        <meta property="og:title" content="ServeGrid: hospitality management platform in Rwanda">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:type" content="website">
        <meta property="og:image" content="{{ asset('landing/floor-light.webp') }}">
        @vite(['resources/css/landing.css', 'resources/js/pages/landing.js'])
        <script type="application/ld+json" nonce="{{ Vite::cspNonce() }}">{!! json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    </x-slot:head>

    <header class="lp-top">
        <div class="lp-wrap lp-top__in">
            <a class="lp-top__logo" href="{{ route('home') }}" aria-label="ServeGrid"><x-ui.logo /></a>
            <nav class="lp-top__nav" aria-label="On this page">
                <a href="#product">Product</a>
                <a href="#roles">Roles</a>
                <a href="#reliability">Reliability</a>
                <a href="#pricing">Pricing</a>
                <a href="#questions">Questions</a>
            </nav>
            <div class="lp-top__go">
                <x-ui.theme-menu />
                <a class="lp-top__sign-in" href="{{ route('login') }}">Sign in</a>
                @if ($register ?? $demo)<x-ui.button variant="primary" href="{{ $register ?? $demo }}">{{ $register ? 'Start free' : 'Book a demo' }}</x-ui.button>@endif
            </div>
        </div>
    </header>

    <main id="main" tabindex="-1">
        @if ($register)
            <div class="lp-strip">
                <div class="lp-wrap lp-strip__in">
                    <p><strong>Free for {{ $days }} days.</strong> Every feature included. No payment details.</p>
                    <x-ui.link href="{{ $register }}">Start free</x-ui.link>
                </div>
            </div>
        @endif
        <section class="lp-hero">
            <div class="lp-wrap">
                <div class="lp-hero__text">
                    <div>
                        <h1>{{ config('product.tagline') }}</h1>
                        <p class="lp-lead">ServeGrid runs your table orders, bills, stock and cash in one place. You close with the right count, and you know what you made.</p>
                        <div class="lp-cta">
                            @if ($register)<x-ui.button variant="primary" size="lg" href="{{ $register }}">Start free trial</x-ui.button>@endif
                            @if ($demo)<x-ui.button :variant="$register ? 'secondary' : 'primary'" size="lg" href="{{ $demo }}">Book a demo</x-ui.button>@endif
                        </div>
                    </div>
                    <dl class="lp-facts">
                        <div><dt>Free trial</dt><dd>{{ $days }} days, no payment details</dd></div>
                        <div><dt>Price</dt><dd>From {{ number_format(config('landing.plans.bar.month')) }} RWF a month</dd></div>
                        <div><dt>Works on</dt><dd>Phone, tablet and computer</dd></div>
                        <div><dt>Set-up</dt><dd>On your own, or with us in Kigali</dd></div>
                    </dl>
                </div>
                <figure class="lp-hero__shot">
                    @include('landing._shot', ['name' => 'floor', 'w' => 2160, 'h' => 1350, 'alt' => 'The Tables screen of ServeGrid: each table with its state, the amount due and its waiter.'])
                    <figcaption>All pictures show the real app with sample data.</figcaption>
                </figure>
            </div>
        </section>

        <section class="lp-section" id="before" aria-labelledby="before-title">
            <div class="lp-wrap">
                <div class="lp-head">
                    <h2 id="before-title">One place instead of five</h2>
                    <p class="lp-lead">The paper, the notebook and the phone calls a bar runs on, and what does their work in ServeGrid.</p>
                </div>
                <table class="lp-compare">
                    <caption class="ub-visually-hidden">Without and with ServeGrid</caption>
                    <thead><tr><th scope="col">Without ServeGrid</th><th scope="col">With ServeGrid</th></tr></thead>
                    <tbody>
                        @foreach ($before as [$without, $with])
                            <tr><td data-label="Without ServeGrid">{{ $without }}</td><td data-label="With ServeGrid">{{ $with }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <div id="product">
            @foreach ($tour as [$id, $title, $text, $points])
                <section class="lp-section" aria-labelledby="{{ $id }}-title">
                    <div class="lp-wrap lp-feature">
                        <div class="lp-feature__text">
                            <h2 id="{{ $id }}-title">{{ $title }}</h2>
                            <p class="lp-lead">{{ $text }}</p>
                            <ul class="lp-points">
                                @foreach ($points as $point)<li>{{ $point }}</li>@endforeach
                            </ul>
                        </div>
                        @if ($id === 'orders')
                            <div class="lp-pair">
                                <div>@include('landing._shot', ['name' => 'tab', 'class' => 'lp-shot--right', 'w' => 1560, 'h' => 1050, 'alt' => 'The bill of one table with the drinks served and the button to settle it.'])</div>
                                <div>@include('landing._shot', ['name' => 'order', 'w' => 780, 'h' => 1560, 'alt' => 'The order screen on a waiter’s phone, with drinks and prices.'])</div>
                            </div>
                        @elseif ($id === 'stock')
                            <div>@include('landing._shot', ['name' => 'stock', 'w' => 1560, 'h' => 1050, 'alt' => 'The stock list: bottles in stock, the minimum, crate size and average cost, with one product marked low.'])</div>
                        @else
                            <div>@include('landing._shot', ['name' => 'morning', 'w' => 1560, 'h' => 1050, 'alt' => 'The morning after: sales, gross profit, expenses and net profit of the night.'])</div>
                        @endif
                    </div>
                </section>

                @if ($id === 'orders')
                    <section class="lp-section" id="cash" aria-labelledby="cash-title">
                        <div class="lp-wrap lp-feature">
                            <div class="lp-feature__text">
                                <h2 id="cash-title">Cash</h2>
                                <p class="lp-lead">At closing, the app already knows what should be in the drawer. Type what you counted and see the difference.</p>
                                <ul class="lp-points">
                                    <li>One cash session per shift, with the name of who opened and closed it</li>
                                    <li>Cash, mobile money, bank and card kept apart</li>
                                    <li>Deposits, withdrawals and expenses included</li>
                                </ul>
                            </div>
                            <form class="lp-till" data-lp-count data-expected="365500" aria-label="Try a cash count" novalidate>
                                <dl>
                                    <div><dt>Opening cash</dt><dd>50,000</dd></div>
                                    <div><dt>Cash sales</dt><dd>+ 312,500</dd></div>
                                    <div><dt>Debt paid by a customer</dt><dd>+ 15,000</dd></div>
                                    <div><dt>Expense: ice and charcoal</dt><dd>− 12,000</dd></div>
                                    <div class="lp-till__sum"><dt>Expected in the drawer</dt><dd>365,500 RWF</dd></div>
                                </dl>
                                <div class="lp-till__count">
                                    <label for="lp-counted">Try it: how much did you count?</label>
                                    <div class="lp-till__input"><input id="lp-counted" name="counted" inputmode="numeric" autocomplete="off" maxlength="11"><span>RWF</span></div>
                                    <p class="lp-till__answer" role="status" data-lp-answer>The difference appears here.</p>
                                </div>
                            </form>
                        </div>
                    </section>
                @endif
            @endforeach
        </div>

        <section class="lp-section" id="roles" aria-labelledby="roles-title">
            <div class="lp-wrap">
                <div class="lp-head">
                    <h2 id="roles-title">Everyone sees their job. You see everything.</h2>
                    <p class="lp-lead">Each person signs in with their own account, so you always know who did what.</p>
                </div>
                <div class="lp-table-wrap" tabindex="0" role="region" aria-labelledby="roles-title">
                    <table class="lp-table">
                        <thead><tr><th scope="col">What they can do</th>@foreach ($roles as $role)<th scope="col">{{ $role }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($access as [$what, $allowed])
                                <tr><th scope="row">{{ $what }}</th>@foreach ($allowed as $yes)<td>@if ($yes)<x-ui.icon name="check" /><span class="ub-visually-hidden">Yes</span>@else<span class="lp-table__no" aria-hidden="true">–</span><span class="ub-visually-hidden">No</span>@endif</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="lp-section" id="reliability" aria-labelledby="reliability-title">
            <div class="lp-wrap">
                <div class="lp-head">
                    <h2 id="reliability-title">Made for a busy night</h2>
                    <p class="lp-lead">The internet drops, ten people tap at once, a phone is old. The count stays right.</p>
                </div>
                <ul class="lp-qualities">
                    @foreach ($qualities as [$quality, $detail])
                        <li><h3>{{ $quality }}</h3><p>{{ $detail }}</p></li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section class="lp-section" id="start" aria-labelledby="start-title">
            <div class="lp-wrap">
                <div class="lp-head">
                    <h2 id="start-title">Open tonight</h2>
                    <p class="lp-lead">Nothing to install and no equipment to buy from us.</p>
                </div>
                <ol class="lp-steps">
                    @foreach ($steps as $i => [$step, $detail])
                        <li><span class="lp-steps__n" aria-hidden="true">{{ $i + 1 }}</span><h3>{{ $step }}</h3><p>{{ $detail }}</p></li>
                    @endforeach
                </ol>
                @if ($register)<div class="lp-cta lp-cta--after"><x-ui.button variant="primary" href="{{ $register }}">Start free</x-ui.button></div>@endif
            </div>
        </section>

        <section class="lp-section" id="pricing" aria-labelledby="price-title">
            <div class="lp-wrap">
                <div class="lp-head">
                    <h2 id="price-title">Pricing</h2>
                    <p class="lp-lead">Every plan has every feature. They differ in how many people can use it.</p>
                </div>
                <div class="lp-plans">
                    @foreach (config('landing.plans') as $plan)
                        <article class="lp-plan">
                            <h3>{{ $plan['name'] }}</h3>
                            <p class="lp-plan__for">{{ $plan['for'] }}</p>
                            <p class="lp-plan__price">@if ($plan['month'])<strong>{{ number_format($plan['month']) }}</strong> RWF a month @else<strong>Free</strong> for {{ $days }} days @endif</p>
                            <dl>
                                <div><dt>People</dt><dd>Up to {{ $plan['people'] }}</dd></div>
                                <div><dt>Paid yearly</dt><dd>{{ $plan['year'] ? number_format($plan['year']).' RWF' : '–' }}</dd></div>
                            </dl>
                        </article>
                    @endforeach
                </div>
                <p class="lp-note">A year costs the same as ten months. Set-up and training are optional: 50,000 RWF, once. Prices do not include VAT.</p>
            </div>
        </section>

        <section class="lp-section" id="questions" aria-labelledby="faq-title">
            <div class="lp-wrap lp-feature">
                <div class="lp-feature__text"><h2 id="faq-title">Questions</h2></div>
                <div class="lp-faq">
                    @foreach ($faq as [$question, $answer])
                        <details><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="lp-section lp-last" id="contact" aria-labelledby="last-title">
            <div class="lp-wrap lp-last__in">
                <div>
                    <h2 id="last-title">Try it on your next shift</h2>
                    <p class="lp-lead">Set up your products and tables, then run one night with it.</p>
                </div>
                <div class="lp-cta">
                    @if ($register)<x-ui.button variant="primary" size="lg" href="{{ $register }}">Start free trial</x-ui.button>@endif
                    @if ($demo && $demo !== '#contact')<x-ui.button :variant="$register ? 'secondary' : 'primary'" size="lg" href="{{ $demo }}">Book a demo</x-ui.button>@endif
                </div>
                @if ($demo === '#contact')
                    <p class="lp-todo">To add before publishing: the WhatsApp number or e-mail for demos. This note is shown only on this computer.</p>
                @endif
            </div>
        </section>
    </main>

    <footer class="lp-foot">
        <div class="lp-wrap lp-foot__in">
            <div>
                <x-ui.logo :endorsed="true" />
                <p>{{ config('product.category') }}, made in Rwanda.</p>
            </div>
            <nav aria-label="Footer">
                <a href="#product">Product</a><a href="#roles">Roles</a><a href="#reliability">Reliability</a><a href="#pricing">Pricing</a><a href="#questions">Questions</a><a href="{{ route('login') }}">Sign in</a>
                @include('landing._legal-links')
            </nav>
        </div>
    </footer>
</x-layouts.base>
