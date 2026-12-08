{{--
    Customer fields (CustomerRequest), shared by the new-customer dialog and the customer page. The credit
    limit and the status are only rendered for roles with customers.credit (manager); the server ignores
    them for everyone else.
--}}
<div class="ub-form-grid ub-form-grid--2">
    <x-ui.input name="full_name" :id="$prefix.'-customer-name'" label="Full name" :required="true" maxlength="120" />
    <x-ui.input type="tel" name="phone" :id="$prefix.'-customer-phone'" label="Phone" maxlength="20" hint="Digits, +, spaces; 7 to 20 characters." />
</div>
<x-ui.input name="address" :id="$prefix.'-customer-address'" label="Address" maxlength="255" />
@can('customers.credit')
    <div class="ub-form-grid ub-form-grid--2">
        <x-ui.money-input name="credit_limit" :id="$prefix.'-customer-limit'" label="Credit limit" hint="The most this customer may owe. 0 means no credit." />
        @if ($status ?? false)
            <x-ui.select name="status" :id="$prefix.'-customer-status'" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive', 'blocked' => 'Blocked']" />
        @endif
    </div>
@endcan
