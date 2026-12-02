<?php

namespace App\Actions\Tenancy;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Signs up a new company together with its first user, the owner.
 * Both rows are written in one transaction: there is never a company without
 * an owner, nor a user without a company.
 */
final class RegisterTenant
{
    public function handle(string $companyName, ?string $cnpj, string $ownerName, string $email, string $password): User
    {
        return DB::transaction(function () use ($companyName, $cnpj, $ownerName, $email, $password): User {
            $tenant = Tenant::create(['name' => $companyName, 'cnpj' => $cnpj]);

            $owner = $tenant->users()->make([
                'name' => $ownerName,
                'email' => $email,
                'password' => $password,
            ]);
            $owner->role = TenantRole::Owner;
            $owner->save();

            return $owner;
        });
    }
}
