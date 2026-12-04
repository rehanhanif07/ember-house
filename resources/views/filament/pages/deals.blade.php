<x-filament-panels::page>
    <div class="dl-grid">
        @forelse ($deals as $deal)
            <article class="dl-card" wire:key="deal-{{ $deal['id'] }}">
                <div class="dl-photo">
                    @if ($deal['image'])
                        <img src="{{ $deal['image'] }}" alt="">
                    @endif
                    <span @class(['dl-status', 'dl-live' => $deal['status'] === 'Live'])>{{ $deal['status'] }}</span>
                </div>
                <div class="dl-body">
                    <div class="lo-line" style="align-items: flex-start;">
                        <strong class="dl-name">{{ $deal['name'] }}</strong>
                        @include('filament.pages.switch', ['on' => $deal['on'], 'key' => $deal['id'], 'label' => $deal['name'].' live'])
                    </div>
                    <span class="eh-note">{{ $deal['items'] }}</span>
                    <div style="display: flex; align-items: baseline; gap: 8px;">
                        <b style="font-size: 24px;">{{ $deal['price'] }}</b>
                        @if ($deal['regular']) <s class="eh-note">{{ $deal['regular'] }}</s> @endif
                    </div>
                    <span class="eh-note eh-up">{{ $deal['saving'] }}</span>
                    <span class="eh-note">{{ $deal['schedule'] }} · Shown on: {{ $deal['where'] }}</span>
                    <button type="button" wire:click="edit({{ $deal['id'] }})" class="cu-btn" style="margin-top: auto;">Edit deal</button>
                </div>
            </article>
        @empty
            <p class="eh-note">No deals yet. Create one to show it on the menu and homepage.</p>
        @endforelse
    </div>

    @if ($editor)
        <div class="dl-layer" wire:key="editor-{{ $editing }}" x-data x-on:keydown.escape.window="$wire.close()">
            <button type="button" wire:click="close" aria-label="Close deal editor" class="dl-shade" tabindex="-1"></button>
            <form wire:submit="save" role="dialog" aria-modal="true" aria-label="{{ $editor['title'] }}" class="dl-panel" x-trap.noscroll="true">
                <div class="dl-top">
                    <h2 class="cu-title">{{ $editor['title'] }}</h2>
                    <button type="button" wire:click="close" aria-label="Close" class="cu-close">×</button>
                </div>

                <div class="dl-fields">
                    @if ($editor['isOld'])
                        <p class="cu-request">This deal was made before the builder, so its items aren’t listed yet. Add them below, then untick any customer choices they replace, or customers will be asked twice.</p>
                    @endif

                    <label class="lo-field">Deal photo
                        <span style="display: flex; align-items: center; gap: 14px;">
                            @if ($photo && $photo->isPreviewable())
                                <img src="{{ $photo->temporaryUrl() }}" alt="" class="dl-thumb">
                            @elseif ($form['image'])
                                <img src="{{ $form['image'] }}" alt="" class="dl-thumb">
                            @endif
                            <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" style="min-width: 0; font-size: 13px;">
                        </span>
                        <span wire:loading wire:target="photo" class="eh-note">Uploading…</span>
                        @error('photo') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>

                    <label class="lo-field">Deal name
                        <input type="text" wire:model="form.name" maxlength="80" placeholder="Date night for two" class="cu-input" @error('form.name') aria-invalid="true" @enderror>
                        @error('form.name') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>
                    <label class="lo-field">Short description
                        <textarea wire:model="form.description" rows="2" maxlength="400" placeholder="What’s in it and who it’s for" class="cu-input"></textarea>
                        @error('form.description') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>

                    <div class="op-group">
                        <span>What’s in the deal</span>
                        @foreach ($items as $i => $item)
                            <div class="dl-item" wire:key="item-{{ $i }}-{{ $item['id'] ?? 'new' }}">
                                <select wire:model.live="items.{{ $i }}.pick" aria-label="Deal item {{ $i + 1 }}" class="cu-input" @error("items.{$i}.pick") aria-invalid="true" @enderror>
                                    @unless ($editor['dishes']->has($item['pick']) || $editor['categories']->has($item['pick']))
                                        <option value="{{ $item['pick'] }}">Not on the menu any more</option>
                                    @endunless
                                    <optgroup label="Dishes">
                                        @foreach ($editor['dishes'] as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                                    </optgroup>
                                    <optgroup label="Customer’s choice">
                                        @foreach ($editor['categories'] as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                                    </optgroup>
                                </select>
                                <span role="group" aria-label="Quantity of item {{ $i + 1 }}" class="op-stepper">
                                    <button type="button" wire:click="changeQuantity({{ $i }}, -1)" aria-label="Fewer">−</button>
                                    <strong>{{ $item['quantity'] }}</strong>
                                    <button type="button" wire:click="changeQuantity({{ $i }}, 1)" aria-label="More">+</button>
                                </span>
                                <button type="button" wire:click="removeItem({{ $i }})" aria-label="Remove item {{ $i + 1 }}" class="lo-remove">×</button>
                            </div>
                            @error("items.{$i}.pick") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        @endforeach
                        <button type="button" wire:click="addItem" class="cu-btn" style="align-self: flex-start; border-style: dashed;">+ Add item</button>
                        @error('items') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        <small class="lo-small">“Customer’s choice” lets people pick any item from that category, such as any drink.</small>
                    </div>

                    @if ($editor['extra']->isNotEmpty())
                        <fieldset class="op-group">
                            <legend style="margin-bottom: 4px;">Other choices customers make</legend>
                            @foreach ($editor['extra'] as $id => $label)
                                <label class="dl-check"><input type="checkbox" wire:model="extraGroups" value="{{ $id }}"> {{ $label }}</label>
                            @endforeach
                        </fieldset>
                    @endif

                    <div class="op-group">
                        <span>Pricing</span>
                        <div role="group" aria-label="Pricing type" class="eh-chips">
                            @foreach (['fixed' => 'Fixed price', 'percent' => 'Percent off'] as $key => $label)
                                <button type="button" class="eh-chip" wire:click="choose('pricing', '{{ $key }}')" aria-pressed="{{ $form['pricing'] === $key ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        @if ($form['pricing'] === 'fixed')
                            <label class="lo-field" style="max-width: 200px;">Deal price ({{ \App\Support\Money::sign() }})
                                <input type="text" inputmode="decimal" maxlength="8" wire:model.live.debounce.400ms="form.price" class="cu-input" @error('form.price') aria-invalid="true" @enderror>
                            </label>
                            @error('form.price') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        @else
                            <div role="group" aria-label="Discount" class="eh-chips" style="flex-wrap: wrap;">
                                @foreach (\App\Filament\Pages\Deals::PERCENTS as $percent)
                                    <button type="button" class="eh-chip" wire:click="choose('percent', '{{ $percent }}')" aria-pressed="{{ (int) $form['percent'] === $percent ? 'true' : 'false' }}">{{ $percent }}% off</button>
                                @endforeach
                            </div>
                        @endif
                        <div class="dl-sum"><span>Items bought separately <b>{{ $editor['regular'] }}</b></span><span>Deal price <b>{{ $editor['price'] }}</b></span></div>
                        <span class="eh-note eh-up">{{ $editor['saving'] }}</span>
                        @if ($editor['dearest']) <small class="lo-small">{{ $editor['dearest'] }}</small> @endif
                    </div>

                    <div class="op-group">
                        <span>When it’s available</span>
                        <div role="group" aria-label="Schedule" class="eh-chips" style="flex-wrap: wrap;">
                            @foreach (\App\Deals\DealBuilder::SCHEDULES as $key => $schedule)
                                <button type="button" class="eh-chip" wire:click="choose('schedule', '{{ $key }}')" aria-pressed="{{ $form['schedule'] === $key ? 'true' : 'false' }}">{{ $schedule['label'] }}</button>
                            @endforeach
                        </div>
                        @if ($form['schedule'] === 'custom') <small class="lo-small">Uses the hours set for it in Menu. Pick one above to replace them.</small> @endif
                    </div>

                    <fieldset class="op-group">
                        <legend style="margin-bottom: 4px;">Show it on</legend>
                        <label class="dl-check"><input type="checkbox" wire:model="form.show_on_home"> Homepage “Combo deals” section</label>
                        <label class="dl-check"><input type="checkbox" wire:model="form.show_on_menu"> Menu page, under Deals & combos</label>
                    </fieldset>
                </div>

                <div class="dl-foot">
                    @if ($errors->any()) <span role="alert" class="cu-error" style="flex-basis: 100%;">Fix the highlighted fields</span> @endif
                    <button type="button" wire:click="close" class="cu-btn" style="flex: 1; min-height: 48px;">Cancel</button>
                    <button type="submit" class="cu-btn lo-submit" style="flex: 2;" wire:loading.attr="disabled" wire:target="save, photo">Save deal</button>
                </div>
            </form>
        </div>
    @endif
</x-filament-panels::page>
