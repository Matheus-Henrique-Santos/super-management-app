<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Tenancy\RegisterTenant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterTenantRequest;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class RegisteredTenantController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterTenantRequest $request, RegisterTenant $registerTenant): RedirectResponse
    {
        $owner = $registerTenant->handle(
            companyName: $request->string('company_name')->toString(),
            cnpj: $request->validated('cnpj'),
            ownerName: $request->string('name')->toString(),
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
        );

        event(new Registered($owner));

        Auth::login($owner);
        $request->session()->regenerate();

        return to_route('dashboard')->with('status', 'Empresa cadastrada! Bem-vindo ao Super Gestão.');
    }
}
