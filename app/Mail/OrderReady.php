<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderReady extends Mailable
{
    public function __construct(public Order $order)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tu pedido ' . $this->order->order_number . ' está listo para recoger',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-ready',
        );
    }
}