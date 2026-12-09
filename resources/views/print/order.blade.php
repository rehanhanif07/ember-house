<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $order['number'] }} · {{ $kind === 'ticket' ? 'Kitchen ticket' : 'Receipt' }}</title>
    <style>
        /* 80 mm receipt paper: about 72 mm can be printed on. */
        @page { size: 80mm auto; margin: 4mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #000; background: #fff; font: 13px/1.35 ui-monospace, 'Cascadia Mono', Menlo, Consolas, monospace; font-variant-numeric: tabular-nums; }
        .slip { width: 72mm; margin: 0 auto; padding: 4mm 0; }
        .slip + .slip { break-before: page; page-break-before: always; }
        .center { text-align: center; }
        .big { font-size: 22px; font-weight: 700; }
        .huge { font-size: 30px; font-weight: 800; letter-spacing: 1px; }
        .bold { font-weight: 700; }
        .small { font-size: 11px; }
        hr { border: none; border-top: 1px dashed #000; margin: 8px 0; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .row > :first-child { min-width: 0; overflow-wrap: anywhere; }
        .row > :last-child { white-space: nowrap; }
        ul { list-style: none; margin: 0; padding: 0; }
        li { margin: 0 0 6px; }
        .sub { padding-left: 14px; font-size: 12px; }
        .alert { margin: 8px 0; padding: 6px 8px; border: 2px solid #000; font-weight: 800; text-transform: uppercase; }
        .inverse { padding: 4px 6px; background: #000; color: #fff; font-weight: 800; }
        .ticket li { font-size: 18px; font-weight: 700; margin-bottom: 8px; }
        .ticket .sub { font-size: 15px; font-weight: 500; }
        .ticket .note { font-size: 15px; font-weight: 700; font-style: italic; }
        .bar { display: flex; justify-content: center; gap: 8px; padding: 12px; background: #F7F1E8; font-family: system-ui, sans-serif; }
        .bar button { min-height: 40px; padding: 0 18px; border-radius: 999px; border: 1.5px solid #1C1A17; background: #fff; font: 700 14px system-ui, sans-serif; cursor: pointer; }
        .bar button:first-child { background: #E85D2A; border-color: #E85D2A; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" onclick="window.print()">Print</button>
        <button type="button" onclick="window.close()">Close</button>
    </div>

    @if ($kind === 'receipt' || $kind === 'both')
        <section class="slip" aria-label="Receipt">
            <div class="center">
                <div class="big">{{ $restaurant['name'] }}</div>
                <div class="small">{{ $restaurant['address'] }}<br>{{ $restaurant['cityLine'] }}<br>{{ $restaurant['phone'] }}</div>
            </div>
            <hr>
            @if ($order['cancelled']) <div class="center inverse">CANCELLED</div> @endif
            <div class="row"><span class="big">{{ $order['number'] }}</span><span class="bold">{{ $order['type'] }}</span></div>
            <div class="small">{{ $order['placed'] }}</div>
            <div class="bold">{{ $order['when'] }}</div>
            <hr>
            <div class="bold">{{ $order['customer'] }}</div>
            <div>{{ $order['phone'] }}</div>
            @if ($order['address']) <div>{{ $order['address'] }}</div> @endif
            @if ($order['riderNote']) <div class="small">Note: {{ $order['riderNote'] }}</div> @endif
            <hr>
            <ul>
                @foreach ($order['items'] as $item)
                    <li>
                        <div class="row"><span>{{ $item['qty'] }} × {{ $item['name'] }}</span><span>{{ $item['total'] }}</span></div>
                        @foreach ($item['choices'] as $choice) <div class="sub">{{ $choice }}</div> @endforeach
                        @if ($item['note']) <div class="sub">“{{ $item['note'] }}”</div> @endif
                    </li>
                @endforeach
            </ul>
            <hr>
            @foreach ($order['lines'] as [$label, $amount])
                <div class="row"><span>{{ $label }}</span><span>{{ $amount }}</span></div>
            @endforeach
            <div class="row big" style="margin-top: 4px;"><span>Total</span><span>{{ $order['total'] }}</span></div>
            @if ($order['taxNote']) <div class="small" style="text-align: right;">{{ $order['taxNote'] }}</div> @endif
            <div class="{{ $order['paid'] ? 'bold' : 'inverse' }}" style="margin-top: 6px;">{{ $order['payment'] }}</div>
            @if ($order['allergy']) <div class="alert">Allergy: {{ $order['allergy'] }}</div> @endif
            <hr>
            <div class="center small">Thank you for ordering from {{ $restaurant['name'] }}!</div>
        </section>
    @endif

    @if ($kind === 'ticket' || $kind === 'both')
        <section class="slip ticket" aria-label="Kitchen ticket">
            @if ($order['cancelled']) <div class="center inverse">CANCELLED · DO NOT COOK</div> @endif
            <div class="center huge">{{ $order['number'] }}</div>
            <div class="row bold" style="font-size: 16px;"><span>{{ $order['type'] }} · {{ $order['firstName'] }}</span><span>{{ $order['when'] === 'ASAP' ? 'ASAP' : '' }}</span></div>
            @if ($order['when'] !== 'ASAP') <div class="bold">{{ $order['when'] }}</div> @endif
            @if ($order['due']) <div class="bold">Ready by {{ $order['due'] }}</div> @endif
            @if ($order['allergy']) <div class="alert">⚠ Allergy: {{ $order['allergy'] }}</div> @endif
            <hr>
            <ul>
                @foreach ($order['items'] as $item)
                    <li>
                        {{ $item['qty'] }} × {{ $item['name'] }}
                        @foreach ($item['choices'] as $choice) <div class="sub">– {{ $choice }}</div> @endforeach
                        @if ($item['note']) <div class="sub note">“{{ $item['note'] }}”</div> @endif
                    </li>
                @endforeach
            </ul>
            <hr>
            <div class="small">Printed {{ now(config('ember.timezone'))->format('g:i a') }}</div>
        </section>
    @endif

    <script>
        // Opens the print window straight away. In the board's hidden frame, the page is removed afterwards.
        window.addEventListener('load', function () {
            window.print();
            @if ($autoClose)
                window.addEventListener('afterprint', function () { window.close(); });
            @endif
        });
    </script>
</body>
</html>
