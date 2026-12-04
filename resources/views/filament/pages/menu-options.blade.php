<x-filament-panels::page>
    <div class="mn-options">
        <nav aria-label="Option groups" class="mn-list">
            @forelse ($list as $item)
                <button type="button" wire:click="select({{ $item['id'] }})" wire:key="og-{{ $item['id'] }}" @if ($selected === $item['id']) aria-current="true" @endif>
                    <b>{{ $item['name'] }}</b>
                    <span class="eh-note">{{ $item['rule'] }}</span>
                    <span class="eh-note">{{ $item['used'] }}</span>
                </button>
            @empty
                <p class="eh-note" style="padding: 12px;">No option groups yet.</p>
            @endforelse
        </nav>

        <form wire:submit="save" class="eh-card mn-editor" wire:key="og-editor-{{ $selected }}">
            <div class="mn-two">
                <label class="lo-field">Group name
                    <input type="text" wire:model.live.debounce.400ms="group.name" maxlength="60" placeholder="Burger size" class="cu-input" style="font-weight: 700;" @error('group.name') aria-invalid="true" @enderror>
                    @error('group.name') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
                <label class="lo-field">Heading customers see <span class="eh-note" style="font-weight: 400;">(optional)</span>
                    <input type="text" wire:model.live.debounce.400ms="group.title" maxlength="60" placeholder="Choose your size" class="cu-input">
                </label>
            </div>

            <div class="lo-line">
                <span style="display: flex; flex-direction: column; gap: 2px;">
                    <b style="font-size: 14px;">Required</b>
                    <span class="eh-note">Customers must choose before adding to their order</span>
                </span>
                <button type="button" role="switch" aria-checked="{{ $group['is_required'] ? 'true' : 'false' }}" aria-label="Required" wire:click="toggleRequired" class="lo-switch"><span></span></button>
            </div>

            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 12px;">
                <div role="group" aria-label="How customers choose" class="eh-chips">
                    @foreach (\App\Enums\SelectionType::cases() as $type)
                        <button type="button" class="eh-chip" wire:click="setSelection('{{ $type->value }}')" aria-pressed="{{ $group['selection'] === $type->value ? 'true' : 'false' }}">{{ $type->label() }}</button>
                    @endforeach
                </div>
                @unless ($single)
                    <span style="display: flex; align-items: center; gap: 8px; font-size: 14px;">Up to
                        <span role="group" aria-label="Most they can pick" class="op-stepper">
                            <button type="button" wire:click="changeMax(-1)" aria-label="Fewer">−</button>
                            <strong>{{ $group['max_choices'] ?? 'Any' }}</strong>
                            <button type="button" wire:click="changeMax(1)" aria-label="More">+</button>
                        </span>
                    </span>
                @endunless
            </div>

            <div class="mn-choices" role="table" aria-label="Choices">
                <div class="mn-choice cu-head" role="row"><span></span><span role="columnheader">Choice</span><span role="columnheader">Extra price</span><span></span><span></span></div>
                @foreach ($choices as $i => $choice)
                    <div class="mn-choice" role="row" wire:key="ch-{{ $i }}-{{ $choice['id'] ?? 'new' }}">
                        @if ($i > 0)
                            <button type="button" wire:click="moveUp({{ $i }})" class="mn-arrow" aria-label="Move {{ $choice['name'] ?: 'choice '.($i + 1) }} up">↑</button>
                        @else
                            <span></span>
                        @endif
                        <span>
                            <input type="text" wire:model.live.debounce.400ms="choices.{{ $i }}.name" maxlength="60" aria-label="Choice {{ $i + 1 }} name" class="cu-input" @error("choices.{$i}.name") aria-invalid="true" @enderror>
                            @error("choices.{$i}.name") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        </span>
                        <span>
                            <span class="mn-price @if ($group['is_free']) mn-off @endif">
                                <span aria-hidden="true">+{{ \App\Support\Money::sign() }}</span>
                                <input type="text" inputmode="decimal" maxlength="7" wire:model.live.debounce.400ms="choices.{{ $i }}.price" aria-label="Extra price for {{ $choice['name'] ?: 'choice '.($i + 1) }}" @disabled($group['is_free']) @error("choices.{$i}.price") aria-invalid="true" @enderror>
                            </span>
                            @error("choices.{$i}.price") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        </span>
                        <span style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <button type="button" wire:click="makeDefault({{ $i }})" @class(['mn-default', 'mn-on' => $choice['is_default']]) aria-pressed="{{ $choice['is_default'] ? 'true' : 'false' }}">{{ $choice['is_default'] ? 'Default' : 'Make default' }}</button>
                            <button type="button" wire:click="toggleAvailable({{ $i }})" @class(['mn-default', 'mn-sold' => ! $choice['is_available']]) aria-pressed="{{ $choice['is_available'] ? 'false' : 'true' }}">{{ $choice['is_available'] ? 'In stock' : 'Sold out' }}</button>
                        </span>
                        <button type="button" wire:click="removeChoice({{ $i }})" class="mn-x" aria-label="Remove {{ $choice['name'] ?: 'choice '.($i + 1) }}">×</button>
                    </div>
                @endforeach
                @error('choices') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
            </div>
            <button type="button" wire:click="addChoice" class="cu-btn" style="align-self: flex-start;">+ Add choice</button>

            <details class="mn-more" @if ($errors->has('group.hint')) open @endif>
                <summary>More: hint and removals</summary>
                <label class="lo-field">Hint under the heading
                    <input type="text" wire:model.live.debounce.400ms="group.hint" maxlength="80" placeholder="Pick up to 3" class="cu-input">
                </label>
                <label class="dl-check"><input type="checkbox" wire:click="toggleFree" @checked($group['is_free'])> Removals, like “No onions”: never show prices</label>
            </details>

            <div class="op-group">
                <span>{{ $used->isEmpty() ? 'Used by no dishes' : 'Used by '.$used->count().' '.str('dish')->plural($used->count()) }}</span>
                @if ($used->isEmpty())
                    <span class="eh-note">Not used yet. Attach it to dishes from the dish editor in Products.</span>
                @else
                    <span style="display: flex; flex-wrap: wrap; gap: 6px;">@foreach ($used as $name) <span class="cu-tag">{{ $name }}</span> @endforeach</span>
                @endif
            </div>

            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 14px;">
                <button type="submit" class="cu-btn lo-submit">{{ $selected ? 'Save group' : 'Create group' }}</button>
                @if ($dirty) <span class="eh-note" style="color: #7A4B06; font-weight: 700;">Unsaved changes</span> @endif
                @if ($errors->any()) <span role="alert" class="cu-error">Fix the highlighted fields</span> @endif
                @if ($selected && $used->isEmpty())
                    <button type="button" wire:click="deleteGroup" wire:confirm="Delete {{ $group['name'] }}?" class="op-link" style="margin-left: auto; color: #A3261B;">Delete group</button>
                @endif
            </div>
        </form>

        <aside class="mn-preview" aria-label="Customer preview">
            <span class="mn-eyebrow">Customer preview</span>
            <div class="mn-preview-card">
                <div class="lo-line">
                    <b class="dl-name" style="font-size: 18px;">{{ $preview['title'] }}</b>
                    @if ($group['is_required']) <span class="cu-tag" style="background: #1C1A17; color: #F2B441;">Required</span> @endif
                </div>
                <span class="eh-note">{{ $preview['rule'] }}@if ($preview['hint']) · {{ $preview['hint'] }}@endif</span>
                @foreach ($preview['choices'] as $c)
                    <div @class(['mn-pick', 'mn-pick-on' => $c['on'], 'mn-pick-off' => $c['off']])>
                        <span class="mn-mark {{ $single ? 'mn-radio' : 'mn-box' }}" aria-hidden="true"></span>
                        <span style="flex: 1;">{{ $c['name'] }}</span>
                        <span class="eh-note">{{ $c['price'] }}</span>
                    </div>
                @endforeach
            </div>
            <p class="eh-note">This is how the group appears in the dish popup on the website.</p>
        </aside>
    </div>
</x-filament-panels::page>
