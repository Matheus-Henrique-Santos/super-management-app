<?php

namespace App\Http\Controllers\Site;

use App\Enums\ContactReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContactMessageRequest;
use App\Models\ContactMessage;
use App\Notifications\ContactMessageReceived;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class ContactController extends Controller
{
    public function create(): View
    {
        return view('site.contato', ['reasons' => ContactReason::cases()]);
    }

    public function store(StoreContactMessageRequest $request): RedirectResponse
    {
        $this->notifyTeam(ContactMessage::create($request->validated()));

        return to_route('site.contato')
            ->with('status', 'Mensagem enviada! Nossa equipe responde em até 48 horas.');
    }

    private function notifyTeam(ContactMessage $message): void
    {
        $inbox = config('mail.contact_inbox');

        if (! is_string($inbox) || $inbox === '') {
            // The message is stored, but nobody is told: say so where the operator looks.
            Log::warning('Contact message received with no CONTACT_INBOX configured.', ['contact_message_id' => $message->id]);

            return;
        }

        Notification::route('mail', $inbox)->notify(new ContactMessageReceived($message));
    }
}
