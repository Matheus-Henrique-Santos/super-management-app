<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Takes a message from the public contact form to the team's inbox (mail.contact_inbox).
 * Replying to the e-mail answers the visitor.
 */
class ContactMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ContactMessage $contact)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // A name is free text: no line breaks in the headers.
        $name = Str::squish($this->contact->name);

        return (new MailMessage)
            ->subject("{$this->contact->reason->label()} pelo site: {$name}")
            ->replyTo($this->contact->email, $name)
            ->view('mail.contact-message', ['contact' => $this->contact]);
    }
}
