<x-filament-panels::page>
    <div class="lo">
        <div @class(['lo-cols' => $canEdit, 'lo-col' => ! $canEdit])>
            <div class="lo-col">
                <section aria-label="Booking numbers" class="lo-numbers" style="grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));">
                    @foreach ($stats as $label => $value) <div><b>{{ $value }}</b><span>{{ $label }}</span></div> @endforeach
                </section>

                <section aria-labelledby="re-bookings" class="eh-card">
                    <div class="lo-line" style="flex-wrap: wrap;"><h2 id="re-bookings">Bookings</h2><span class="eh-note">{{ $dayLabel }}</span></div>
                    <div role="group" aria-label="Day" class="eh-chips" style="flex-wrap: wrap; gap: 6px;">
                        @foreach ($days as $d)
                            <button type="button" class="eh-chip" wire:click="pickDay('{{ $d['date'] }}')" aria-pressed="{{ $day === $d['date'] ? 'true' : 'false' }}">{{ $d['label'] }}</button>
                        @endforeach
                        <input type="date" wire:model.live="day" aria-label="Another day" class="cu-input" style="width: auto; min-height: 40px; padding-block: 6px;">
                    </div>

                    <div>
                        @forelse ($bookings as $b)
                            <div class="re-row" wire:key="booking-{{ $b['id'] }}">
                                <b>{{ $b['time'] }}</b>
                                <div class="re-main">
                                    <span><b>{{ $b['name'] }}</b> · {{ $b['details'] }}</span>
                                    @if ($b['note']) <span class="eh-note">{{ $b['note'] }}</span> @endif
                                    @if ($b['hold'])
                                        <span class="re-line"><span class="cu-tag or-{{ $b['hold'][1] }}">{{ $b['hold'][0] }}</span><small class="lo-small">{{ $b['card'] }}{{ $b['canRelease'] ? ' · '.$b['fee'].' if no-show' : '' }}</small></span>
                                    @endif

                                    @php($question = str($asking)->endsWith('-'.$b['id']) ? (string) str($asking)->before('-') : '')
                                    @if ($question === 'charge' && $b['canCharge'])
                                        <div role="alertdialog" aria-label="Confirm charge" class="cu-confirm"><span>Charge {{ $b['fee'] }} to {{ $b['card'] }}? The guest gets an email receipt.</span><div><button type="button" wire:click="charge({{ $b['id'] }})" wire:loading.attr="disabled" class="cu-btn cu-red">Charge {{ $b['fee'] }}</button><button type="button" wire:click="ask('')" class="cu-btn">Keep</button></div></div>
                                    @elseif ($question === 'release' && ($b['canRelease'] || $b['canCharge']))
                                        <div role="alertdialog" aria-label="Confirm release" class="cu-confirm"><span>{{ $b['canCharge'] ? 'Waive the fee' : 'Release the hold' }} on {{ $b['card'] }}? You can’t charge a no-show fee after this.</span><div><button type="button" wire:click="release({{ $b['id'] }})" wire:loading.attr="disabled" class="cu-btn cu-dark">{{ $b['canCharge'] ? 'Waive fee' : 'Release hold' }}</button><button type="button" wire:click="ask('')" class="cu-btn">Keep</button></div></div>
                                    @elseif ($question === 'cancel' && $b['canCancel'])
                                        <div role="alertdialog" aria-label="Confirm cancel" class="cu-confirm"><span>Cancel {{ $b['name'] }}’s booking? Call them too, because we don’t email them.</span><div><button type="button" wire:click="cancelBooking({{ $b['id'] }})" class="cu-btn cu-red">Cancel booking</button><button type="button" wire:click="ask('')" class="cu-btn">Keep</button></div></div>
                                    @elseif ($question === 'noshow' && $b['canNoShow'])
                                        <div role="alertdialog" aria-label="Confirm no-show" class="cu-confirm"><span>Mark {{ $b['name'] }} as a no-show? This frees the table and charges nothing by itself.</span><div><button type="button" wire:click="move({{ $b['id'] }}, 'no_show')" class="cu-btn cu-red">No-show</button><button type="button" wire:click="ask('')" class="cu-btn">Keep</button></div></div>
                                    @else
                                        <span class="re-line">
                                            @if ($b['canSeat']) <button type="button" wire:click="move({{ $b['id'] }}, 'seated')" class="cu-btn">Seat</button> @endif
                                            @if ($b['canFinish']) <button type="button" wire:click="move({{ $b['id'] }}, 'completed')" class="cu-btn">Finished</button> @endif
                                            @if ($b['canNoShow']) <button type="button" wire:click="ask('noshow-{{ $b['id'] }}')" class="cu-btn">No-show</button> @endif
                                            @if ($b['canCharge']) <button type="button" wire:click="ask('charge-{{ $b['id'] }}')" class="cu-btn cu-red">Charge {{ $b['fee'] }}</button><button type="button" wire:click="ask('release-{{ $b['id'] }}')" class="cu-btn">Waive</button> @endif
                                            @if ($b['canRelease']) <button type="button" wire:click="ask('release-{{ $b['id'] }}')" class="op-link">Release hold</button> @endif
                                            @if ($b['canCancel']) <button type="button" wire:click="ask('cancel-{{ $b['id'] }}')" class="op-link">Cancel booking</button> @endif
                                        </span>
                                    @endif
                                </div>
                                <span class="cu-tag or-{{ $b['tone'] }}">{{ $b['status'] }}</span>
                            </div>
                        @empty
                            <p class="eh-note" style="padding: 16px 0;">No bookings for this day yet.</p>
                        @endforelse
                    </div>
                    @if ($holds) <span class="eh-note" style="font-weight: 700; color: #7A4B06;">{{ $holds }}</span> @endif
                </section>

                @if ($canEdit)
                    <section aria-labelledby="re-private" class="eh-card">
                        <div class="lo-line"><h2 id="re-private">Private dining enquiries</h2>@if ($newEnquiries) <span class="eh-note eh-down">{{ $newEnquiries }} new</span> @endif</div>
                        @forelse ($enquiries as $q)
                            <div class="re-enquiry" wire:key="enquiry-{{ $q->id }}">
                                <span class="re-main"><span><b>{{ $q->name }}</b>{{ $q->event_date ? ' · '.$q->event_date->format('D, M j') : '' }}{{ $q->guests ? ' · '.$q->guests.' guests' : '' }}</span><span class="eh-note" style="overflow-wrap: anywhere;">{{ $q->message }}</span></span>
                                <span class="cu-tag or-{{ $q->handled_at ? 'good' : 'bad' }}">{{ $q->handled_at ? 'Replied' : 'New' }}</span>
                                @unless ($q->handled_at)
                                    <a href="mailto:{{ rawurlencode((string) $q->email) }}?subject={{ rawurlencode('Your event at Ember House') }}" class="op-link" style="display: inline-flex; align-items: center;">Reply</a>
                                    <button type="button" wire:click="markReplied({{ $q->id }})" class="cu-btn">Mark replied</button>
                                @endunless
                            </div>
                        @empty
                            <span class="eh-note">None yet. They come from the Contact page, under “Catering and events”.</span>
                        @endforelse
                    </section>
                @endif
            </div>

            @if ($canEdit)
                <div class="lo-col">
                    <section aria-labelledby="re-rules" class="eh-card">
                        <div class="lo-line">
                            <div><h2 id="re-rules">Booking rules</h2><span class="eh-note">{{ $rules['online'] ? 'Customers can book on the website' : 'Online booking is off. The website asks guests to call.' }}</span></div>
                            @include('filament.pages.switch', ['on' => $rules['online'], 'key' => 'online', 'label' => 'Online booking on'])
                        </div>
                        <div class="lo-two">
                            @foreach (\App\Filament\Pages\Reservations::CHOICES as $key => $choice)
                                <label class="lo-field">{{ $choice['label'] }}
                                    <select wire:model.live="rules.{{ $key }}" class="cu-input">
                                        @foreach ($choice['options'] as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                        <div class="lo-line">
                            <div style="display: flex; flex-direction: column; font-size: 14px;"><b>Hold a card for big groups</b><span class="eh-note">{{ $stripe ? 'Charged only for a no-show' : 'Starts working once Stripe is connected' }}</span></div>
                            @include('filament.pages.switch', ['on' => $rules['card_hold'], 'key' => 'card_hold', 'label' => 'Hold a card for big groups'])
                        </div>
                        @if ($rules['card_hold'])
                            <div class="lo-two">
                                <label class="lo-field">For
                                    <select wire:model.live="rules.card_hold_from" class="cu-input">
                                        @foreach (\App\Filament\Pages\Reservations::CARD_FROM as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                                    </select>
                                </label>
                                <label class="lo-field">No-show fee per guest ({{ \App\Support\Money::sign() }})
                                    <input type="text" inputmode="decimal" maxlength="6" wire:model.live.debounce.400ms="rules.no_show_fee_per_guest" class="cu-input" @error('rules.no_show_fee_per_guest') aria-invalid="true" @enderror>
                                    @error('rules.no_show_fee_per_guest') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                                </label>
                            </div>
                            <small class="lo-small">A new fee applies to new bookings only.</small>
                        @endif
                    </section>

                    <section aria-labelledby="re-tables" class="eh-card" style="gap: 4px;">
                        <div class="lo-line"><h2 id="re-tables">Tables</h2><span class="eh-note">{{ $seats }} seats in total</span></div>
                        @foreach ($rules['tables'] as $i => $table)
                            <div class="re-table" wire:key="table-{{ $i }}">
                                <span style="flex: 1;">{{ $table['name'] }}</span><span class="eh-note">{{ $table['seats'] * $table['count'] }} seats</span>
                                <span role="group" aria-label="{{ $table['name'] }}" class="op-stepper"><button type="button" wire:click="changeTable({{ $i }}, -1)" aria-label="Fewer">−</button><strong>{{ $table['count'] }}</strong><button type="button" wire:click="changeTable({{ $i }}, 1)" aria-label="More">+</button></span>
                            </div>
                        @endforeach
                        <div class="re-table" style="border: none;">
                            <span style="flex: 1; display: flex; flex-direction: column;"><b>Online guests per time slot</b><span class="eh-note">Online bookings stop once {{ $rules['per_slot'] }} guests are booked in the same {{ $rules['slot_minutes'] }}-minute slot. The rest stay free for walk-ins.</span></span>
                            <span role="group" aria-label="Online guests per time slot" class="op-stepper"><button type="button" wire:click="changePerSlot(-1)" aria-label="Fewer">−</button><strong>{{ $rules['per_slot'] }}</strong><button type="button" wire:click="changePerSlot(1)" aria-label="More">+</button></span>
                        </div>
                        @error('rules.per_slot') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </section>

                    <section aria-labelledby="re-blocked" class="eh-card" style="gap: 4px;">
                        <div class="lo-line"><h2 id="re-blocked">No online bookings on</h2>@unless ($addingBlock) <button type="button" wire:click="$set('addingBlock', true)" class="op-link">+ Add date</button> @endunless</div>
                        @foreach ($rules['blocked'] as $i => $x)
                            <div class="op-holiday" wire:key="block-{{ $x['date'] }}"><b>{{ \Carbon\CarbonImmutable::parse($x['date'])->format('M j') }}</b><span style="flex: 1; color: #5C5348;">{{ $x['reason'] }}</span><button type="button" wire:click="removeBlock({{ $i }})" aria-label="Unblock {{ $x['date'] }}" class="op-link">Remove</button></div>
                        @endforeach
                        @if ($addingBlock)
                            <form wire:submit="addBlock" class="cu-points">
                                <div class="lo-two">
                                    <label class="lo-field">Date <input type="date" wire:model="block.date" class="cu-input"> @error('block.date') <span role="alert" class="cu-error">{{ $message }}</span> @enderror</label>
                                    <label class="lo-field">Reason <input type="text" wire:model="block.reason" maxlength="80" placeholder="Private event" class="cu-input"> @error('block.reason') <span role="alert" class="cu-error">{{ $message }}</span> @enderror</label>
                                </div>
                                <div style="display: flex; gap: 8px;"><button type="submit" class="cu-btn cu-dark">Add</button><button type="button" wire:click="cancelBlock" class="cu-btn">Cancel</button></div>
                            </form>
                        @elseif ($rules['blocked'] === [])
                            <span class="eh-note">No dates blocked. Days you’re closed are in Hours & delivery.</span>
                        @endif
                    </section>
                </div>
            @endif
        </div>

        @if ($canEdit)
            <div class="lo-save">
                <span class="eh-note" style="flex: 1 1 300px;">{{ $summary }}</span>
                @if ($errors->any()) <span role="alert" class="cu-error" style="font-weight: 700;">Fix the highlighted fields</span>
                @elseif ($dirty) <span style="font-size: 13px; font-weight: 700; color: #7A4B06;">Unsaved changes</span> @endif
                <button type="button" wire:click="save" class="cu-btn lo-submit" wire:loading.attr="disabled" wire:target="save">Save changes</button>
            </div>
        @endif
    </div>
</x-filament-panels::page>
