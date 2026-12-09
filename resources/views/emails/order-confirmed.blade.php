@extends('emails.layouts.logicfood')

@section('title', 'Order #' . $order['order_id'] . ' Confirmed — LogicFood')
@section('badge', $isPaidOnline ? 'Payment Received' : 'Order Confirmed')

@section('content')
    <h1 style="margin:0 0 10px 0;font-size:22px;font-weight:900;color:#1F0A08;">
        {{ $isPaidOnline ? 'Payment Successful!' : 'Order Confirmed!' }}
    </h1>

    <p style="margin:0 0 16px 0;color:#5C3D35;">
        Hi <strong style="color:#1F0A08;">{{ $username }}</strong>,
        @if($isPaidOnline)
            we have received your payment for order <strong style="color:#C8102E;">#ORD-{{ $order['order_id'] }}</strong>. Our kitchen is getting ready to prepare your meal!
        @else
            thank you for ordering with LogicFood! Your order <strong style="color:#C8102E;">#ORD-{{ $order['order_id'] }}</strong> has been received and is awaiting confirmation.
        @endif
    </p>

    <!-- Order Meta Summary -->
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#FFF8F0;border:1px solid #F3E1D3;margin-bottom:20px;">
        <tr>
            <td style="padding:14px 16px;font-size:13px;color:#5C3D35;">
                <p style="margin:0 0 6px 0;"><strong style="color:#1F0A08;">Order Number:</strong> #ORD-{{ $order['order_id'] }}</p>
                <p style="margin:0 0 6px 0;"><strong style="color:#1F0A08;">Payment Method:</strong> {{ $order['payment_name'] ?? 'COD' }}
                    (<span style="font-weight:800;color:{{ $isPaidOnline ? '#2E7D32' : '#E65100' }};">{{ $isPaidOnline ? 'PAID' : 'Pay on Delivery' }}</span>)
                </p>
                @if(!empty($order['payment_reference']))
                    <p style="margin:0 0 6px 0;"><strong style="color:#1F0A08;">Payment Reference:</strong> {{ $order['payment_reference'] }}</p>
                @endif
                <p style="margin:0 0 6px 0;"><strong style="color:#1F0A08;">Recipient:</strong> {{ $order['receiver_name'] }} ({{ $order['phone_number'] }})</p>
                <p style="margin:0;"><strong style="color:#1F0A08;">Delivery Address:</strong> {{ $order['full_address'] }}</p>
                @if(!empty($order['customer_note']))
                    <p style="margin:6px 0 0 0;"><strong style="color:#1F0A08;">Note:</strong> {{ $order['customer_note'] }}</p>
                @endif
            </td>
        </tr>
    </table>

    <!-- Itemized Breakdown -->
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;margin-bottom:18px;">
        <thead>
            <tr style="background-color:#FFF0E0;border-bottom:2px solid #E6CCBA;">
                <th align="left" style="padding:10px 12px;font-size:11px;font-weight:800;text-transform:uppercase;color:#1F0A08;">Item</th>
                <th align="center" style="padding:10px 8px;font-size:11px;font-weight:800;text-transform:uppercase;color:#1F0A08;">Qty</th>
                <th align="right" style="padding:10px 12px;font-size:11px;font-weight:800;text-transform:uppercase;color:#1F0A08;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach(($order['details'] ?? []) as $item)
                <tr style="border-bottom:1px solid #F3E1D3;">
                    <td style="padding:10px 12px;font-size:13px;">
                        <strong style="color:#1F0A08;">{{ $item['name'] }}</strong>
                        @if(!empty($item['size_name']))
                            <span style="display:block;font-size:11px;color:#9E7D75;">{{ $item['size_name'] }}</span>
                        @endif
                        @if(!empty($item['addons']))
                            <span style="display:block;font-size:11px;color:#5C3D35;">
                                + {{ collect($item['addons'])->pluck('addon_name')->implode(', ') }}
                            </span>
                        @endif
                    </td>
                    <td align="center" style="padding:10px 8px;font-size:13px;font-weight:700;color:#1F0A08;">
                        {{ $item['quantity'] }}
                    </td>
                    <td align="right" style="padding:10px 12px;font-size:13px;font-weight:800;color:#1F0A08;">
                        ${{ number_format((float) $item['total'], 2) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Total & Points -->
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-bottom:24px;">
        @if(($order['used_point'] ?? 0) > 0)
            <tr>
                <td style="padding:4px 0;font-size:13px;color:#5C3D35;">Loyalty Points Redeemed</td>
                <td align="right" style="padding:4px 0;font-size:13px;font-weight:700;color:#2E7D32;">
                    -{{ number_format($order['used_point']) }} pts (-${{ number_format($order['used_point'] / 100, 2) }})
                </td>
            </tr>
        @endif
        <tr>
            <td style="padding:10px 0 4px 0;border-top:2px solid #E6CCBA;font-size:15px;font-weight:900;color:#1F0A08;">Total Paid</td>
            <td align="right" style="padding:10px 0 4px 0;border-top:2px solid #E6CCBA;font-size:18px;font-weight:900;color:#C8102E;">
                ${{ number_format((float) $order['total'], 2) }}
            </td>
        </tr>
        @if(($order['earned_point'] ?? 0) > 0)
            <tr>
                <td colspan="2" align="right" style="padding-top:4px;font-size:12px;font-weight:700;color:#2E7D32;">
                    +{{ number_format($order['earned_point']) }} loyalty points earned
                </td>
            </tr>
        @endif
    </table>

    <table role="presentation" cellspacing="0" cellpadding="0" border="0">
        <tr>
            <td align="center" style="border-radius:999px;background-color:#C8102E;">
                <a href="{{ $historyUrl }}" target="_blank" rel="noopener noreferrer"
                   style="display:inline-block;padding:12px 28px;font-size:12px;font-weight:800;letter-spacing:0.6px;text-transform:uppercase;color:#FFFFFF;text-decoration:none;border-radius:999px;">
                    Track Your Order
                </a>
            </td>
        </tr>
    </table>
@endsection
