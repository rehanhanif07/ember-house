<x-filament-panels::page>
    <div class="mn-promos">
        <section class="cu-table" aria-labelledby="pc-list">
            <h2 id="pc-list" class="mn-card-title">Promo codes</h2>
            @forelse ($codes as $c)
                <div @class(['mn-promo', 'mn-promo-on' => $editing === $c['id']]) wire:key="pc-{{ $c['id'] }}">
                    <button type="button" wire:click="edit({{ $c['id'] }})" class="mn-promo-body" aria-label="Edit {{ $c['code'] }}">
                        <span style="display: flex; align-items: center; gap: 8px;"><b class="mn-code">{{ $c['code'] }}</b><span class="cu-tag mn-{{ $c['status'][1] }}">{{ $c['status'][0] }}</span></span>
                        <span style="font-size: 14px;">{{ $c['summary'] }}</span>
                        <span class="eh-note">{{ $c['usage'] }}</span>
                    </button>
                    @include('filament.pages.switch', ['on' => $c['on'], 'key' => $c['id'], 'label' => $c['code'].' on'])
                </div>
            @empty
                <p class="eh-note" style="padding: 20px 16px;">No promo codes yet. Create one on the right.</p>
            @endforelse
        </section>

        <form wire:submit="save" class="eh-card mn-promo-form" wire:key="pc-form-{{ $editing ?? 'new' }}">
            <div class="lo-line">
                <h2 style="font-size: 16px; font-weight: 700;">{{ $editing ? 'Edit '.$form['code'] : 'Create a promo code' }}</h2>
                @if ($editing) <button type="button" wire:click="fresh" class="op-link">+ New code</button> @endif
            </div>
            <label class="lo-field">Code
                <input type="text" wire:model.live.debounce.400ms="form.code" maxlength="40" placeholder="WEEKEND15" class="cu-input mn-code" style="text-transform: uppercase;" @error('form.code') aria-invalid="true" @enderror>
                @error('form.code') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
            </label>
            <div role="group" aria-label="Discount type" class="eh-chips" style="flex-wrap: wrap;">
                @foreach (['percent' => '% off', 'fixed' => \App\Support\Money::sign().' off', 'free_delivery' => 'Free delivery'] as $key => $label)
                    <button type="button" class="eh-chip" wire:click="setType('{{ $key }}')" aria-pressed="{{ $form['type'] === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            <div class="mn-two">
                @if ($form['type'] !== 'free_delivery')
                    <label class="lo-field">{{ $form['type'] === 'percent' ? 'Percent off' : 'Amount off ('.\App\Support\Money::sign().')' }}
                        <input type="text" inputmode="decimal" maxlength="8" wire:model.live.debounce.400ms="form.value" class="cu-input" @error('form.value') aria-invalid="true" @enderror>
                        @error('form.value') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>
                @endif
                <label class="lo-field">Minimum order ({{ \App\Support\Money::sign() }})
                    <input type="text" inputmode="decimal" maxlength="8" wire:model.live.debounce.400ms="form.min_subtotal" placeholder="Optional" class="cu-input" @error('form.min_subtotal') aria-invalid="true" @enderror>
                    @error('form.min_subtotal') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
                <label class="lo-field">Total uses (all customers)
                    <input type="text" inputmode="numeric" maxlength="7" wire:model="form.max_uses" placeholder="Unlimited" class="cu-input" @error('form.max_uses') aria-invalid="true" @enderror>
                    @error('form.max_uses') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
                @unless ($form['first_order_only'] ?? false)
                    <label class="lo-field">Uses per customer
                        <input type="text" inputmode="numeric" maxlength="4" wire:model.live.debounce.400ms="form.max_uses_per_customer" placeholder="Unlimited" class="cu-input" @error('form.max_uses_per_customer') aria-invalid="true" @enderror>
                        @error('form.max_uses_per_customer') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>
                @endunless
                <label class="lo-field">End date
                    <input type="date" wire:model="form.ends_on" class="cu-input" @error('form.ends_on') aria-invalid="true" @enderror>
                    @error('form.ends_on') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
            </div>
            <label class="dl-check"><input type="checkbox" wire:model.live="form.first_order_only"> First order only</label>
            <p class="mn-see"><b>Customers see:</b> {{ $preview }}</p>
            <button type="submit" class="cu-btn lo-submit" style="min-height: 48px;">{{ $editing ? 'Save changes' : 'Create promo code' }}</button>
            @if ($editing)
                <div class="lo-line">
                    <button type="button" wire:click="fresh" class="op-link" style="color: #5C5348;">Cancel</button>
                    @if ($deletable)
                        <button type="button" wire:click="delete" wire:confirm="Delete {{ $form['code'] }}?" class="op-link" style="color: #A3261B;">Delete code</button>
                    @else
                        <span class="eh-note">Used on orders, so it can be paused but not deleted.</span>
                    @endif
                </div>
            @endif
        </form>
    </div>
</x-filament-panels::page>
