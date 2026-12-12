@props(['status'])

{{-- The text is always shown, so colour is never the only signal (§7) --}}
@php
    $tone = match ($status) {
        'pending_admin' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'active' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'rejected' => 'bg-red-50 text-red-700 ring-red-600/20',
        'suspended' => 'bg-gray-100 text-gray-700 ring-gray-500/20',
        default => 'bg-gray-50 text-gray-600 ring-gray-500/20',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {$tone}"]) }}>
    {{ \App\Models\Contractor::statusLabel($status) }}
</span>
