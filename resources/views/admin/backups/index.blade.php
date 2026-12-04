<x-app-layout>
<div class="max-w-7xl mx-auto px-0 sm:px-6 lg:px-8 py-8">
    <div class="mb-6 flex items-center justify-between">
        <div>
            <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center text-sm font-medium text-sky-700 hover:text-sky-900 mb-3">
                ← Back to Dashboard
            </a>
            <h1 class="text-3xl font-bold text-gray-900">Backup & Restore</h1>
            <p class="text-gray-600 mt-1">Create manual backups, restore from a prior archive, and configure automatic backup scheduling.</p>
        </div>
    </div>

    <div class="mb-6 rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm text-sky-950">
        <p class="font-semibold">Keep an off-server copy</p>
        <p class="mt-1">Download backups regularly and copy them to an external drive stored separately from this server. Backups remain local until you download them.</p>
    </div>

    @unless($archiveTrackingAvailable)
        <div class="mb-4 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
            Backup download tracking is not installed yet. Run <code>php artisan migrate --force</code> to enable per-archive download dates and backup status reporting.
        </div>
    @endunless

    @if($schedulerVisible)
        <div class="mb-4 flex flex-col justify-between gap-2 rounded-lg border px-4 py-3 text-sm shadow-sm sm:flex-row sm:items-center {{ $schedulerHealthy ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-300 bg-amber-50 text-amber-950' }}" role="status">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-2.5 w-2.5 shrink-0 rounded-full {{ $schedulerHealthy ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
                <span class="font-semibold">{{ $schedulerHealthy ? 'Automatic backup is on. It runs whenever the system is in use.' : 'Automatic backup has not run recently. Open the system or ask your IT staff to check.' }}</span>
            </div>
            <span class="shrink-0 text-xs">Last check: {{ $schedulerLastRunAt ? $schedulerLastRunAt->timezone(config('app.timezone'))->format('M j, Y g:i A') : 'No check recorded' }}</span>
        </div>
    @endif

    @if($backupWarning || session('backup_due_after_schedule'))
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-4 text-sm text-amber-950" role="alert">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="text-base font-bold">Your backup is due. Back up now?</p>
                    @unless(session('backup_due_after_schedule'))
                        <p class="mt-1">No successful backup has completed within the selected <strong>{{ str_replace('_', ' ', $backupSetting->frequency) }}</strong> frequency.</p>
                    @endunless
                    @if($nextDueAt)
                        <p class="mt-1 text-xs">Next backup due: <strong>{{ $nextDueAt->timezone(config('app.timezone'))->format('F j, Y g:i A') }}</strong></p>
                    @endif
                </div>
                <form action="{{ route('admin.backups.store') }}" method="POST" data-swal-loading data-swal-loading-title="Creating database backup" data-swal-loading-message="The backup is being created and verified.">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-500">Back up now</button>
                </form>
            </div>
        </div>
    @endif

    <div class="mb-6 rounded-lg border border-gray-200 bg-white p-4 text-sm">
        <p><strong>Last successful backup:</strong>
            {{ $lastSuccessfulAt ? $lastSuccessfulAt->timezone(config('app.timezone'))->format('F j, Y g:i A') : 'None recorded' }}
        </p>
        @if($nextDueAt)
            <p class="mt-2"><strong>Next backup due:</strong> {{ $nextDueAt->timezone(config('app.timezone'))->format('F j, Y g:i A') }}</p>
        @endif
        @if($backupSetting->last_error)
            <p class="mt-2 text-red-700"><strong>Last backup error:</strong> {{ $backupSetting->last_error }}</p>
        @endif
    </div>

    @if($errors->any())
        <div class="mb-4 flex items-start gap-3 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
            <ul class="flex-1 list-disc space-y-1 pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" onclick="this.parentElement.remove()" class="-mr-2 -mt-2 inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-red-700 hover:bg-red-100" aria-label="Dismiss validation errors">&times;</button>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <h2 class="text-xl font-semibold text-gray-900 mb-4">Create Backup</h2>
            <form id="createBackupForm" action="{{ route('admin.backups.store') }}" method="POST" data-swal-loading data-swal-loading-title="Creating database backup" data-swal-loading-message="The backup is being created and verified.">
                @csrf
                <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-500">
                    <svg data-loading-spinner class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"></path></svg>
                    <span data-loading-label data-default-label="Create Manual Backup">Create Manual Backup</span>
                </button>
            </form>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <h2 class="text-xl font-semibold text-gray-900 mb-4">Automatic Schedule</h2>
            <form action="{{ route('admin.backups.schedule') }}" method="POST" data-swal-loading data-swal-loading-title="Saving backup schedule" data-swal-loading-message="Your backup schedule is being updated.">
                @csrf
                @method('PUT')

                <div class="space-y-4">
                    <div>
                        <label for="frequency" class="block text-sm font-medium text-gray-700">Backup Frequency</label>
                        <select id="frequency" name="frequency" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-amber-500 focus:ring-amber-500">
                            <option value="manual" {{ $backupSetting->frequency === 'manual' ? 'selected' : '' }}>Manual only</option>
                            <option value="monthly" {{ $backupSetting->frequency === 'monthly' ? 'selected' : '' }}>Monthly</option>
                            <option value="per_semester" {{ $backupSetting->frequency === 'per_semester' ? 'selected' : '' }}>Per semester</option>
                            <option value="per_school_year" {{ $backupSetting->frequency === 'per_school_year' ? 'selected' : '' }}>Per school year</option>
                        </select>
                    </div>

                    <div>
                        <label for="retention_count" class="block text-sm font-medium text-gray-700">Retention Count</label>
                        <input id="retention_count" type="number" min="1" max="100" value="{{ $backupSetting->retention_count }}" name="retention_count" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-amber-500 focus:ring-amber-500">
                    </div>

                    <button type="submit" class="inline-flex items-center justify-center rounded-md bg-slate-800 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-slate-700">
                        Save Schedule
                    </button>
                </div>
            </form>
        </div>
    </div>

    <section class="mt-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950" aria-labelledby="restore-guide-heading">
        <h2 id="restore-guide-heading" class="font-semibold">Restore procedure</h2>
        <ol class="mt-2 list-decimal space-y-1 pl-5">
            <li>Download the archive and keep a separate copy before replacing the current data.</li>
            <li>Select Restore beside the chosen archive, type <strong>RESTORE</strong>, then confirm. This replaces the database and uploaded public files.</li>
            <li>After restoration, verify the organizations, latest submissions, and uploaded documents before reopening access.</li>
        </ol>
        <p class="mt-2 text-xs text-amber-900">Restore requires a ZIP containing <code>database.sql</code> and <code>storage/public/</code>, and may take several minutes. A local pre-restore recovery archive is created automatically. Do not interrupt the operation.</p>
    </section>

    <section class="mt-6 rounded-xl border border-gray-200 bg-white p-4 sm:p-6" aria-labelledby="upload-restore-heading">
        <h2 id="upload-restore-heading" class="text-lg font-semibold text-gray-900">Restore from a ZIP file</h2>
        <p class="mt-1 text-sm text-gray-600">The configured application limit is {{ number_format($maxRestoreUploadMb) }} MB. PHP limits: upload_max_filesize {{ $phpUploadLimit }}, post_max_size {{ $phpPostLimit }}.</p>
        <button type="button" data-open-upload-restore class="mt-3 inline-flex min-h-11 items-center justify-center rounded-md bg-sky-700 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-800">Choose ZIP to restore</button>
    </section>

    <div class="mt-8 bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold text-gray-900">Available Backups</h2>
        </div>

        @if($backups->isEmpty())
            <div class="p-6 text-sm text-gray-600">No backup archives yet.</div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">File</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Created</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Size</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-600">Last Downloaded</th>
                            <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-600">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @foreach($backups as $backup)
                            <tr>
                                <td class="px-6 py-4 text-sm text-gray-900">{{ $backup['name'] }}</td>
                                <td class="px-6 py-4 text-sm text-gray-600">{{ $backup['created_at'] }}</td>
                                <td class="px-6 py-4 text-sm text-gray-600">{{ number_format($backup['size'] / 1024, 2) }} KB</td>
                                <td class="px-6 py-4 text-sm text-gray-600">
                                    @if(!$archiveTrackingAvailable)
                                        <span class="text-gray-500">Run migrations to enable tracking</span>
                                    @elseif($backup['last_downloaded_at'])
                                        {{ $backup['last_downloaded_at']->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                                    @else
                                        <span class="font-semibold text-amber-700">Never downloaded</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right text-sm font-medium">
                                    <div class="flex flex-wrap items-center justify-end gap-3">
                                    <a href="{{ route('admin.backups.download', ['filename' => $backup['name']]) }}" class="text-amber-700 hover:text-amber-900">Download</a>
                                    <button type="button" data-open-backup-restore data-filename="{{ $backup['name'] }}" data-date="{{ $backup['created_at'] }}" class="inline-flex min-h-11 items-center rounded px-2 text-sky-700 hover:bg-sky-50 hover:text-sky-900">Restore</button>
                                    <button type="button" data-open-delete-backup data-filename="{{ $backup['name'] }}" data-size="{{ number_format($backup['size'] / 1024, 2) }} KB" data-action="{{ route('admin.backups.destroy', ['filename' => $backup['name']]) }}" class="inline-flex min-h-11 items-center rounded px-2 text-red-600 hover:bg-red-50 hover:text-red-900">Delete</button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<form id="deleteBackupForm" action="" method="POST" class="hidden" data-confirm data-confirm-title="Delete Backup?" data-confirm-message="Are you sure you want to delete this backup? This action cannot be undone." data-confirm-label="Yes, Delete" data-confirm-variant="danger">
    @csrf
    @method('DELETE')
</form>

<div id="restoreConfirmModal" class="orgtrack-motion-dialog fixed inset-0 z-50 hidden bg-black/60 p-3 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="restore-modal-title">
    <div class="orgtrack-motion-dialog-panel absolute left-1/2 top-1/2 max-h-[95vh] w-[calc(100%-24px)] max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-xl bg-white p-4 shadow-2xl sm:p-6">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="restore-modal-title" class="text-lg font-bold text-gray-900">Restore backup</h2>
                <p class="mt-1 text-sm text-red-700">This will replace your current data with the selected backup.</p>
            </div>
            <button type="button" data-close-restore-modal class="min-h-11 min-w-11 rounded border text-gray-600" aria-label="Close restore dialog">&times;</button>
        </div>
        <div class="mt-4 space-y-1 text-sm text-gray-700">
            <p><strong>Selected backup:</strong> <span id="restoreBackupName" class="break-all">Select a ZIP file.</span></p>
            <p><strong>Backup date:</strong> <span id="restoreBackupDate">Not available</span></p>
        </div>
        <p class="mt-3 text-xs text-gray-600">A safety backup will be created before restoration.</p>
        <form id="restoreBackupForm" action="{{ route('admin.backups.restore') }}" method="POST" enctype="multipart/form-data" class="mt-4 space-y-4">
            @csrf
            <input id="restoreBackupFilename" type="hidden" name="backup_filename" value="">
            <input id="restoreConfirmation" type="hidden" name="confirmation" value="">
            <div>
                <label for="restoreBackupFile" class="block text-sm font-semibold text-gray-700">ZIP backup (optional when restoring a listed archive)</label>
                <input id="restoreBackupFile" type="file" name="backup_file" accept=".zip,application/zip" class="mt-1 block w-full rounded border border-gray-300 p-2 text-sm">
            </div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" data-close-restore-modal class="min-h-11 rounded border border-gray-300 bg-gray-100 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-200">Cancel</button>
                <button type="submit" data-restore-submit class="inline-flex min-h-11 items-center justify-center gap-2 rounded bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800">
                    <svg data-loading-spinner class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"></path></svg>
                    <span data-loading-label data-default-label="Restore backup">Restore backup</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const createBackupForm = document.getElementById('createBackupForm');
    createBackupForm?.addEventListener('submit', () => {
        const button = createBackupForm.querySelector('button[type="submit"]');
        if (!button) return;
        button.disabled = true;
        button.querySelector('[data-loading-label]').textContent = 'Creating backup…';
        button.querySelector('[data-loading-spinner]').classList.remove('hidden');
    });

    window.addEventListener('pageshow', () => {
        const createButton = createBackupForm?.querySelector('button[type="submit"]');
        if (createButton) {
            createButton.disabled = false;
            createButton.querySelector('[data-loading-label]').textContent = createButton.querySelector('[data-loading-label]').dataset.defaultLabel;
            createButton.querySelector('[data-loading-spinner]').classList.add('hidden');
        }
        if (restoreRunning) resetRestoreState();
    });

    const deleteForm = document.getElementById('deleteBackupForm');
    document.querySelectorAll('[data-open-delete-backup]').forEach((button) => {
        button.addEventListener('click', () => {
            if (button.disabled) return;
            deleteForm.action = button.dataset.action || '';
            deleteForm.dataset.confirmMessage = `Are you sure you want to delete ${button.dataset.filename || 'this backup'}${button.dataset.size ? ` (${button.dataset.size})` : ''}? This action cannot be undone.`;
            deleteForm.requestSubmit();
        });
    });
    deleteForm?.addEventListener('submit', () => {
        window.OrgTrackAlerts.showLoading('Deleting backup', 'The backup archive is being removed.');
    });

    const modal = document.getElementById('restoreConfirmModal');
    const filename = document.getElementById('restoreBackupFilename');
    const name = document.getElementById('restoreBackupName');
    const date = document.getElementById('restoreBackupDate');
    const file = document.getElementById('restoreBackupFile');
    const confirmation = document.getElementById('restoreConfirmation');
    const restoreForm = document.getElementById('restoreBackupForm');
    const restoreSubmit = restoreForm?.querySelector('[data-restore-submit]');
    let restoreRunning = false;

    const resetRestoreState = () => {
        restoreRunning = false;
        restoreForm?.querySelectorAll('[data-close-restore-modal]').forEach((button) => { button.disabled = false; });
        if (restoreSubmit) {
            restoreSubmit.disabled = false;
            restoreSubmit.querySelector('[data-loading-label]').textContent = restoreSubmit.querySelector('[data-loading-label]').dataset.defaultLabel;
            restoreSubmit.querySelector('[data-loading-spinner]').classList.add('hidden');
        }
    };

    restoreForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (restoreRunning) return;
        const confirmed = await window.OrgTrackAlerts.showConfirmation({
            title: 'Restore Backup?',
            message: 'This will replace the current data with the selected backup. A safety backup will be created before restoration.',
            label: 'Yes, Restore',
            variant: 'danger',
            type: 'RESTORE',
        });
        if (!confirmed) return;
        confirmation.value = 'RESTORE';
        restoreForm.querySelectorAll('[data-close-restore-modal]').forEach((button) => { button.disabled = true; });
        restoreSubmit.disabled = true;
        restoreSubmit.querySelector('[data-loading-label]').textContent = "Restoring… this can take several minutes. Please don't close this page.";
        restoreSubmit.querySelector('[data-loading-spinner]').classList.remove('hidden');
        window.OrgTrackAlerts.showLoading('Restoring backup', 'This can take several minutes. Do not close this page.');

        try {
            const formData = new FormData(restoreForm);
            const csrfToken = formData.get('_token');
            const pendingRestore = fetch(restoreForm.action, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            restoreRunning = true;
            const response = await pendingRestore;
            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                const validationMessage = Object.values(payload.errors || {}).flat()[0];
                throw new Error(validationMessage || payload.message || 'The backup could not be restored.');
            }

            restoreRunning = false;
            window.location = payload.redirect || window.location.href;
        } catch (error) {
            window.OrgTrackAlerts.closeLoading();
            resetRestoreState();
            window.OrgTrackAlerts.showError(error.message || 'The backup could not be restored. Please try again.');
        }
    });

    window.addEventListener('beforeunload', (event) => {
        if (!restoreRunning) return;
        event.preventDefault();
        event.returnValue = '';
    });

    document.querySelectorAll('[data-open-backup-restore]').forEach((button) => {
        button.addEventListener('click', () => {
            filename.value = button.dataset.filename;
            name.textContent = button.dataset.filename || 'Selected backup';
            date.textContent = button.dataset.date;
            file.value = '';
            confirmation.value = '';
            modal.classList.remove('hidden');
            restoreSubmit.focus();
        });
    });

    document.querySelector('[data-open-upload-restore]')?.addEventListener('click', () => {
        filename.value = '';
        name.textContent = 'Choose a ZIP file.';
        date.textContent = 'Not available';
        file.value = '';
        confirmation.value = '';
        modal.classList.remove('hidden');
        file.focus();
    });

    file.addEventListener('change', () => {
        filename.value = '';
        const selected = file.files?.[0];
        name.textContent = selected?.name || 'Choose a ZIP file.';
        date.textContent = selected ? new Date(selected.lastModified).toLocaleString() : 'Not available';
    });

    document.querySelectorAll('[data-close-restore-modal]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!restoreRunning) modal.classList.add('hidden');
        });
    });
    modal.addEventListener('click', (event) => {
        if (event.target === modal && !restoreRunning) modal.classList.add('hidden');
    });
});
</script>
</x-app-layout>
