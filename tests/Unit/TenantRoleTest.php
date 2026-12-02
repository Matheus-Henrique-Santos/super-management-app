<?php

use App\Enums\TenantRole;

it('lets only owners manage the team', function (TenantRole $role, bool $view, bool $manage) {
    expect($role->canViewTeam())->toBe($view)
        ->and($role->canManageTeam())->toBe($manage);
})->with([
    'owner' => [TenantRole::Owner, true, true],
    'manager' => [TenantRole::Manager, true, false],
    'operator' => [TenantRole::Operator, false, false],
]);

it('exposes labelled options for forms', function () {
    expect(TenantRole::options())->toBe([
        'owner' => 'Proprietário',
        'manager' => 'Gestor',
        'operator' => 'Operador',
    ]);
});
