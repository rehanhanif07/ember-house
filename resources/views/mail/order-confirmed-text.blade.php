Thanks, {!! $firstName !!}! We’ve got your order {!! $order->number !!}.

{!! $whenLabel !!}: {!! $when !!}
{!! $whereLabel !!}: {!! $where !!}
Payment: {!! $payment !!}

@foreach ($order->items as $item)
{!! $item->quantity !!} × {!! $item->name !!} - {!! $amount($item->line_total) !!}
@if ($item->choiceSummary())
   {!! $item->choiceSummary() !!}
@endif
@if ($item->note)
   Note: {!! $item->note !!}
@endif
@endforeach

@foreach ($totals as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
Total: {!! $total !!}
@if ($taxNote ?? null)
{!! $taxNote !!}
@endif

Track your order: {!! $url !!}

Something wrong, or an allergy we should know about? Call us at {!! $phone !!} as soon as you can.
