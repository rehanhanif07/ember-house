@php([$values, $unit] = \App\Filament\Pages\HoursAndDelivery::CHOICES[$key])
<div class="op-group">
    <span>{{ $label }}</span>
    <div role="group" aria-label="{{ $label }}" class="eh-chips" style="flex-wrap: wrap; gap: 6px;">
        @foreach ($values as $value)
            <button type="button" class="eh-chip" wire:click="choose('{{ $key }}', {{ $value }})" aria-pressed="{{ (int) $ops[$key] === $value ? 'true' : 'false' }}">{{ $value }} {{ $unit }}</button>
        @endforeach
    </div>
</div>
