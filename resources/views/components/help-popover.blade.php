{{-- Same markup as resources/js/shared/ui/InfoPopover.vue; behaviour is in shared/lib/help/popover.js --}}
@props(['content', 'subject' => null, 'id' => null, 'placement' => 'top'])

@php($descriptionId = $id ?? 'help-popover-' . \Illuminate\Support\Str::random(8))

<span {{ $attributes->class('help-popover-wrap') }}>
    <button
        type="button"
        class="help-popover-trigger"
        aria-label="{{ $subject ? __('Help: :subject', ['subject' => $subject]) : __('More information') }}"
        aria-describedby="{{ $descriptionId }}"
        aria-expanded="false"
        data-help-content="{{ $content }}"
        data-help-placement="{{ $placement }}"
    >
        <i class="fa fa-circle-info" aria-hidden="true"></i>
    </button>
    <span id="{{ $descriptionId }}" class="visually-hidden">{{ $content }}</span>
</span>
