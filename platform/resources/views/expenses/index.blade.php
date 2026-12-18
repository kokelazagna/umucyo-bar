{{--
    F4c expenses (legacy expenses/index + expenses/create). Rows from GET expenses (category, from, to;
    newest expense date first) with the server's `page_total`. A new expense is recorded in a dialog
    (POST expenses): a cash expense is paid from the open cash session (CashLedger), the others are not.
    Categories from GET expense-categories; "Other" types a new name, which the server adds with the
    expense (ExpenseInput). No client_id (F4-1): locked while saving, a lost answer reloads the list.
--}}
<x-layouts.app title="Expenses">
    <x-slot:head>@vite('resources/js/pages/expenses.js')</x-slot:head>

    <x-ui.page-header title="Expenses" description="Running costs of the bar: rent, power, salaries, repairs and the rest.">
        <x-slot:actions><x-ui.button variant="primary" icon="plus" data-ub-open="expense-new" data-expense-new>New expense</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="ub-stack" data-ub-expenses data-ub-offline-ready="Expenses" data-can-cash="{{ Gate::allows('cash.operate') ? '1' : '0' }}">
        <x-ui.alert variant="warning" title="You are offline" :live="true" data-expense-offline hidden>
            You can still record expenses paid with cash or Mobile Money. They are saved on this device and sent when the connection is back. The list below needs the connection.
        </x-ui.alert>
        <form class="ub-filter-bar ub-filter-bar--form" data-list-form aria-label="Filter expenses">
            <x-ui.select name="category" id="expenses-category" label="Category" :options="['' => 'All categories']" data-expense-categories />
            <x-ui.input type="date" name="from" id="expenses-from" label="From" />
            <x-ui.input type="date" name="to" id="expenses-to" label="To" />
            <div class="ub-filter-bar__actions">
                @include('partials.list-size', ['id' => 'expenses'])
                <x-ui.button type="reset" variant="tertiary">Reset</x-ui.button>
            </div>
        </form>

        <x-ui.card :flush="true">
            <x-ui.table caption="Expenses" :caption-hidden="true" :list-body="true" class="ub-table--dense">
                <x-slot:head>
                    <x-ui.th>Date</x-ui.th>
                    <x-ui.th>Expense</x-ui.th>
                    <x-ui.th class="ub-hide-narrow">Category</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Paid with</x-ui.th>
                    <x-ui.th class="ub-hide-medium">Recorded by</x-ui.th>
                    <x-ui.th :numeric="true">Amount</x-ui.th>
                </x-slot:head>
                <tr><td colspan="6"><x-ui.skeleton :lines="3" label="Loading expenses" /></td></tr>
            </x-ui.table>
            <p class="ub-list-total" data-expenses-total hidden><span>Total of the expenses shown</span><strong class="ub-num" data-expenses-total-value></strong></p>
            @include('partials.list-states', ['empty' => ['No expenses found', 'Record one with “New expense”, or change the filters.'], 'error' => 'Expenses'])
            @include('partials.list-pager', ['label' => 'Expenses pages'])
        </x-ui.card>
    </div>

    <template id="expense-row">
        <tr>
            <td class="ub-num ub-nowrap" data-field="date"></td>
            <td class="ub-cell-main"><span data-field="description"></span><span class="ub-muted ub-cell-sub" data-field="sub"></span></td>
            <td class="ub-hide-narrow" data-field="category"></td>
            <td class="ub-hide-medium" data-field="method"></td>
            <td class="ub-hide-medium" data-field="by"></td>
            <td class="ub-num ub-nowrap" data-field="amount"></td>
        </tr>
    </template>

    <x-ui.modal id="expense-new" title="New expense" size="md">
        <form class="ub-stack" data-expense-form novalidate>
            <x-ui.form-alert />
            <div class="ub-form-grid ub-form-grid--2">
                <x-ui.select name="category_id" id="expense-category" label="Category" :required="true" :options="['' => 'Choose a category']" data-expense-category-select />
                <x-ui.input type="date" name="expense_date" id="expense-date" label="Date" :required="true" />
            </div>
            <div data-expense-other hidden>
                <x-ui.input name="category_other" id="expense-category-other" label="New category name" maxlength="80" hint="2 to 80 characters. It is added to the categories with this expense." />
            </div>
            <x-ui.input name="description" id="expense-description" label="Description" :required="true" maxlength="255" hint="3 to 255 characters. Example: electricity, November." />
            <div class="ub-form-grid ub-form-grid--2">
                <x-ui.money-input name="amount" id="expense-amount" label="Amount" :required="true" />
                <x-ui.select name="payment_method" id="expense-method" label="Paid with" :options="['cash' => 'Cash', 'mobile_money' => 'Mobile Money', 'bank' => 'Bank', 'card' => 'Card']" />
            </div>
            <p class="ub-cash-note" data-cash-note aria-live="polite"></p>
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="check">Record expense</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</x-layouts.app>
