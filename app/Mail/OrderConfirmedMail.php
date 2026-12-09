<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderConfirmedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $order
     */
    public function __construct(
        public readonly array $order,
        public readonly string $username,
        public readonly string $historyUrl,
        public readonly bool $isPaidOnline = false,
    ) {}

    public function envelope(): Envelope
    {
        $orderId = $this->order['order_id'] ?? '';
        $subject = $this->isPaidOnline
            ? "Payment Successful for Order #ORD-{$orderId} — LogicFood"
            : "Order Confirmed #ORD-{$orderId} — LogicFood";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-confirmed',
        );
    }
}
