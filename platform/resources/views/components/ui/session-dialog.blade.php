@props(['login' => null])
{{-- Opened by app.js when any API call answers 401/419. Signing in again returns to this page.
     $login: a fixed sign-in page (the platform console's own), kept as is (no return path). --}}
<dialog id="ub-session-dialog" class="ub-modal ub-modal--sm" role="alertdialog" aria-labelledby="ub-session-title" aria-describedby="ub-session-desc">
    <div class="ub-modal__header"><h2 id="ub-session-title" class="ub-card__title">Your session has ended</h2></div>
    <div class="ub-modal__body"><p id="ub-session-desc">For your security you were signed out. Sign in again to continue; unsaved changes on this page are lost.@unless ($login) Sales saved on this device are kept.@endunless</p></div>
    <div class="ub-modal__footer">
        <x-ui.button variant="primary" href="{{ $login ?? route('login') }}" data-ub-session-login :data-ub-session-fixed="$login ? '1' : null" autofocus>Sign in again</x-ui.button>
    </div>
</dialog>
