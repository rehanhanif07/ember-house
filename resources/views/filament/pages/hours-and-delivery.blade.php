<x-filament-panels::page>
    <div class="lo">
        <div class="lo-cols">
            <div class="lo-col">
                <section aria-labelledby="op-hours" class="eh-card" style="gap: 4px;">
                    <h2 id="op-hours" style="margin-bottom: 8px;">Opening hours</h2>
                    @foreach (\App\Filament\Pages\HoursAndDelivery::DAYS as $n => $day)
                        <div class="op-day" wire:key="day-{{ $n }}">
                            <b>{{ $day }}</b>
                            @include('filament.pages.switch', ['on' => $ops['week'][$n]['open'], 'key' => 'day.'.$n, 'label' => $day.' open'])
                            @if ($ops['week'][$n]['open'])
                                <select wire:model.live="ops.week.{{ $n }}.from" aria-label="{{ $day }} opens" class="cu-input">
                                    @foreach ($opening as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                                </select>
                                <span>to</span>
                                <select wire:model.live="ops.week.{{ $n }}.to" aria-label="{{ $day }} closes" class="cu-input">
                                    @foreach ($closing as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                                </select>
                            @else
                                <span>Closed all day</span>
                            @endif
                        </div>
                    @endforeach
                </section>

                <section aria-labelledby="op-holidays" class="eh-card" style="gap: 4px;">
                    <div class="lo-line">
                        <h2 id="op-holidays">Holiday hours</h2>
                        @unless ($addingHoliday)
                            <button type="button" wire:click="$set('addingHoliday', true)" class="op-link">+ Add holiday</button>
                        @endunless
                    </div>
                    @forelse ($holidays as $i => $h)
                        <div class="op-holiday" wire:key="holiday-{{ $h['date'] }}">
                            <span style="flex: 1;"><b>{{ $h['name'] }}</b> · {{ $h['date'] }}</span>
                            <span style="color: #5C5348;">{{ $h['hours'] }}</span>
                            <button type="button" wire:click="removeHoliday({{ $i }})" aria-label="Remove {{ $h['name'] }}" class="op-link">Remove</button>
                        </div>
                    @empty
                        @unless ($addingHoliday) <span class="eh-note">No holidays set. The usual hours apply every week.</span> @endunless
                    @endforelse
                    @if ($addingHoliday)
                        <form wire:submit="addHoliday" class="cu-points" style="margin-top: 8px;">
                            <div class="lo-two">
                                <label class="lo-field">Name
                                    <input type="text" wire:model="holiday.name" maxlength="40" placeholder="Christmas Day" class="cu-input" @error('holiday.name') aria-invalid="true" @enderror>
                                    @error('holiday.name') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                                </label>
                                <label class="lo-field">Date
                                    <input type="date" wire:model="holiday.date" class="cu-input" @error('holiday.date') aria-invalid="true" @enderror>
                                    @error('holiday.date') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                                </label>
                            </div>
                            <div class="op-day" style="border: none;">
                                <b>Open</b>
                                @include('filament.pages.switch', ['on' => $holiday['open'], 'key' => 'holiday', 'label' => 'Open on this day'])
                                @if ($holiday['open'])
                                    <select wire:model="holiday.from" aria-label="Opens" class="cu-input">
                                        @foreach ($opening as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                                    </select>
                                    <span>to</span>
                                    <select wire:model="holiday.to" aria-label="Closes" class="cu-input">
                                        @foreach ($closing as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                                    </select>
                                @else
                                    <span>Closed all day</span>
                                @endif
                            </div>
                            <div style="display: flex; gap: 8px;">
                                <button type="submit" class="cu-btn cu-dark">Add</button>
                                <button type="button" wire:click="cancelHoliday" class="cu-btn">Cancel</button>
                            </div>
                        </form>
                    @endif
                </section>
            </div>

            <div class="lo-col">
                <section aria-labelledby="op-slots" class="eh-card">
                    <h2 id="op-slots">Ordering and time slots</h2>
                    @include('filament.pages.ops-choice', ['key' => 'delivery_slot', 'label' => 'Delivery slot length'])
                    @include('filament.pages.ops-choice', ['key' => 'pickup_slot', 'label' => 'Pickup slot length'])
                    <div class="lo-line">
                        <span style="font-size: 14px; font-weight: 500;">Scheduled orders per half hour</span>
                        <span role="group" aria-label="Scheduled orders per half hour" class="op-stepper">
                            <button type="button" wire:click="changeLimit(-1)" aria-label="Fewer orders">−</button>
                            <strong>{{ $ops['per_window'] }}</strong>
                            <button type="button" wire:click="changeLimit(1)" aria-label="More orders">+</button>
                        </span>
                    </div>
                    @include('filament.pages.ops-choice', ['key' => 'notice', 'label' => 'Minimum notice for scheduled orders'])
                    @include('filament.pages.ops-choice', ['key' => 'last_order_before', 'label' => 'Last online order before closing'])
                    <small class="lo-small">Online orders stop at 11:45 pm, even when you close later.</small>
                    <div class="op-large">
                        @include('filament.pages.ops-money', ['key' => 'large_amount', 'label' => 'Large order over ('.\App\Support\Money::sign().')'])
                        @include('filament.pages.ops-choice', ['key' => 'large_hours', 'label' => 'Large order notice'])
                    </div>
                </section>

                <section aria-labelledby="op-area" class="eh-card">
                    <h2 id="op-area">Delivery area</h2>
                    <div class="op-three">
                        <label class="lo-field">Restaurant latitude
                            <input type="text" inputmode="decimal" maxlength="12" wire:model.live.debounce.400ms="ops.lat" placeholder="31.5204" class="cu-input" @error('ops.lat') aria-invalid="true" @enderror>
                        </label>
                        <label class="lo-field">Restaurant longitude
                            <input type="text" inputmode="decimal" maxlength="12" wire:model.live.debounce.400ms="ops.lng" placeholder="74.3587" class="cu-input" @error('ops.lng') aria-invalid="true" @enderror>
                        </label>
                    </div>
                    @error('ops.lat') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    @error('ops.lng') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <div class="lo-line">
                        <button type="button" wire:click="findPin" wire:loading.attr="disabled" wire:target="findPin" class="op-link">Find from our address</button>
                        @if (is_numeric($ops['lat']) && is_numeric($ops['lng']))
                            <a href="https://www.openstreetmap.org/?mlat={{ $ops['lat'] }}&amp;mlon={{ $ops['lng'] }}#map=18/{{ $ops['lat'] }}/{{ $ops['lng'] }}" target="_blank" rel="noreferrer" class="op-link">Check the pin on OpenStreetMap</a>
                        @endif
                    </div>
                    <small class="lo-small">The pin also places the map on the Contact page.</small>

                    <div class="op-group">
                        <span>Distances in</span>
                        <div role="group" aria-label="Distances in" class="eh-chips" style="gap: 6px;">
                            <button type="button" class="eh-chip" wire:click="setUnit('mi')" aria-pressed="{{ $ops['unit'] === 'mi' ? 'true' : 'false' }}">Miles</button>
                            <button type="button" class="eh-chip" wire:click="setUnit('km')" aria-pressed="{{ $ops['unit'] === 'km' ? 'true' : 'false' }}">Kilometres</button>
                        </div>
                    </div>

                    <div class="op-group">
                        <span>Delivery fee by distance</span>
                        @if ($ops['bands'] !== [])
                            <div aria-hidden="true" class="op-band lo-reward-head"><span>Up to ({{ $ops['unit'] }})</span><span>Fee ({{ \App\Support\Money::sign() }})</span><span></span></div>
                        @endif
                        @foreach ($ops['bands'] as $i => $band)
                            <div class="op-band" wire:key="band-{{ $i }}">
                                <input type="text" inputmode="decimal" maxlength="5" wire:model.live.debounce.400ms="ops.bands.{{ $i }}.upto" aria-label="Band {{ $i + 1 }}: up to how many {{ $ops['unit'] === 'mi' ? 'miles' : 'kilometres' }}" class="cu-input" @error("ops.bands.{$i}.upto") aria-invalid="true" @enderror>
                                <input type="text" inputmode="decimal" maxlength="7" wire:model.live.debounce.400ms="ops.bands.{{ $i }}.fee" aria-label="Band {{ $i + 1 }}: delivery fee" placeholder="0.00" class="cu-input" @error("ops.bands.{$i}.fee") aria-invalid="true" @enderror>
                                <button type="button" wire:click="removeBand({{ $i }})" aria-label="Remove band {{ $i + 1 }}" class="lo-remove">✕</button>
                            </div>
                            @error("ops.bands.{$i}.upto") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                            @error("ops.bands.{$i}.fee") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        @endforeach
                        @if (count($ops['bands']) < 8)
                            <button type="button" wire:click="addBand" class="op-link" style="align-self: flex-start;">+ Add distance band</button>
                        @endif
                    </div>
                    <small class="lo-small">
                        @if ($ops['bands'] === [])
                            No bands: every delivery costs the delivery fee below, and the ZIP code list decides where you deliver.
                        @else
                            Distance is a straight line from the pin. Beyond the last band, customers can’t order delivery. If we can’t find an address on the map, the ZIP code list decides and the highest fee is charged.
                        @endif
                    </small>
                    <label class="lo-field">ZIP codes you deliver to
                        <textarea wire:model.live.debounce.400ms="ops.zips" rows="2" placeholder="62701, 62702, 62703" class="cu-input" @error('ops.zips') aria-invalid="true" @enderror></textarea>
                        @error('ops.zips') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        <small class="lo-small">Leave empty to deliver anywhere.{{ $ops['bands'] === [] ? '' : ' With distance bands, this list is used only for addresses we can’t find on the map.' }}</small>
                    </label>
                </section>

                <section aria-labelledby="op-delivery" class="eh-card">
                    <h2 id="op-delivery">Prices, tax and fees</h2>
                    <label class="lo-field" style="max-width: 200px;">Currency sign
                        <input type="text" maxlength="4" wire:model.live.debounce.400ms="ops.currency" placeholder="$" class="cu-input" @error('ops.currency') aria-invalid="true" @enderror>
                        @error('ops.currency') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                        <small class="lo-small">Shown before every price on the website, emails and admin. Card payments are still charged in {{ strtoupper(config('cashier.currency', 'usd')) }}.</small>
                    </label>
                    <div class="op-three">
                        @include('filament.pages.ops-money', ['key' => 'delivery_fee', 'label' => ($ops['bands'] === [] ? 'Delivery fee (' : 'Delivery fee without bands (').\App\Support\Money::sign().')'])
                        @include('filament.pages.ops-money', ['key' => 'free_over', 'label' => 'Free delivery over ('.\App\Support\Money::sign().')'])
                        @include('filament.pages.ops-money', ['key' => 'min_order', 'label' => 'Minimum order ('.\App\Support\Money::sign().')'])
                        @include('filament.pages.ops-money', ['key' => 'tax', 'label' => 'Sales tax (%)'])
                        @include('filament.pages.ops-money', ['key' => 'service_fee', 'label' => 'Service fee ('.\App\Support\Money::sign().')'])
                    </div>
                    <small class="lo-small">The minimum is for delivery orders only.</small>
                </section>
            </div>
        </div>

        <div class="lo-save">
            <span class="eh-note" style="flex: 1 1 300px;">{{ $summary }}</span>
            @if ($errors->any())
                <span role="alert" class="cu-error" style="font-weight: 700;">Fix the highlighted fields</span>
            @elseif ($dirty)
                <span style="font-size: 13px; font-weight: 700; color: #7A4B06;">Unsaved changes</span>
            @endif
            <button type="button" wire:click="save" class="cu-btn lo-submit" wire:loading.attr="disabled" wire:target="save">Save changes</button>
        </div>
    </div>
</x-filament-panels::page>
