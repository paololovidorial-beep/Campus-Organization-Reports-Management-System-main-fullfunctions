@php
    $flashActionUrl = session('download_filename')
        ? route('admin.backups.download', ['filename' => session('download_filename')])
        : (session('replacement_url') ?? '');
    $flashActionLabel = session('download_filename')
        ? 'Download now'
        : (session('replacement_url') ? 'Onboard their replacement now?' : '');
@endphp

@if(session('success') || session('error') || session('warning') || session('info') || in_array(session('status'), ['profile-updated', 'password-updated'], true))
    <div data-orgtrack-flash
        data-success="{{ session('success') }}"
        data-error="{{ session('error') }}"
        data-warning="{{ session('warning') }}"
        data-info="{{ session('info') }}"
        data-profile-success="{{ session('status') === 'profile-updated' ? 'Your profile was updated successfully.' : '' }}"
        data-password-success="{{ session('status') === 'password-updated' ? 'Your password was changed successfully.' : '' }}"
        data-action-url="{{ $flashActionUrl }}"
        data-action-label="{{ $flashActionLabel }}"
        hidden
    ></div>
@endif