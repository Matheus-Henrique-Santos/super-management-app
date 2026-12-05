<?php

namespace App\Console\Commands;

use App\Actions\Team\IssueApiToken;
use App\Enums\ApiAbility;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Issues an API token from the command line, for provisioning scripts and smoke
 * tests. Same rules as /equipe/tokens: owners only, explicit abilities.
 */
class IssueApiTokenCommand extends Command
{
    protected $signature = 'api:token
        {email : E-mail of an owner}
        {--ability=* : Ability to grant (repeat for more): catalog:read, stock:read, purchasing:read, purchasing:write}
        {--name=CLI : How the token is listed in /equipe/tokens}
        {--days= : Expire after 30, 90 or 365 days (default: never)}
        {--plain : Print only the token}';

    protected $description = 'Issue an API token for an owner';

    public function handle(IssueApiToken $issue): int
    {
        $input = [
            'abilities' => $this->option('ability'),
            'name' => $this->option('name'),
            'days' => $this->option('days'),
        ];

        $validator = Validator::make($input, [
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', 'distinct', Rule::enum(ApiAbility::class)],
            'name' => ['required', 'string', 'max:60'],
            'days' => ['nullable', 'integer', Rule::in([30, 90, 365])],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::INVALID;
        }

        $email = $this->argument('email');
        $owner = is_string($email) ? User::query()->where('email', $email)->first() : null;

        if ($owner === null || ! $owner->role->canManageTeam()) {
            $this->error('Nenhum proprietário com esse e-mail.');

            return self::FAILURE;
        }

        /** @var list<string> $values */
        $values = $input['abilities'];
        /** @var string $name */
        $name = $input['name'];
        $days = is_numeric($input['days']) ? (int) $input['days'] : null;

        $token = $issue->handle(
            $owner,
            $name,
            array_map(fn (string $value): ApiAbility => ApiAbility::from($value), $values),
            $days,
        );

        if ($this->option('plain')) {
            $this->line($token->plainTextToken);

            return self::SUCCESS;
        }

        $this->info("Token \"{$token->accessToken->name}\" emitido para {$owner->email}. Guarde-o: ele não será exibido de novo.");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
