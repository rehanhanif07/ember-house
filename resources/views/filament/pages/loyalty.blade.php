<x-filament-panels::page>
    <form wire:submit="save" class="lo">
        <div class="lo-cols">
            <div class="lo-col">
                <section aria-labelledby="lo-club" class="eh-card">
                    <div class="lo-line">
                        <div>
                            <h2 id="lo-club">Ember Club</h2>
                            <span class="eh-note">{{ $rules['is_on'] ? 'On · customers earn and redeem points' : 'Paused · customers keep their points but can’t earn or redeem' }}</span>
                        </div>
                        @include('filament.pages.switch', ['on' => $rules['is_on'], 'key' => 'is_on', 'label' => 'Loyalty program on'])
                    </div>
                    <div class="lo-two">
                        <label class="lo-field">Points per {{ \App\Support\Money::sign() }}1 spent
                            <input type="text" inputmode="decimal" maxlength="5" wire:model.live.debounce.400ms="rules.points_per_dollar" class="cu-input" @error('rules.points_per_dollar') aria-invalid="true" @enderror>
                            @error('rules.points_per_dollar') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        </label>
                        <label class="lo-field">Welcome points
                            <input type="text" inputmode="numeric" maxlength="4" wire:model.live.debounce.400ms="rules.welcome_points" class="cu-input" @error('rules.welcome_points') aria-invalid="true" @enderror>
                            @error('rules.welcome_points') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    <small class="lo-small">Welcome points arrive when a new customer verifies their email.</small>
                    <div class="lo-line">
                        <div style="display: flex; flex-direction: column; font-size: 14px;">
                            <b>Points on food only</b>
                            <span class="eh-note">No points on tips, delivery fees or tax</span>
                        </div>
                        @include('filament.pages.switch', ['on' => $rules['food_only'], 'key' => 'food_only', 'label' => 'Points on food only'])
                    </div>
                    <label class="lo-field">Points expire
                        <select wire:model.live="rules.expiry_months" class="cu-input">
                            @foreach (\App\Filament\Pages\Loyalty::EXPIRY as $months => $label)
                                <option value="{{ $months }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <small class="lo-small">We email customers 30 days before their points expire.</small>
                    </label>
                </section>

                <section aria-labelledby="lo-birthday" class="eh-card">
                    <div class="lo-line">
                        <div>
                            <h2 id="lo-birthday">Birthday treat</h2>
                            <span class="eh-note">Sent the morning of their birthday, valid for 7 days</span>
                        </div>
                        @include('filament.pages.switch', ['on' => $rules['birthday_on'], 'key' => 'birthday_on', 'label' => 'Birthday treat on'])
                    </div>
                    @if ($rules['birthday_on'])
                        <label class="lo-field">Treat
                            <select wire:model.live="rules.birthday_treat" class="cu-input">
                                @foreach ($treats as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                </section>

                <section aria-label="Program numbers" class="lo-numbers">
                    <div><b>{{ $members }}</b><span>members</span></div>
                    <div><b>{{ $used }}</b><span>rewards used this month</span></div>
                    <div><b>{{ $unspent }}</b><span>unspent points, at most</span></div>
                </section>
            </div>

            <div class="lo-col">
                <section aria-labelledby="lo-rewards" class="eh-card">
                    <div>
                        <h2 id="lo-rewards">Rewards</h2>
                        <span class="eh-note">{{ $cost }}</span>
                    </div>
                    <div aria-hidden="true" class="lo-reward lo-reward-head"><span>Points</span><span>Reward</span><span>Worth ({{ \App\Support\Money::sign() }})</span><span></span></div>
                    @foreach ($rewards as $i => $reward)
                        <div wire:key="reward-{{ $reward['id'] ?? 'new' }}-{{ $i }}" style="display: flex; flex-direction: column; gap: 4px;">
                            <div class="lo-reward">
                                <input type="text" inputmode="numeric" maxlength="6" wire:model.live.debounce.400ms="rewards.{{ $i }}.points" aria-label="Points needed for reward {{ $i + 1 }}" class="cu-input" @error("rewards.{$i}.points") aria-invalid="true" @enderror>
                                <input type="text" maxlength="60" wire:model.live.debounce.400ms="rewards.{{ $i }}.name" aria-label="Name of reward {{ $i + 1 }}" placeholder="Free drink" class="cu-input" @error("rewards.{$i}.name") aria-invalid="true" @enderror>
                                <input type="text" inputmode="decimal" maxlength="7" wire:model.live.debounce.400ms="rewards.{{ $i }}.value" aria-label="Value of reward {{ $i + 1 }} in dollars" class="cu-input" @error("rewards.{$i}.value") aria-invalid="true" @enderror>
                                @if (count($rewards) > 1)
                                    <button type="button" wire:click="removeReward({{ $i }})" aria-label="Remove {{ $reward['name'] ?: 'reward '.($i + 1) }}" class="lo-remove">×</button>
                                @endif
                            </div>
                            @foreach (['points', 'name', 'value'] as $part)
                                @error("rewards.{$i}.{$part}") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                            @endforeach
                        </div>
                    @endforeach
                    <small class="lo-small">A reward takes its worth off the food on an order.</small>
                    @if (count($rewards) < \App\Filament\Pages\Loyalty::MAX_REWARDS)
                        <button type="button" wire:click="addReward" class="cu-btn" style="align-self: flex-start; border-style: dashed;">+ Add reward</button>
                    @endif
                </section>

                <aside aria-label="Customer preview" class="lo-preview">
                    <span class="lo-preview-label">Customer preview · account page</span>
                    <div>
                        <span style="display: flex; align-items: baseline; gap: 8px;"><b class="lo-points">{{ $preview['points'] }}</b><span style="color: #CFC4B4;">points</span></span>
                        <div aria-hidden="true" class="lo-bar"><div style="width: {{ $preview['percent'] }}%;"></div></div>
                        <span style="font-size: 14px;">{{ $preview['next'] }}</span>
                        <span style="font-size: 13px; color: #CFC4B4;">{{ $preview['earn'] }}</span>
                    </div>
                </aside>
            </div>
        </div>

        <div class="lo-save">
            <span class="eh-note" style="flex: 1;">{{ $summary }}</span>
            @if ($errors->any())
                <span role="alert" class="cu-error" style="font-weight: 700;">Fix the highlighted fields</span>
            @elseif ($dirty)
                <span style="font-size: 13px; font-weight: 700; color: #7A4B06;">Unsaved changes</span>
            @endif
            <button type="submit" class="cu-btn lo-submit" wire:loading.attr="disabled" wire:target="save">Save changes</button>
        </div>
    </form>
</x-filament-panels::page>
