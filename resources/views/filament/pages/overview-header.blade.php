<header class="eh-head">
    <div>
        <h1 class="fi-header-heading">Overview</h1>
        <p class="fi-header-subheading">How the restaurant is doing</p>
    </div>
    @if ($canSeeReports)
        <div role="group" aria-label="Date range" class="eh-chips">
            @foreach ([7, 30] as $option)
                <button type="button" wire:click="showDays({{ $option }})" aria-pressed="{{ $days === $option ? 'true' : 'false' }}" class="eh-chip">
                    Last {{ $option }} days
                </button>
            @endforeach
        </div>
    @endif
</header>
