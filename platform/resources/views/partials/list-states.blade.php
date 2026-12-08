{{--
    Empty and error states of a list page (resources/js/lib/list-page.js). Inside the list's card,
    after the table. $empty = [title, text]; $error = what could not be loaded.
--}}
<x-ui.empty-state :title="$empty[0]" :text="$empty[1]" variant="no-results" data-list-empty hidden />
<x-ui.error-state :title="$error.' could not be loaded'" text="Check the connection, then try again." data-list-error hidden>
    <x-slot:actions><x-ui.button icon="refresh-cw" data-list-retry>Try again</x-ui.button></x-slot:actions>
</x-ui.error-state>
