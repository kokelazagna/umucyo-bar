{{-- Supplier fields (SupplierRequest): shared by the new-supplier dialog and the supplier page. --}}
<div class="ub-form-grid ub-form-grid--2">
    <x-ui.input name="name" :id="$prefix.'-supplier-name'" label="Contact name" :required="true" maxlength="120" />
    <x-ui.input name="business_name" :id="$prefix.'-supplier-business'" label="Business name" maxlength="150" />
    <x-ui.input type="tel" name="phone" :id="$prefix.'-supplier-phone'" label="Phone" maxlength="20" hint="Digits, +, spaces; 7 to 20 characters." />
    <x-ui.input type="email" name="email" :id="$prefix.'-supplier-email'" label="E-mail" maxlength="120" />
</div>
<x-ui.input name="address" :id="$prefix.'-supplier-address'" label="Address" maxlength="255" />
