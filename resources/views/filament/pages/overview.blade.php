@php
    use App\Reports\SalesOverview;
@endphp

<x-filament-panels::page>
    <div class="eh-overview" wire:poll.60s>
        @if ($report)
            <div class="eh-kpis">
                @foreach ($report['kpis'] as $kpi)
                    <div class="eh-card" style="gap: 6px; padding: 16px 18px;">
                        <span class="eh-kpi-label">{{ $kpi['label'] }}</span>
                        <span class="eh-kpi-value">{{ $kpi['value'] }}</span>
                        <span @class(['eh-note', 'eh-up' => $kpi['trend'] === 'up', 'eh-down' => $kpi['trend'] === 'down'])>{{ $kpi['note'] }}</span>
                    </div>
                @endforeach
            </div>

            <div class="eh-row eh-row-sales">
                <section aria-labelledby="eh-revenue" class="eh-card">
                    <div>
                        <h2 id="eh-revenue">Daily revenue</h2>
                        <span class="eh-note">All orders, {{ $rangeLabel }} · hover a bar for details</span>
                    </div>
                    <div class="eh-chart">
                        <div aria-hidden="true" class="eh-axis">
                            @foreach ([1, 0.5, 0] as $part)
                                <span>{{ SalesOverview::money($report['axisMax'] * $part) }}</span>
                            @endforeach
                        </div>
                        <div class="eh-plot">
                            <div class="eh-bars">
                                @foreach ($report['daily'] as $day)
                                    @php
                                        $height = $day['revenue'] > 0 ? max(2, round($day['revenue'] / $report['axisMax'] * 100, 1)) : 0;
                                        $orders = $day['orders'].' '.str('order')->plural($day['orders']);
                                    @endphp
                                    <button type="button" class="eh-bar" aria-label="{{ $day['label'] }}: {{ SalesOverview::money($day['revenue']) }}, {{ $orders }}">
                                        <span class="eh-tip" style="bottom: calc({{ min($height, 70) }}% + 8px);">
                                            <strong>{{ $day['label'] }}</strong>
                                            <span>{{ SalesOverview::money($day['revenue']) }} · {{ $orders }}</span>
                                        </span>
                                        <span class="eh-bar-fill" style="height: {{ $height }}%;"></span>
                                    </button>
                                @endforeach
                            </div>
                            <div aria-hidden="true" class="eh-ticks">
                                @foreach ($report['daily'] as $day)
                                    <span>{{ $day['tick'] }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="eh-mix" class="eh-card">
                    <div>
                        <h2 id="eh-mix">Sales by order type</h2>
                        <span class="eh-note">Share of revenue, {{ $rangeLabel }}</span>
                    </div>
                    <div aria-hidden="true" class="eh-mix-bar">
                        @foreach ($report['mix'] as $type)
                            @if ($type['amount'] > 0)
                                <span style="flex: {{ $type['amount'] }} 1 0; background: {{ $type['color'] }};"></span>
                            @endif
                        @endforeach
                    </div>
                    <ul class="eh-mix">
                        @foreach ($report['mix'] as $type)
                            <li>
                                <span class="eh-dot" style="background: {{ $type['color'] }};"></span>
                                <span style="flex: 1;">{{ $type['label'] }}</span>
                                <strong>{{ $type['percent'] }}%</strong>
                                <span class="eh-amount">{{ SalesOverview::money($type['amount']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>
        @endif

        <div @class(['eh-row', 'eh-row-detail' => $report])>
            @if ($report)
                <section aria-labelledby="eh-best" class="eh-card">
                    <h2 id="eh-best">Best sellers</h2>
                    @forelse ($report['best'] as $dish)
                        <div class="eh-best">
                            <div>
                                <span><span class="eh-rank">{{ $loop->iteration }}.</span> {{ $dish['name'] }}</span>
                                <strong>{{ number_format($dish['sold']) }} sold</strong>
                            </div>
                            <div aria-hidden="true" class="eh-track"><div style="width: {{ $dish['width'] }}%;"></div></div>
                        </div>
                    @empty
                        <span class="eh-note">Nothing sold in the {{ $rangeLabel }}.</span>
                    @endforelse
                </section>

                <section aria-labelledby="eh-busy" class="eh-card" x-data="{ tip: '' }">
                    <div>
                        <h2 id="eh-busy">Busy hours</h2>
                        <span aria-live="polite" class="eh-note" x-text="tip || 'Hover a cell to see orders per hour'">Hover a cell to see orders per hour</span>
                    </div>
                    <div class="eh-heat" style="grid-template-columns: 36px repeat({{ count($report['busy']['hours']) }}, minmax(0, 1fr));">
                        <span></span>
                        @foreach ($report['busy']['hours'] as $hour)
                            <span class="eh-hour">{{ $hour }}</span>
                        @endforeach
                        @foreach ($report['busy']['rows'] as $row)
                            <span class="eh-day">{{ $row['day'] }}</span>
                            @foreach ($row['cells'] as $cell)
                                <button
                                    type="button"
                                    aria-label="{{ $cell['tip'] }}"
                                    x-on:mouseenter="tip = $el.getAttribute('aria-label')"
                                    x-on:focus="tip = $el.getAttribute('aria-label')"
                                    x-on:mouseleave="tip = ''"
                                    x-on:blur="tip = ''"
                                    style="background: {{ $cell['color'] }};"
                                ></button>
                            @endforeach
                        @endforeach
                    </div>
                    <div class="eh-legend">
                        <span>Quiet</span>
                        <div aria-hidden="true">
                            @foreach (SalesOverview::RAMP as $color)
                                <span style="background: {{ $color }};"></span>
                            @endforeach
                        </div>
                        <span>Busiest</span>
                    </div>
                </section>
            @endif

            <section aria-labelledby="eh-attention" class="eh-card eh-attention">
                <h2 id="eh-attention">Needs attention</h2>
                @forelse ($attention as $item)
                    <div>
                        <span>{{ $item['text'] }}</span>
                        <a href="{{ $item['url'] }}">{{ $item['action'] }}</a>
                    </div>
                @empty
                    <span style="font-size: 14px;">All clear. Nothing needs you right now.</span>
                @endforelse
            </section>
        </div>
    </div>
</x-filament-panels::page>
