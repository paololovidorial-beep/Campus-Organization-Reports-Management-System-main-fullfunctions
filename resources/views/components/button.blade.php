@props(['variant' => 'primary'])

@php
    [$type, $classes] = match ($variant) {
        'secondary' => [
            'button',
            'inline-flex min-h-11 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-700 disabled:cursor-not-allowed disabled:opacity-50',
        ],
        'danger' => [
            'submit',
            'inline-flex min-h-11 items-center justify-center rounded-lg border border-transparent bg-red-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-red-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 disabled:cursor-not-allowed disabled:opacity-50',
        ],
        default => [
            'submit',
            'inline-flex min-h-11 items-center justify-center rounded-lg border border-transparent bg-orange-800 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-orange-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-700 disabled:cursor-not-allowed disabled:opacity-50',
        ],
    };
@endphp

<button {{ $attributes->merge(['type' => $type, 'class' => $classes]) }}>
    {{ $slot }}
</button>
