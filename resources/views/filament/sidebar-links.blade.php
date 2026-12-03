@php
    $user = auth()->user();
    $staffView = match (true) {
        $user?->can('orders.manage') => route('staff.orders'),
        $user?->can('kitchen.view') => route('staff.kitchen'),
        default => null,
    };
@endphp

<div class="eh-links">
    @if ($staffView)
        <a href="{{ $staffView }}">Open staff view →</a>
    @endif
    <a href="{{ url('/') }}">View website →</a>
</div>
