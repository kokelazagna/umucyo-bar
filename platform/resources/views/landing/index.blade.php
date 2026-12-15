{{--
    D-123: the public landing page (docs/design/LANDING_PAGE_PROPOSAL.md). One night in a bar, told with real screens
    of an invented sample bar. Every claim here must be true of the app today: no customer numbers, no offline claim,
    no EBM claim, and mobile money is recorded, not collected. Prices: D-109 (config/landing.php).
--}}
@php
    $register = config('landing.registration') ? route('register') : null;
    $whatsapp = preg_replace('/\D/', '', (string) config('landing.whatsapp'));
    $email = (string) config('landing.email');
    $demo = $whatsapp !== ''
        ? 'https://wa.me/'.$whatsapp.'?text='.rawurlencode('Hello, I would like a demo of Umucyo Bar.')
        : ($email !== '' ? 'mailto:'.$email.'?subject='.rawurlencode('Umucyo Bar demo') : (app()->isLocal() ? '#contact' : null)); // no contact yet: no demo button online
    $days = config('landing.trial_days');
    $description = 'Umucyo Bar runs the tables, stock and cash of your bar in one place, so closing time holds no surprises. Made in Rwanda, priced in RWF.';
    $night = [
        ['17:00', 'Open the till', 'Count the opening cash once. From here on, every franc in and out has a record and a name.', 'open', 1560, 660, 'The cash session: opening cash, cash in, cash out, and what should be in the drawer.'],
        ['19:30', 'Take the first round', 'Your waiter picks drinks on their own phone and sees only their own tables. No shouting across the counter.', 'order', 780, 1560, 'A waiter’s phone with drinks and prices, ready to take an order.'],
        ['22:00', 'The floor is full', 'One look shows who is seated, since when, with which waiter, and what each table owes.', 'floor', 1560, 1050, 'The floor: open tables with the amount due and the waiter, and the free tables.'],
        ['23:15', 'The bill, please', 'Cash, mobile money, or part of each. A trusted regular can pay later, up to the limit you set.', 'tab', 1560, 1050, 'The bill of one table with every drink served, and the button to settle it.'],
        ['01:00', 'Count and close', 'Type what is in the drawer. You see the difference now, while everyone is still here to explain it.', 'count', 1560, 1050, 'Closing the till: the counted cash matches the expected cash.'],
        ['Morning', 'Know what you made', 'Sales, cost, expenses and profit, from your phone, before the first coffee.', 'morning', 1560, 1050, 'The morning after: sales, gross profit, expenses and net profit of the night.'],
    ];
    $faq = [
        ['Do I need special equipment?', 'No. It runs in the browser of the phone, tablet or computer you already have. If you want paper receipts, use a printer your computer can print to.'],
        ['Can staff use their own phones?', 'Yes. Each person has their own account and sees only what their job needs. A waiter sees their own tables, never your profit.'],
        ['What happens when the internet goes down?', 'Today you need a connection to record sales. Selling without internet is what we are building next, and this answer will change when it is ready.'],
        ['Does it give EBM receipts?', 'Not yet. Umucyo Bar prints its own receipts for you and your guest. Keep using your EBM for tax receipts.'],
        ['Can I bring my product list?', 'Yes. You can type it in yourself, or we load your products and prices with you as part of set-up and training.'],
        ['Who can see my figures?', 'Only the people you add, each according to their role. Every bar’s records are kept apart from every other bar’s.'],
        ['What if I stop?', 'Your data stays yours: the owner can download all of it at any time.'],
    ];
    $structured = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'SoftwareApplication', 'name' => 'Umucyo Bar', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'description' => $description,
            'offers' => array_map(fn ($p) => ['@type' => 'Offer', 'name' => $p['name'], 'price' => $p['month'], 'priceCurrency' => 'RWF'], array_values(config('landing.plans')))],
        ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($q) => ['@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]]], $faq)],
    ]];
@endphp
<x-layouts.base title="Bar management software in Rwanda" theme="light" :fixed-theme="true" body-class="lp">
    <x-slot:head>
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ route('home') }}">
        <meta property="og:title" content="Umucyo Bar: see the whole night clearly">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:type" content="website">
        <meta property="og:image" content="{{ asset('landing/floor.webp') }}">
        @vite(['resources/css/landing.css', 'resources/js/pages/landing.js'])
        <script type="application/ld+json" nonce="{{ Vite::cspNonce() }}">{!! json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    </x-slot:head>

    <header class="lp-bar lp-dark" data-lp-bar>
        <div class="lp-wrap lp-bar__in">
            <a class="lp-bar__logo" href="{{ route('home') }}" aria-label="Umucyo Bar"><x-ui.logo /></a>
            <nav class="lp-bar__nav" aria-label="On this page">
                <a href="#night">How it works</a>
                <a href="#stock">Stock</a>
                <a href="#pricing">Pricing</a>
                <a href="#questions">Questions</a>
            </nav>
            <div class="lp-bar__go">
                <a class="lp-bar__sign-in" href="{{ route('login') }}">Sign in</a>
                @if ($register ?? $demo)<a class="lp-btn lp-btn--small" href="{{ $register ?? $demo }}">{{ $register ? 'Start free' : 'Book a demo' }}</a>@endif
            </div>
        </div>
    </header>

    <main id="main" tabindex="-1">
        <section class="lp-hero lp-dark">
            <div class="lp-wrap lp-hero__in">
                <h1>See the whole night clearly.</h1>
                <p class="lp-lead">Umucyo Bar runs your tables, stock and cash in one place, so closing time holds no surprises.</p>
                <div class="lp-cta">
                    @if ($register)<a class="lp-btn" href="{{ $register }}">Start free trial</a>@endif
                    @if ($demo)<a class="lp-btn {{ $register ? 'lp-btn--quiet' : '' }}" href="{{ $demo }}">Book a demo</a>@endif
                </div>
                <p class="lp-small">{{ $days }} days free. Prices in RWF. Set-up in Kigali.</p>
            </div>
            <figure class="lp-wrap lp-hero__shot">
                <img src="{{ asset('landing/floor.webp') }}" width="1560" height="1050" fetchpriority="high" alt="The Umucyo Bar floor screen: each table with its waiter, the time it opened and the amount due.">
                <figcaption>The real floor screen, with sample data</figcaption>
            </figure>
        </section>

        <section class="lp-know" aria-labelledby="know">
            <div class="lp-wrap">
                <h2 id="know" class="ub-visually-hidden">What every bar owner knows</h2>
                <p>The cash is short, and nobody knows since when.</p>
                <p>A crate left the store, and no one wrote it down.</p>
                <p>A regular owes you money. The notebook says otherwise.</p>
            </div>
        </section>

        <section class="lp-night lp-dark" id="night" aria-labelledby="night-title" data-lp-night data-step="0">
            <div class="lp-wrap">
                <h2 id="night-title">One night with Umucyo Bar</h2>
                <div class="lp-night__grid">
                    <ol class="lp-steps">
                        @foreach ($night as $i => [$time, $title, $text, $shot, $w, $h, $alt])
                            <li class="lp-step" data-lp-step="{{ $i }}">
                                <p class="lp-step__time">{{ $time }}</p>
                                <h3>{{ $title }}</h3>
                                <p>{{ $text }}</p>
                                <img class="lp-step__shot {{ ['order' => 'lp-phone', 'tab' => 'lp-step__shot--right', 'count' => 'lp-step__shot--center'][$shot] ?? '' }}" src="{{ asset('landing/'.$shot.'.webp') }}" width="{{ $w }}" height="{{ $h }}" loading="lazy" alt="{{ $alt }}">
                            </li>
                        @endforeach
                    </ol>
                    <div class="lp-stage" aria-hidden="true">
                        <div class="lp-stage__in">
                            @foreach ($night as $i => [, , , $shot, $w, $h])
                                <img class="{{ $shot === 'order' ? 'lp-phone' : '' }} {{ $i === 0 ? 'is-on' : '' }}" src="{{ asset('landing/'.$shot.'.webp') }}" width="{{ $w }}" height="{{ $h }}" loading="lazy" alt="">
                            @endforeach
                        </div>
                        <p>Real screens, sample data</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="lp-count" id="count" aria-labelledby="count-title">
            <div class="lp-wrap lp-two">
                <div>
                    <h2 id="count-title">Does the cash add up?</h2>
                    <p class="lp-lead">Try it. This is the last minute of your night. Type what you counted in the drawer.</p>
                </div>
                <form class="lp-till" data-lp-count data-expected="365500" novalidate>
                    <dl>
                        <div><dt>Opening cash</dt><dd>50,000</dd></div>
                        <div><dt>Cash sales</dt><dd>+ 312,500</dd></div>
                        <div><dt>A regular paid a debt</dt><dd>+ 15,000</dd></div>
                        <div><dt>Ice and charcoal</dt><dd>− 12,000</dd></div>
                        <div class="lp-till__sum"><dt>Should be in the drawer</dt><dd>365,500 RWF</dd></div>
                    </dl>
                    <label for="lp-counted">You counted</label>
                    <div class="lp-till__input"><input id="lp-counted" name="counted" inputmode="numeric" autocomplete="off" maxlength="11"><span>RWF</span></div>
                    <p class="lp-till__answer" role="status" data-lp-answer>Type an amount to see the difference.</p>
                </form>
            </div>
        </section>

        <section class="lp-stock" id="stock" aria-labelledby="stock-title">
            <div class="lp-wrap">
                <h2 id="stock-title">Buy in crates. Sell in bottles. Lose nothing in between.</h2>
                <figure>
                    <img src="{{ asset('landing/stock.webp') }}" width="1560" height="1050" loading="lazy" alt="The stock list: bottles in stock, the minimum, crate size and average cost, with one product marked low.">
                    <figcaption>The real stock screen, with sample data</figcaption>
                </figure>
                <dl class="lp-three">
                    <div><dt>The count stays right</dt><dd>A crate of 24 comes in, one bottle goes out. The app does the arithmetic.</dd></div>
                    <div><dt>Nothing leaves quietly</dt><dd>Every movement has a name, a time and a reason, breakages included.</dd></div>
                    <div><dt>Order before you run out</dt><dd>You set the minimum. Low stock is marked on your home screen.</dd></div>
                </dl>
            </div>
        </section>

        <section class="lp-who" aria-labelledby="who-title">
            <div class="lp-wrap lp-two">
                <div>
                    <h2 id="who-title">Everyone sees their job. You see everything.</h2>
                    @if (is_file(public_path('landing/photo-team.webp')))
                        <img class="lp-photo" src="{{ asset('landing/photo-team.webp') }}" loading="lazy" alt="The team of a bar in Rwanda at work">
                    @elseif (app()->isLocal())
                        <p class="lp-photo lp-photo--todo">Space for a photo: your bar team at work, in the evening (public/landing/photo-team.webp). Not shown once the site is online.</p>
                    @endif
                </div>
                <dl class="lp-list">
                    <div><dt>Waiter</dt><dd>Their own tables and orders</dd></div>
                    <div><dt>Cashier</dt><dd>The till, the tables and the bills</dd></div>
                    <div><dt>Stock manager</dt><dd>Products, deliveries and stock</dd></div>
                    <div><dt>Manager</dt><dd>The day: floor, stock, cash and reports</dd></div>
                    <div><dt>Owner</dt><dd>All of it, plus staff and the full history of who did what</dd></div>
                </dl>
            </div>
        </section>

        <section class="lp-price" id="pricing" aria-labelledby="price-title">
            <div class="lp-wrap">
                <h2 id="price-title">One price. Every feature.</h2>
                <div class="lp-plans">
                    @foreach (config('landing.plans') as $code => $plan)
                        <article class="lp-plan {{ $code === 'bar' ? 'lp-plan--main' : '' }}">
                            <h3>{{ $plan['name'] }}</h3>
                            <p class="lp-plan__for">{{ $plan['for'] }}</p>
                            <p class="lp-plan__price"><strong>{{ $plan['month'] ? number_format($plan['month']) : 'Free' }}</strong> {{ $plan['month'] ? 'RWF a month' : 'for '.$days.' days' }}</p>
                            <p class="lp-plan__year">{{ $plan['year'] ? 'or '.number_format($plan['year']).' RWF a year: two months free' : 'No payment details needed' }}</p>
                            <p class="lp-plan__people">Up to {{ $plan['people'] }} people</p>
                        </article>
                    @endforeach
                </div>
                <p class="lp-price__note">Set-up and training, if you want it: 50,000 RWF, once. Prices do not include VAT.</p>
                <div class="lp-cta">
                    @if ($register)<a class="lp-btn" href="{{ $register }}">Start free trial</a>@endif
                    @if ($demo)<a class="lp-btn {{ $register ? 'lp-btn--line' : '' }}" href="{{ $demo }}">Book a demo</a>@endif
                </div>
            </div>
        </section>

        <section class="lp-faq" id="questions" aria-labelledby="faq-title">
            <div class="lp-wrap lp-two">
                <h2 id="faq-title">Straight answers</h2>
                <div>
                    @foreach ($faq as [$question, $answer])
                        <details><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="lp-last lp-dark" id="contact" aria-labelledby="last-title">
            <div class="lp-wrap">
                <h2 id="last-title">Tonight, count the cash once.</h2>
                <div class="lp-cta">
                    @if ($register)<a class="lp-btn" href="{{ $register }}">Start free trial</a>@endif
                    @if ($demo && $demo !== '#contact')<a class="lp-btn {{ $register ? 'lp-btn--quiet' : '' }}" href="{{ $demo }}">Book a demo</a>@endif
                </div>
                @if ($demo === '#contact' && app()->isLocal())
                    <p class="lp-todo">To add before publishing: the WhatsApp number or e-mail for demos.</p>
                @endif
            </div>
        </section>
    </main>

    <footer class="lp-foot lp-dark">
        <div class="lp-wrap">
            <x-ui.logo />
            <nav aria-label="Footer">
                <a href="#night">How it works</a><a href="#pricing">Pricing</a><a href="#questions">Questions</a><a href="{{ route('login') }}">Sign in</a>
            </nav>
            <p>Made in Rwanda. <span lang="rw">Umucyo</span> means light.</p>
        </div>
    </footer>
</x-layouts.base>
