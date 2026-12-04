<x-filament-panels::page>
    <div class="lo-cols">
        <div class="lo-col">
            <section aria-labelledby="hp-words" class="eh-card">
                <h2 id="hp-words">Wording</h2>
                <label class="lo-field">Small badge above the headline
                    <input type="text" wire:model.live.debounce.400ms="hero.badge" maxlength="60" placeholder="Wood-fired kitchen · Springfield" class="cu-input">
                    @error('hero.badge') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <small class="lo-small">Leave empty to hide it.</small>
                </label>
                <label class="lo-field">Headline
                    <input type="text" wire:model.live.debounce.400ms="hero.headline" maxlength="90" class="cu-input" @error('hero.headline') aria-invalid="true" @enderror>
                    @error('hero.headline') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
                <label class="lo-field">Words to highlight in orange
                    <input type="text" wire:model.live.debounce.400ms="hero.highlight" maxlength="40" placeholder="made fresh" class="cu-input" @error('hero.highlight') aria-invalid="true" @enderror>
                    @error('hero.highlight') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <small class="lo-small">Copy them from the headline. Leave empty for no highlight.</small>
                </label>
                <label class="lo-field">Text under the headline
                    <textarea wire:model.live.debounce.400ms="hero.intro" rows="3" maxlength="240" class="cu-input"></textarea>
                    @error('hero.intro') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
                <div class="op-group">
                    <span>Three numbers under the buttons</span>
                    @foreach ($hero['stats'] as $i => $stat)
                        <div class="op-band" style="grid-template-columns: minmax(0, 0.6fr) minmax(0, 1fr);" wire:key="stat-{{ $i }}">
                            <input type="text" wire:model.live.debounce.400ms="hero.stats.{{ $i }}.value" maxlength="12" placeholder="12 hr" aria-label="Number {{ $i + 1 }}" class="cu-input" style="font-weight: 700;" @error("hero.stats.{$i}.value") aria-invalid="true" @enderror>
                            <input type="text" wire:model.live.debounce.400ms="hero.stats.{{ $i }}.label" maxlength="30" placeholder="Slow-smoked meats" aria-label="What number {{ $i + 1 }} means" class="cu-input" @error("hero.stats.{$i}.label") aria-invalid="true" @enderror>
                        </div>
                        @error("hero.stats.{$i}.value") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        @error("hero.stats.{$i}.label") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    @endforeach
                    <small class="lo-small">Clear both boxes to hide one.</small>
                </div>
                <button type="button" wire:click="useDefaults" class="op-link" style="align-self: flex-start;">Back to the original wording</button>
            </section>
        </div>

        <div class="lo-col">
            <section aria-labelledby="hp-picture" class="eh-card">
                <h2 id="hp-picture">Picture</h2>
                <div role="group" aria-label="Picture" class="eh-chips" style="flex-wrap: wrap;">
                    <button type="button" class="eh-chip" wire:click="setImageMode('special')" aria-pressed="{{ $hero['image_mode'] !== 'custom' ? 'true' : 'false' }}">Chef’s special</button>
                    <button type="button" class="eh-chip" wire:click="setImageMode('custom')" aria-pressed="{{ $hero['image_mode'] === 'custom' ? 'true' : 'false' }}">My own picture</button>
                </div>
                @if ($hero['image_mode'] === 'custom')
                    <label class="mn-photo">
                        @if ($image)
                            <img src="{{ $image }}" alt="" class="dl-thumb">
                        @endif
                        <span style="display: flex; flex-direction: column; gap: 4px; min-width: 0;">
                            <b>{{ $image ? 'Change picture' : 'Choose a picture' }}</b>
                            <span class="eh-note">Tall works best, at least 1000 × 1200 px. JPG, PNG or WebP up to 6 MB.</span>
                            <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" style="min-width: 0; font-size: 13px;">
                            <span wire:loading wire:target="photo" class="eh-note">Uploading…</span>
                        </span>
                    </label>
                    @error('photo') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <label class="lo-field">Describe the picture
                        <input type="text" wire:model.live.debounce.400ms="hero.image_alt" maxlength="120" placeholder="Beef ribs glazed on the grill" class="cu-input" @error('hero.image_alt') aria-invalid="true" @enderror>
                        @error('hero.image_alt') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        <small class="lo-small">Read aloud to people who can’t see the picture.</small>
                    </label>
                @else
                    <small class="lo-small">Shows the dish marked Chef’s special in Menu, or the top guest favourite if there isn’t one. Change it in Menu → Edit dish → More.</small>
                @endif
                <label class="lo-field">Small dish card on the picture
                    <select wire:model.live="hero.card_dish" class="cu-input" @error('hero.card_dish') aria-invalid="true" @enderror>
                        <option value="auto">Automatic: chef’s special, or top guest favourite</option>
                        <option value="none">Don’t show the card</option>
                        @foreach ($dishes as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
                    </select>
                    @error('hero.card_dish') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <small class="lo-small">Its photo also shows in the yellow strip, and in the big picture when “Chef’s special” is chosen above.</small>
                </label>
                @if ($hero['card_dish'] !== 'none')
                    <label class="lo-field">Text under the dish name
                        <input type="text" wire:model.live.debounce.400ms="hero.card_label" maxlength="40" placeholder="Chef’s special" class="cu-input">
                        @error('hero.card_label') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        <small class="lo-small">The price is added after it. Leave empty for “Chef’s special” or “Guest favourite”.</small>
                    </label>
                @endif
                <div class="lo-line">
                    <span style="font-size: 14px; font-weight: 500;">“From {{ \App\Support\Money::sign() }}” price badge on the picture</span>
                    <button type="button" role="switch" aria-checked="{{ $hero['show_from'] ? 'true' : 'false' }}" aria-label="Show the From price badge" wire:click="toggleFrom" class="lo-switch"><span></span></button>
                </div>
            </section>

            <section aria-labelledby="hp-strip" class="eh-card">
                <h2 id="hp-strip">Yellow “order now” strip</h2>
                <label class="lo-field">Heading
                    <input type="text" wire:model.live.debounce.400ms="hero.banner_title" maxlength="80" class="cu-input" @error('hero.banner_title') aria-invalid="true" @enderror>
                    @error('hero.banner_title') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
                <label class="lo-field">Text
                    <textarea wire:model.live.debounce.400ms="hero.banner_text" rows="2" maxlength="200" class="cu-input"></textarea>
                    @error('hero.banner_text') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <small class="lo-small">Write {free} where the free delivery amount should go ({{ \App\Support\Money::format((float) app(\App\Operations\Operations::class)->get('free_over')) }} now, set in Hours &amp; delivery).</small>
                </label>
            </section>

            <section aria-label="Preview" class="hp-preview">
                <span class="mn-eyebrow" style="color: #F2B441;">Preview</span>
                @if (trim((string) $hero['badge']) !== '') <span class="hp-badge">{{ $hero['badge'] }}</span> @endif
                <p class="hp-title">{{ $headline[0] }}<em>{{ $headline[1] }}</em>{{ $headline[2] }}</p>
                <p class="hp-intro">{{ $hero['intro'] }}</p>
                <div class="hp-stats">
                    @foreach ($hero['stats'] as $s)
                        @if (trim((string) $s['value']) !== '' || trim((string) $s['label']) !== '')
                            <span><b>{{ $s['value'] }}</b>{{ $s['label'] }}</span>
                        @endif
                    @endforeach
                </div>
                @if ($image) <img src="{{ $image }}" alt="" class="hp-image"> @endif
            </section>
        </div>
    </div>

    <div class="lo-save">
        <span class="eh-note">{{ $dirty ? 'You have unsaved changes.' : 'Saved. This is what the website shows.' }}</span>
        <button type="button" wire:click="save" class="cu-btn lo-submit" wire:loading.attr="disabled" wire:target="save, photo">Save changes</button>
    </div>
</x-filament-panels::page>
