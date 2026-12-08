{{--
    F4a new product and product page (legacy products/form, plus the unit-conversion part of
    settings/index for managers, D-079). The product is read with GET products/{id} and saved with
    POST products or PUT products/{id}; selling units travel in `units[]` as the API defines them
    (existing rows by id, `remove` to delete one, rows without id are new). Activate and deactivate
    use POST products/{id}/toggle. Conversion changes with a reason (PUT product-units/{id}/conversion)
    and their history (GET product-units/history) are for settings.manage (manager) only.
--}}
@php
    $title = $product ? $product->name : 'New product';
@endphp
<x-layouts.app :title="$title">
    <x-slot:head>@vite('resources/js/pages/products.js')</x-slot:head>

    <div class="ub-stack" data-ub-product="{{ $product?->id ?? '' }}" data-can-convert="{{ auth()->user()->can('settings.manage') ? '1' : '0' }}">
        <x-ui.breadcrumbs :items="['Products' => route('web.products.index'), $title => null]" />
        <x-ui.page-header :title="$title" :description="$product ? 'Edit the details, prices and selling units. Stock changes go through Inventory and Purchases.' : 'Add a product with its prices and the units it is sold in.'">
            @if ($product)
                <x-slot:actions>
                    <span class="ub-badge ub-badge--neutral" data-product-status></span>
                    <x-ui.button icon="ban" data-ub-open="product-toggle" data-product-toggle-open>Deactivate</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.page-header>

        @if ($product)
            <x-ui.error-state title="The product could not be loaded" text="Check the connection, then try again." data-product-error hidden>
                <x-slot:actions><x-ui.button icon="refresh-cw" data-product-retry>Try again</x-ui.button></x-slot:actions>
            </x-ui.error-state>
        @endif

        <form class="ub-stack" data-product-form novalidate @if ($product) aria-busy="true" @endif>
            <x-ui.form-alert />

            <x-ui.card title="Details">
                <div class="ub-form-grid ub-form-grid--2">
                    <x-ui.input name="name" id="product-name" label="Name" :required="true" maxlength="120" />
                    <x-ui.select name="category_id" id="product-category" label="Category" :required="true" placeholder="Choose a category" data-product-categories />
                    <x-ui.input name="brand" id="product-brand" label="Brand" maxlength="80" />
                    <x-ui.input name="barcode" id="product-barcode" label="Barcode" maxlength="50" hint="Scanned at the point of sale." />
                    <x-ui.select name="base_unit" id="product-base-unit" label="Base unit" :options="['bottle' => 'Bottle', 'can' => 'Can']" :required="true"
                        hint="The smallest unit; stock is counted in it." />
                    <x-ui.select name="status" id="product-status" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive']" />
                </div>
            </x-ui.card>

            <x-ui.card title="Prices and stock">
                <div class="ub-form-grid ub-form-grid--2">
                    <x-ui.money-input name="purchase_price" id="product-purchase" label="Purchase price" :required="true" hint="Per base unit." />
                    <x-ui.money-input name="selling_price" id="product-selling" label="Selling price" :required="true" hint="Per base unit." />
                    <x-ui.input type="number" name="min_stock" id="product-min" label="Minimum stock" :required="true" min="0" step="1" inputmode="numeric" value="0"
                        hint="Below or at this level the product shows as low stock." />
                    <x-ui.input type="date" name="expiry_date" id="product-expiry" label="Expiry date" />
                </div>
                @if ($product)
                    <dl class="ub-dash__more ub-product__stock">
                        <div><dt>In stock</dt><dd class="ub-num" data-product-stock></dd></div>
                        <div><dt>Average cost</dt><dd class="ub-num" data-product-avg></dd><dd class="ub-muted ub-dash__note">Weighted average of confirmed purchases; “–” until the first one</dd></div>
                        <div><dt>Product code</dt><dd class="ub-num" data-product-code></dd></div>
                    </dl>
                @endif
            </x-ui.card>

            <x-ui.card title="Selling units" description="Packs and crates sold besides the base unit. Without a price, the price is the base selling price × units.">
                <div class="ub-stack ub-stack--sm">
                    <p class="ub-unit-base">Base unit: <strong data-product-base-text>bottle</strong>, 1 per unit, at the selling price.</p>
                    <ul class="ub-unit-rows" data-product-units aria-label="Extra selling units"></ul>
                    <p class="ub-field__error" id="product-units-error" data-product-units-error data-static hidden></p>
                    <div><x-ui.button size="sm" icon="plus" data-product-unit-add>Add a selling unit</x-ui.button></div>
                </div>
            </x-ui.card>

            <div class="ub-form-actions ub-form-actions--page">
                <x-ui.button href="{{ route('web.products.index') }}">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check" data-product-save>{{ $product ? 'Save changes' : 'Create product' }}</x-ui.button>
            </div>
        </form>

        @if ($product)
            @can('settings.manage')
                <x-ui.card title="Conversion and price history" description="A change made here is recorded with its reason. Changes saved in the form above are not recorded here." data-product-history-card>
                    <x-slot:actions><x-ui.button size="sm" icon="pencil" data-ub-open="product-conversion">Change a conversion</x-ui.button></x-slot:actions>
                    <ul class="ub-dash__list" data-product-history></ul>
                    <p class="ub-muted ub-dash__empty" data-product-history-empty hidden>No recorded changes for this product.</p>
                </x-ui.card>
            @endcan
        @endif
    </div>

    <template id="product-unit-row">
        <li class="ub-unit-row">
            <div class="ub-field">
                <label class="ub-field__label" data-label="name">Unit</label>
                <select class="ub-select" data-unit="name">
                    @foreach (['crate' => 'Crate', 'pack' => 'Pack', 'bottle' => 'Bottle', 'can' => 'Can'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="ub-field">
                <label class="ub-field__label" data-label="factor">Base units in it</label>
                <input type="number" class="ub-input" min="2" max="1000" step="1" inputmode="numeric" data-unit="factor">
            </div>
            <div class="ub-field">
                <label class="ub-field__label" data-label="price">Price (RWF)</label>
                <input type="text" class="ub-input ub-num" inputmode="decimal" autocomplete="off" data-unit="price">
            </div>
            <div class="ub-unit-row__remove">
                <x-ui.button size="sm" variant="tertiary" icon="trash-2" data-unit-remove>Remove</x-ui.button>
            </div>
        </li>
    </template>
    <template id="product-history-item">
        <li class="ub-dash__item">
            <span class="ub-dash__item-main"><span data-field="what"></span><span class="ub-muted ub-dash__note" data-field="sub"></span></span>
            <span class="ub-num ub-dash__item-value" data-field="value"></span>
        </li>
    </template>

    @if ($product)
        <x-ui.modal id="product-toggle" title="Deactivate product" size="sm" data-product-toggle-dialog>
            <form class="ub-stack" data-ub-api="POST products/{{ $product->id }}/toggle" data-ub-success="event" data-product-toggle-form novalidate>
                <x-ui.form-alert />
                <p data-product-toggle-text></p>
                <div class="ub-form-actions">
                    <x-ui.button data-ub-close>Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" data-product-toggle-submit>Deactivate</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
        @can('settings.manage')
            <x-ui.modal id="product-conversion" title="Change a conversion" description="The change and its reason are kept in the history." size="sm">
                <form class="ub-stack" data-product-conversion-form novalidate>
                    <x-ui.form-alert />
                    <x-ui.select name="unit" id="conversion-unit" label="Unit" :required="true" data-conversion-units />
                    <x-ui.input type="number" name="factor" id="conversion-factor" label="Base units in it" :required="true" min="1" max="1000" step="1" inputmode="numeric"
                        hint="Always 1 for the base unit." />
                    <x-ui.money-input name="price" id="conversion-price" label="Selling price" :required="true" />
                    <x-ui.input name="reason" id="conversion-reason" label="Reason" maxlength="255" hint="For example: supplier changed the crate size." />
                    <div class="ub-form-actions">
                        <x-ui.button data-ub-close>Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary" icon="check">Save change</x-ui.button>
                    </div>
                </form>
            </x-ui.modal>
        @endcan
    @endif
</x-layouts.app>
