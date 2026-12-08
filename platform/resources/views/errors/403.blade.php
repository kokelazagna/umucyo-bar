@php($text = trim((string) ($message ?? '')) !== '' && ! str_contains((string) ($message ?? ''), 'This action is unauthorized') ? $message : 'Your role does not include this page. Ask the owner of your organization if you need it.')
<x-layouts.error title="You don’t have access to this page">
    <x-errors.state :code="403" title="You don’t have access to this page" :text="$text" icon="shield-x" action="home" />
</x-layouts.error>
