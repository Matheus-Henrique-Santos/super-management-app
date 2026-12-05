<?php

namespace App\Http\Controllers\Team;

use App\Actions\Team\IssueApiToken;
use App\Api\TenantTokens;
use App\Enums\ApiAbility;
use App\Http\Controllers\Controller;
use App\Http\Requests\Team\StoreApiTokenRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ApiTokenController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('team.tokens', [
            'tokens' => TenantTokens::query($user->tenant_id)
                ->with('tokenable')
                ->latest('id')
                ->get(),
            'abilities' => ApiAbility::options(),
            'expiryOptions' => StoreApiTokenRequest::EXPIRY_OPTIONS,
        ]);
    }

    public function store(StoreApiTokenRequest $request, IssueApiToken $issue): RedirectResponse
    {
        /** @var User $owner */
        $owner = $request->user();

        $token = $issue->handle(
            $owner,
            $request->string('name')->toString(),
            $request->abilities(),
            $request->expiresInDays(),
        );

        // Flashed for the next page only: the secret is never shown again.
        return to_route('team.tokens.index')
            ->with('status', "Token \"{$token->accessToken->name}\" criado. Copie agora: ele não será exibido de novo.")
            ->with('plainTextToken', $token->plainTextToken);
    }

    /**
     * Bound through TenantTokens: another company's token is a 404 here.
     */
    public function destroy(PersonalAccessToken $apiToken): RedirectResponse
    {
        $apiToken->delete();

        return to_route('team.tokens.index')->with('status', "Token \"{$apiToken->name}\" revogado.");
    }
}
