{{--
    F4c cash dialogs, shared by the cash page and a session page (resources/js/pages/cash.js). No client_id
    on these endpoints (F4-1): the button is locked while saving and a lost answer reloads the session.
      Deposit      POST cash/sessions/{id}/deposits {amount, description}     cash.deposit_withdraw (manager)
      Withdrawal   POST cash/sessions/{id}/withdrawals {amount, description}  reason 3–255, refused beyond the drawer
      Close        POST cash/sessions/{id}/close {counted, notes}            a difference needs a note (server)
--}}
@can('cash.deposit_withdraw')
    <x-ui.modal id="cash-deposit" title="Add cash to the drawer" description="A deposit is cash put into the drawer that is not a sale, for example change brought from the bank." size="sm">
        <form class="ub-stack" data-cash-action="deposits" novalidate>
            <x-ui.form-alert />
            <x-ui.money-input name="amount" id="deposit-amount" label="Amount" :required="true" />
            <x-ui.input name="description" id="deposit-description" label="Description" maxlength="255" hint="Optional. Example: change from the bank." />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Back</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="plus">Add to drawer</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="cash-withdrawal" title="Take cash from the drawer" description="A withdrawal is cash taken out by the owner or a manager, for example to bank it." size="sm">
        <form class="ub-stack" data-cash-action="withdrawals" novalidate>
            <x-ui.form-alert />
            <p class="ub-cash-note" data-cash-drawer-note aria-live="polite"></p>
            <x-ui.money-input name="amount" id="withdrawal-amount" label="Amount" :required="true" />
            <x-ui.textarea name="description" id="withdrawal-description" label="Reason" :required="true" :rows="2" hint="3 to 255 characters. Example: banked at BK." />
            <div class="ub-form-actions">
                <x-ui.button data-ub-close>Back</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="minus">Take from drawer</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endcan

<x-ui.modal id="cash-close" title="Close cash session" description="Count every note and coin in the drawer, then enter the total." size="sm">
    <form class="ub-stack" data-cash-action="close" novalidate>
        <x-ui.form-alert />
        {{-- F7b (proposal §5.3): this device only; another till cannot be seen from here. --}}
        <x-ui.alert variant="warning" title="Some work is not sent yet" :live="true" data-cash-waiting hidden>
            <span data-cash-waiting-text></span>
        </x-ui.alert>
        <x-ui.money-input name="counted" id="close-counted" label="Cash counted" :required="true" hint="The cash in the drawer now." />
        <div class="ub-cash-check" data-cash-check aria-live="polite">
            <dl class="ub-cash-check__rows">
                <div><dt>Expected in the drawer</dt><dd class="ub-num" data-cash-check="expected">–</dd></div>
                <div><dt>Counted</dt><dd class="ub-num" data-cash-check="counted">–</dd></div>
                <div class="ub-cash-check__diff"><dt data-cash-check="label">Difference</dt><dd class="ub-num" data-cash-check="difference">–</dd></div>
            </dl>
            <p class="ub-cash-check__note" data-cash-check="note">Enter the counted cash to compare it with the expected amount.</p>
        </div>
        <x-ui.textarea name="notes" id="close-notes" label="Note" :rows="2" hint="Required when the count differs from the expected cash. Maximum 255 characters." />
        <p class="ub-muted ub-cash-check__fine">Preview only: the server computes the expected cash again when the session is closed. Closing cannot be undone.</p>
        <div class="ub-form-actions">
            <x-ui.button data-ub-close>Back</x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="lock-keyhole">Close session</x-ui.button>
        </div>
    </form>
</x-ui.modal>
