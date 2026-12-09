@extends('emails.layouts.logicfood')

@section('title', 'Order #' . $order['order_id'] . ' Cancelled — LogicFood')
@section('badge', 'Order Cancelled')

@section('content')
    <h1 style="margin:0 0 10px 0;font-size:22px;font-weight:900;color:#1F0A08;">
        Your Order Has Been Cancelled
    </h1>

    <p style="margin:0 0 16px 0;color:#5C3D35;">
        Hi <strong style="color:#1F0A08;">{{ $username }}</strong>,
        this email confirms that your order <strong style="color:#C8102E;">#ORD-{{ $order['order_id'] }}</strong> has been cancelled as requested.
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FFEBEE;border:1px solid #E8A3AC;margin-bottom:20px;">
        <tr>
            <td style="padding:14px 16px;font-size:13px;color:#5C3D35;">
                <p style="margin:0 0 6px 0;"><strong style="color:#1F0A08;">Order Number:</strong> #ORD-{{ $order['order_id'] }}</p>
                <p style="margin:0 0 6px 0;"><strong style="color:#1F0A08;">Order Total:</strong> ${{ number_format((float) $order['total'], 2) }} ({{ $order['payment_name'] ?? 'COD' }})</p>
                <p style="margin:0;"><strong style="color:#1F0A08;">Reason:</strong> {{ $order['cancel_reason'] ?: 'Cancelled by customer' }}</p>
            </td>
        </tr>
    </table>

    @if(($order['used_point'] ?? 0) > 0 || ($order['earned_point'] ?? 0) > 0 || $wasPaidOnline)
        <div style="background-color:#FFF8F0;border:1px solid #F3E1D3;padding:14px 16px;margin-bottom:20px;font-size:13px;color:#5C3D35;">
            <p style="margin:0 0 6px 0;font-weight:800;color:#1F0A08;">Points &amp; Refund Summary</p>
            @if(($order['used_point'] ?? 0) > 0)
                <p style="margin:0 0 4px 0;">• <strong>{{ number_format($order['used_point']) }} redeemed points</strong> have been restored to your account.</p>
            @endif
            @if(($order['earned_point'] ?? 0) > 0)
                <p style="margin:0 0 4px 0;">• <strong>{{ number_format($order['earned_point']) }} earned points</strong> from this order have been reversed.</p>
            @endif
            @if($wasPaidOnline)
                <p style="margin:0;">• Since this order was paid online ({{ $order['payment_name'] ?? 'Online Payment' }}), your refund has been marked as <strong>REFUNDED</strong> and will reflect shortly.</p>
            @endif
        </div>
    @endif

    @if(!empty($order['details']))
        <p style="margin:0 0 8px 0;font-size:12px;font-weight:800;text-transform:uppercase;color:#9E7D75;">Cancelled Items</p>
        <ul style="margin:0 0 22px 0;padding-left:18px;font-size:13px;color:#5C3D35;">
            @foreach($order['details'] as $item)
                <li style="margin-bottom:4px;">
                    <strong style="color:#1F0A08;">{{ $item['quantity'] }}x {{ $item['name'] }}</strong>
                    — ${{ number_format((float) $item['total'], 2) }}
                </li>
            @endforeach
        </ul>
    @endif

    <table role="presentation" cellspacing="0" cellpadding="0" border="0">
        <tr>
            <td align="center" style="border-radius:999px;background-color:#C8102E;">
                <a href="{{ $menuUrl }}" target="_blank" rel="noopener noreferrer"
                   style="display:inline-block;padding:12px 28px;font-size:12px;font-weight:800;letter-spacing:0.6px;text-transform:uppercase;color:#FFFFFF;text-decoration:none;border-radius:999px;">
                    Explore Our Menu Again
                </a>
            </td>
        </tr>
    </table>
@endsection
