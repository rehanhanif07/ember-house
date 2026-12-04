<x-filament-panels::page>
    <section class="cu-table" aria-label="Categories">
        <div class="cu-row cu-head mn-cat" aria-hidden="true"><span>#</span><span>Order</span><span>Name</span><span>Dishes</span><span>Served</span><span>Visibility</span><span></span></div>
        @foreach ($rows as $i => $row)
            <div @class(['cu-row', 'mn-cat', 'mn-hidden' => ! $row['visible']]) wire:key="cat-{{ $row['id'] }}">
                <span class="num">{{ $i + 1 }}</span>
                <span style="display: flex; gap: 6px;">
                    <button type="button" wire:click="move({{ $row['id'] }}, -1)" class="mn-arrow" aria-label="Move {{ $names[$row['id']] ?? '' }} up" @disabled($i === 0)>↑</button>
                    <button type="button" wire:click="move({{ $row['id'] }}, 1)" class="mn-arrow" aria-label="Move {{ $names[$row['id']] ?? '' }} down" @disabled($loop->last)>↓</button>
                </span>
                <span>
                    <input type="text" wire:model.blur="names.{{ $row['id'] }}" maxlength="60" aria-label="Category name" class="cu-input mn-name" @error("names.{$row['id']}") aria-invalid="true" @enderror>
                    @error("names.{$row['id']}") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </span>
                <span class="eh-note">{{ $row['count'] }} {{ str('dish')->plural($row['count']) }}</span>
                <select wire:model.live="served.{{ $row['id'] }}" aria-label="When {{ $names[$row['id']] ?? '' }} is served" class="cu-input">
                    @foreach (\App\Support\Served::PRESETS as $key => $preset) <option value="{{ $key }}">{{ $preset['label'] }}</option> @endforeach
                    @if ($row['custom']) <option value="custom">{{ $row['custom'] }}</option> @endif
                </select>
                <span style="display: flex; align-items: center; gap: 8px;">
                    @include('filament.pages.switch', ['on' => $row['visible'], 'key' => $row['id'], 'label' => 'Show '.($names[$row['id']] ?? '').' on the website'])
                    <span class="eh-note">{{ $row['visible'] ? 'Shown on website' : 'Hidden' }}</span>
                </span>
                <span style="text-align: end;">
                    @if ($row['count'] > 0)
                        <span class="eh-note" style="font-size: 12px;">Move dishes out to delete</span>
                    @elseif ($deleting === $row['id'])
                        <span style="display: inline-flex; gap: 10px;">
                            <button type="button" wire:click="delete({{ $row['id'] }})" class="op-link" style="color: #A3261B;">Delete</button>
                            <button type="button" wire:click="keep" class="op-link" style="color: #5C5348;">Keep</button>
                        </span>
                    @else
                        <button type="button" wire:click="askDelete({{ $row['id'] }})" class="op-link" style="color: #A3261B;">Delete</button>
                    @endif
                </span>
            </div>
        @endforeach
    </section>

    <div class="mn-cat-foot">
        <form wire:submit="add" class="eh-card" style="display: flex; flex-direction: column; gap: 10px;">
            <h2 style="font-size: 16px; font-weight: 700;">Add a category</h2>
            <label class="lo-field">Name
                <span style="display: flex; gap: 10px;">
                    <input type="text" wire:model="newName" maxlength="60" placeholder="Breakfast" class="cu-input" @error('newName') aria-invalid="true" @enderror>
                    <button type="submit" class="cu-btn lo-submit" style="white-space: nowrap;">Add category</button>
                </span>
            </label>
            @error('newName') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
        </form>
        <aside class="mn-tips">
            <b>Tips</b>
            <p>The order here is the order on the website menu. “Served” applies to every dish in the category, for example a Lunch specials section that only appears weekdays 12–4 pm. Hidden categories stay saved but don’t show to customers. Deals &amp; combos is arranged in Deals &amp; promos.</p>
        </aside>
    </div>
</x-filament-panels::page>
