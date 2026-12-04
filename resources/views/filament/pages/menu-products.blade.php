<x-filament-panels::page>
    <section class="cu-table mn-card" aria-label="Dishes">
        <div class="mn-filters">
            <label class="cu-search mn-search">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search dishes" aria-label="Search dishes">
            </label>
            <div role="group" aria-label="Category" class="eh-chips" style="flex-wrap: wrap;">
                <button type="button" class="eh-chip" wire:click="$set('category', 'all')" aria-pressed="{{ $category === 'all' ? 'true' : 'false' }}">All</button>
                @foreach ($categories as $id => $name)
                    <button type="button" class="eh-chip" wire:click="$set('category', '{{ $id }}')" aria-pressed="{{ $category === (string) $id ? 'true' : 'false' }}">{{ $name }}</button>
                @endforeach
            </div>
        </div>

        <div class="cu-row cu-head mn-row" aria-hidden="true"><span></span><span>Dish</span><span>Price</span><span>Served</span><span>Options</span><span>Status</span><span></span></div>
        @forelse ($rows as $row)
            <div class="cu-row mn-row" wire:key="dish-{{ $row['id'] }}">
                @if ($row['image'])
                    <img src="{{ $row['image'] }}" alt="" class="mn-thumb">
                @else
                    <span class="mn-thumb mn-nophoto">Photo</span>
                @endif
                <span class="cu-name"><b>{{ $row['name'] }}</b><span class="eh-note">{{ $row['category'] }}</span></span>
                <b class="num">{{ $row['price'] }}</b>
                <span class="eh-note">{{ $row['served'] }}</span>
                <span class="eh-note mn-clip">{{ $row['options'] }}</span>
                <span><span @class(['cu-tag', 'or-good' => $row['status'] === \App\Enums\DishStatus::Available, 'or-warn' => $row['status'] === \App\Enums\DishStatus::SoldOut])>{{ $row['status']->label() }}</span></span>
                <button type="button" wire:click="edit({{ $row['id'] }})" class="cu-btn" aria-label="Edit {{ $row['name'] }}">Edit</button>
            </div>
        @empty
            <p class="eh-note" style="padding: 24px 16px;">{{ $search !== '' ? 'No dishes match that search.' : 'No dishes here yet. Add one to put it on the menu.' }}</p>
        @endforelse
    </section>

    @if ($editor)
        <div class="dl-layer" wire:key="dish-editor-{{ $editing }}" x-data x-on:keydown.escape.window="$wire.close()">
            <button type="button" wire:click="close" aria-label="Close" class="dl-shade" tabindex="-1"></button>
            <form wire:submit="save" role="dialog" aria-modal="true" aria-label="{{ $editor['title'] }}" class="dl-panel" x-trap.noscroll="true">
                <div class="dl-top">
                    <h2 class="cu-title">{{ $editor['title'] }}</h2>
                    <button type="button" wire:click="close" aria-label="Close" class="cu-close">×</button>
                </div>

                <div class="dl-fields">
                    <label class="lo-field">Dish name
                        <input type="text" wire:model="form.name" maxlength="80" class="cu-input" @error('form.name') aria-invalid="true" @enderror>
                        @error('form.name') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>
                    <label class="lo-field">Description
                        <textarea wire:model="form.description" rows="3" maxlength="400" class="cu-input"></textarea>
                        @error('form.description') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>

                    <div class="mn-three">
                        <label class="lo-field">Price ({{ \App\Support\Money::sign() }})
                            <input type="text" inputmode="decimal" maxlength="9" wire:model.live.debounce.400ms="form.price" class="cu-input" @error('form.price') aria-invalid="true" @enderror>
                        </label>
                        <label class="lo-field">Category
                            <select wire:model="form.category_id" class="cu-input" @error('form.category_id') aria-invalid="true" @enderror>
                                @foreach ($editor['categories'] as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                            </select>
                        </label>
                        <label class="lo-field">Served
                            <select wire:model="form.served" class="cu-input">
                                @foreach (\App\Support\Served::PRESETS as $key => $preset) <option value="{{ $key }}">{{ $preset['label'] }}</option> @endforeach
                                @if ($form['served'] === 'custom') <option value="custom">Custom hours (keep)</option> @endif
                            </select>
                        </label>
                    </div>
                    @error('form.price') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    @error('form.category_id') <span role="alert" class="cu-error">{{ $message }}</span> @enderror

                    <div class="op-group">
                        <span>Status</span>
                        <div role="group" aria-label="Status" class="eh-chips" style="flex-wrap: wrap;">
                            @foreach (\App\Enums\DishStatus::cases() as $status)
                                <button type="button" class="eh-chip" wire:click="setStatus('{{ $status->value }}')" aria-pressed="{{ $form['status'] === $status->value ? 'true' : 'false' }}">{{ $status->label() }}</button>
                            @endforeach
                        </div>
                    </div>

                    <label class="mn-photo">
                        @if ($photo && $photo->isPreviewable())
                            <img src="{{ $photo->temporaryUrl() }}" alt="" class="dl-thumb">
                        @elseif ($form['image'])
                            <img src="{{ $form['image'] }}" alt="" class="dl-thumb">
                        @else
                            <span class="mn-photo-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg></span>
                        @endif
                        <span style="display: flex; flex-direction: column; gap: 4px; min-width: 0;">
                            <b>Photo</b>
                            <span class="eh-note">Choose an image. Square, at least 1200 px. JPG, PNG or WebP up to 4 MB.</span>
                            <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" style="min-width: 0; font-size: 13px;">
                            <span wire:loading wire:target="photo" class="eh-note">Uploading…</span>
                            @error('photo') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        </span>
                    </label>

                    <div class="op-group">
                        <div class="lo-line"><span>Option groups on this dish</span><a href="{{ \App\Filament\Pages\MenuOptions::getUrl() }}" class="op-link" style="font-size: 13px;">Manage groups in Options &amp; sizes</a></div>
                        @forelse ($editor['groups'] as $g)
                            <div class="mn-group" wire:key="g-{{ $g['id'] }}">
                                <span style="min-width: 0;">
                                    <b>{{ $g['name'] }}</b> <span class="eh-note">· {{ $g['rule'] }}</span>
                                    <span class="eh-note mn-clip" style="display: block;">{{ $g['choices'] ?: 'No choices yet' }}</span>
                                </span>
                                <a href="{{ \App\Filament\Pages\MenuOptions::getUrl(['group' => $g['id']]) }}" class="op-link" style="font-size: 13px;">Edit</a>
                                <button type="button" role="switch" aria-checked="{{ $g['on'] ? 'true' : 'false' }}" aria-label="{{ $g['name'] }} on this dish" wire:click="toggleGroup({{ $g['id'] }})" class="lo-switch"><span></span></button>
                            </div>
                        @empty
                            <p class="eh-note">No option groups yet. Make sizes, sides and extras in Options &amp; sizes.</p>
                        @endforelse
                        @if ($editor['range']) <p class="mn-range">{{ $editor['range'] }}</p> @endif
                    </div>

                    <div class="op-group">
                        <span>Allergens <span class="eh-note">(shown in the allergen guide)</span></span>
                        <div role="group" aria-label="Allergens" class="eh-chips" style="flex-wrap: wrap; gap: 6px;">
                            @foreach ($editor['allergens'] as $value => $label)
                                <button type="button" class="eh-chip mn-allergen" wire:click="toggleIn('allergens', '{{ $value }}')" aria-pressed="{{ in_array($value, $form['allergens'], true) ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        <label class="lo-field" style="font-weight: 500;">Allergen note for customers
                            <input type="text" wire:model="form.allergen_note" maxlength="255" placeholder="Contains gluten, dairy and egg. All meat is halal." class="cu-input">
                        </label>
                    </div>

                    <details class="mn-more" @if ($errors->has('form.prep_minutes')) open @endif>
                        <summary>More: badges, chef’s special, prep time</summary>
                        <div role="group" aria-label="Badges" class="eh-chips" style="flex-wrap: wrap; gap: 6px;">
                            @foreach ($editor['tags'] as $value => $label)
                                <button type="button" class="eh-chip" wire:click="toggleIn('tags', '{{ $value }}')" aria-pressed="{{ in_array($value, $form['tags'], true) ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        <label class="dl-check"><input type="checkbox" wire:model="form.is_special"> Chef’s special: featured at the top of the menu (replaces the current one)</label>
                        <label class="lo-field" style="max-width: 200px;">Ready in (minutes)
                            <input type="text" inputmode="numeric" maxlength="3" wire:model="form.prep_minutes" placeholder="20" class="cu-input" @error('form.prep_minutes') aria-invalid="true" @enderror>
                        </label>
                        @error('form.prep_minutes') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </details>

                    @if ($editing)
                        <button type="button" wire:click="delete" wire:confirm="Delete {{ $form['name'] }}? It comes off the menu for good. Past orders keep their copy." class="op-link" style="align-self: flex-start; color: #A3261B;">Delete dish</button>
                    @endif
                </div>

                <div class="dl-foot">
                    @if ($errors->any()) <span role="alert" class="cu-error" style="flex-basis: 100%;">Fix the highlighted fields</span> @endif
                    <button type="button" wire:click="close" class="cu-btn" style="flex: 1; min-height: 48px;">Cancel</button>
                    <button type="submit" class="cu-btn lo-submit" style="flex: 2;" wire:loading.attr="disabled" wire:target="save, photo">Save dish</button>
                </div>
            </form>
        </div>
    @endif
</x-filament-panels::page>
