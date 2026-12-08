{{--
    F4a categories (legacy categories/index). Rows from GET categories (status filter, newest first,
    with the number of products). Add and edit in one dialog (POST categories, PUT categories/{id});
    categories are deactivated, never deleted (POST categories/{id}/toggle).
--}}
<x-layouts.app title="Categories">
    <x-slot:head>@vite('resources/js/pages/products.js')</x-slot:head>

    <div class="ub-stack" data-ub-categories>
        <x-ui.breadcrumbs :items="['Products' => route('web.products.index'), 'Categories' => null]" />
        <x-ui.page-header title="Categories" description="Groups of products, used on the point of sale and in reports. A category is deactivated, never deleted.">
            <x-slot:actions><x-ui.button variant="primary" icon="plus" data-category-new>New category</x-ui.button></x-slot:actions>
        </x-ui.page-header>

        <form class="ub-filter-bar ub-filter-bar--form" data-list-form role="search" aria-label="Filter categories">
            <div class="ub-field ub-filter-bar__search">
                <label for="categories-q" class="ub-field__label">Search</label>
                <input type="search" id="categories-q" name="q" class="ub-input" autocomplete="off" placeholder="Name or description">
            </div>
            <x-ui.select name="status" id="categories-status" label="Status" :options="['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive']" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'categories'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        @include('partials.list-bulk', ['noun' => ['category', 'categories']])
        <x-ui.card :flush="true">
            <x-ui.table caption="Categories" :caption-hidden="true" :list-body="true">
                <x-slot:head>
                    <x-ui.th class="ub-table__select"><label class="ub-check"><input type="checkbox" data-list-select-all aria-label="Select all categories on this page" disabled></label></x-ui.th>
                    <x-ui.th>Category</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Description</x-ui.th>
                    <x-ui.th :numeric="true">Products</x-ui.th>
                    <x-ui.th>Status</x-ui.th>
                    <x-ui.th class="ub-table__actions">Actions</x-ui.th>
                </x-slot:head>
                <tr><td colspan="6"><x-ui.skeleton :lines="3" label="Loading categories" /></td></tr>
            </x-ui.table>
            @include('partials.list-states', ['empty' => ['No categories found', 'Add the first category with “New category”.'], 'error' => 'Categories'])
            @include('partials.list-pager', ['label' => 'Categories pages'])
        </x-ui.card>
    </div>

    <template id="categories-row">
        <tr>
            <td data-field="name"></td>
            <td class="ub-hide-narrow ub-muted" data-field="description"></td>
            <td class="ub-num" data-field="count"></td>
            <td data-slot="status"></td>
            <td class="ub-table__actions">
                <div class="ub-row-actions">
                    <x-ui.button size="sm" variant="tertiary" icon="eye" label="View products" href="#" class="ub-row-action" data-row-view />
                    <x-ui.button size="sm" variant="tertiary" icon="pencil" label="Edit" class="ub-row-action" data-category-edit />
                    <x-ui.button size="sm" variant="tertiary" icon="ban" label="Deactivate" class="ub-row-action" data-category-toggle />
                </div>
            </td>
        </tr>
    </template>

    <x-ui.modal id="category-dialog" title="New category" size="sm" data-category-dialog>
        <form class="ub-stack" data-ub-api="POST categories" data-ub-success="event" data-category-form novalidate>
            <x-ui.form-alert />
            <x-ui.input name="name" id="category-name" label="Name" :required="true" maxlength="80" />
            <x-ui.textarea name="description" id="category-description" label="Description" :rows="3" />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Save</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
    <x-ui.modal id="category-toggle" title="Deactivate category" size="sm">
        <form class="ub-stack" data-ub-api="POST categories/0/toggle" data-ub-success="event" data-category-toggle-form novalidate>
            <x-ui.form-alert />
            <p data-category-toggle-text></p>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" data-category-toggle-submit>Deactivate</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
