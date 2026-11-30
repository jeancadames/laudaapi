<?php

namespace App\Mail;

use App\Models\ContactRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ContactConfirmationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public ContactRequest $contact) {}

    public function build()
    {
        return $this->subject('Hemos recibido tu mensaje')
            ->view('emails.contact.confirmation')
            ->with([
                'contact' => $this->contact,
            ]);
    }
}
