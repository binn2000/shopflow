<?php

namespace App\Mail;

use App\Models\OnlineOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * What happened to a web order: placed, paid, completed, cancelled or refunded. Holds no free text from the form, so
 * the public form cannot be used to send someone else's words to an address.
 */
class OnlineOrderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly OnlineOrder $order, public readonly string $kind) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->headline(), ['code' => $this->order->code]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.online-order', with: [
            'headline' => __($this->headline(), ['code' => $this->order->code]),
            'order' => $this->order->loadMissing('items'),
        ]);
    }

    private function headline(): string
    {
        return match ($this->kind) {
            'paid' => 'We received your transfer for order :code',
            'completed' => 'Order :code is complete',
            'cancelled' => 'Order :code was cancelled',
            'refunded' => 'We refunded your order :code',
            default => 'We received your order :code',
        };
    }
}
