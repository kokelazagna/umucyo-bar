<x-layouts.error title="Too many requests">
    <x-errors.state :code="429" title="Too many requests" text="Wait a moment, then try again." icon="triangle-alert" action="retry" />
</x-layouts.error>
