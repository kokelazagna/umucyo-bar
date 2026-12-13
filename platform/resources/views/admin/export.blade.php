{{--
    F6 data export (legacy backup/index; B11 P-053): one ZIP with a README and one CSV per table,
    holding only this organization's rows. The download goes straight to GET organization/export,
    which builds the file, records the export in the audit log and sends it. The file is fetched with the
    session (lib/download.js), so a refusal is a message, never a saved JSON error. Passwords are never
    included. The list of files is the export's own table list, not a copy.
--}}
<x-layouts.app title="Data export">
    <x-slot:head>@vite('resources/js/pages/admin.js')</x-slot:head>

    <x-ui.page-header title="Data export" description="A copy of this organization's data that you can keep for yourself, in a format any spreadsheet opens." />

    <div class="ub-stack" data-ub-admin="export">
        <x-ui.card title="Download your data">
            <div class="ub-stack">
                <p>One <strong>.zip</strong> file with a short README and one <strong>CSV</strong> file per table, ready for Excel. It contains only this organization's records. Passwords and sign-in tokens are never included.</p>
                <div class="ub-row">
                    <x-ui.button variant="primary" icon="download" data-export-download="{{ route('organization.export') }}">Download export (.zip)</x-ui.button>
                </div>
                <p class="ub-muted ub-dash__note">The file is built when you ask for it, so a busy year can take a moment. Each download is written to the audit log. Keep export files private: they contain customer and financial records.</p>
            </div>
        </x-ui.card>

        <x-ui.card title="What the file contains" description="One CSV per table, with the organization's rows only.">
            <ul class="ub-admin__files" aria-label="Files in the export">
                @foreach ($tables as $table)
                    <li><code>{{ $table }}.csv</code></li>
                @endforeach
                <li><code>README.txt</code></li>
            </ul>
        </x-ui.card>

        <x-ui.card title="Full backup and restore" description="Not part of this page.">
            <p>Whole-database backups and restores are platform operations. Contact the platform administrator; restores are never done from an organization account.</p>
        </x-ui.card>
    </div>
</x-layouts.app>
