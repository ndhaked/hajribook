{{-- Red error banner (ADMIN_PANEL.md §7). Expects $banner from the component. --}}
@if ($banner)
    <div class="mb-4 flex items-start justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
        <span>{{ $banner }}</span>
        <button type="button" wire:click="$set('banner', null)" class="text-red-500 hover:text-red-700" aria-label="Dismiss">&times;</button>
    </div>
@endif
