{{-- Tables and inline styles: many email apps ignore anything else. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your Ember House order {{ $order->number }}</title>
</head>
<body style="margin: 0; padding: 0; background: #F7F1E8; font-family: 'DM Sans', Arial, sans-serif; color: #1C1A17;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #F7F1E8;">
<tr><td align="center" style="padding: 24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 560px; background: #FFFFFF; border: 1px solid #EADFCF; border-radius: 20px; overflow: hidden;">
    <tr><td style="background: #1C1A17; color: #F7F1E8; padding: 24px 28px; font-family: Georgia, serif; font-size: 24px; font-weight: bold;">Ember House</td></tr>
    <tr><td style="padding: 28px;">
        <h1 style="margin: 0 0 8px; font-family: Georgia, serif; font-size: 28px; line-height: 1.2;">Thanks, {{ $firstName }}!</h1>
        <p style="margin: 0 0 20px; font-size: 16px; line-height: 1.5; color: #5C5348;">We’ve got your order <strong style="color: #1C1A17;">{{ $order->number }}</strong>.</p>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #F7F1E8; border-radius: 14px; font-size: 15px; line-height: 1.5;">
            <tr><td style="padding: 16px 18px;">
                <strong>{{ $whenLabel }}</strong><br>{{ $when }}<br><br>
                <strong>{{ $whereLabel }}</strong><br>{{ $where }}<br><br>
                <strong>Payment</strong><br>{{ $payment }}
            </td></tr>
        </table>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top: 20px; font-size: 15px; line-height: 1.45;">
            @foreach ($order->items as $item)
                <tr>
                    <td style="padding: 10px 12px 10px 0; border-bottom: 1px solid #F0E6D8;">
                        <strong>{{ $item->quantity }} × {{ $item->name }}</strong>
                        @if ($item->choiceSummary())
                            <br><span style="font-size: 13px; color: #5C5348;">{{ $item->choiceSummary() }}</span>
                        @endif
                        @if ($item->note)
                            <br><span style="font-size: 13px; color: #5C5348;">Note: {{ $item->note }}</span>
                        @endif
                    </td>
                    <td align="right" valign="top" style="padding: 10px 0; border-bottom: 1px solid #F0E6D8; white-space: nowrap;">{{ $amount($item->line_total) }}</td>
                </tr>
            @endforeach
        </table>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top: 12px; font-size: 15px; color: #5C5348;">
            @foreach ($totals as $label => $value)
                <tr><td style="padding: 3px 0;">{{ $label }}</td><td align="right" style="padding: 3px 0;">{{ $value }}</td></tr>
            @endforeach
            <tr>
                <td style="padding-top: 10px; font-size: 18px; font-weight: bold; color: #1C1A17;">Total</td>
                <td align="right" style="padding-top: 10px; font-size: 22px; font-weight: bold; color: #1C1A17;">{{ $total }}</td>
            </tr>
            @if ($taxNote ?? null)
                <tr><td colspan="2" align="right" style="padding-top: 4px; font-size: 13px; color: #6B5F52;">{{ $taxNote }}</td></tr>
            @endif
        </table>

        <table role="presentation" cellpadding="0" cellspacing="0" style="margin: 26px 0 20px;">
            <tr><td style="background: #E85D2A; border-radius: 999px;"><a href="{{ $url }}" style="display: inline-block; padding: 15px 28px; color: #1C1A17; font-size: 16px; font-weight: bold; text-decoration: none;">Track your order</a></td></tr>
        </table>
        <p style="margin: 0; font-size: 14px; line-height: 1.5; color: #5C5348;">Something wrong, or an allergy we should know about? Call us at {{ $phone }} as soon as you can.</p>
    </td></tr>
</table>
<p style="margin: 16px 0 0; font-size: 12px; color: #6B5F52;">Ember House · {{ config('ember.address') }}</p>
</td></tr>
</table>
</body>
</html>
