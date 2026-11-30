<?php

namespace App\Http\Controllers\Site;

use App\Enums\ContactReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContactMessageRequest;
use App\Models\ContactMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class ContactController extends Controller
{
    public function create(): View
    {
        return view('site.contato', ['reasons' => ContactReason::cases()]);
    }

    public function store(StoreContactMessageRequest $request): RedirectResponse
    {
        ContactMessage::create($request->validated());

        return to_route('site.contato')
            ->with('status', 'Mensagem enviada! Nossa equipe responde em até 48 horas.');
    }
}
