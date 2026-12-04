<?php

namespace App\Mail;

use App\Models\CollectionOtp;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the customer who is coming to collect, how much, and the code to check them with. */
class CollectionOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public CollectionOtp $collection, public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Payment collection: verify our employee – '.config('company.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.collection-otp');
    }
}
