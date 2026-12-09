<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderCancelledMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $order
     */
    public function __construct(
        public readonly array $order,
        public readonly string $username,
        public readonly string $menuUrl,
        public readonly bool $wasPaidOnline = false,
    ) {}

    public function envelope(): Envelope
    {
        $orderId = $this->order['order_id'] ?? '';

        return new Envelope(
            subject: "Order Cancelled #ORD-{$orderId} — LogicFood",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-cancelled',
        );
    }
}
