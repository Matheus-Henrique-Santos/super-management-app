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

it('lets owners and managers run purchasing', function (TenantRole $role, bool $expected) {
    expect($role->canManagePurchasing())->toBe($expected);
})->with([
    'owner' => [TenantRole::Owner, true],
    'manager' => [TenantRole::Manager, true],
    'operator' => [TenantRole::Operator, false],
]);

it('lets every role move stock but only owners and managers adjust it', function (TenantRole $role, bool $expected) {
    expect($role->canAdjustStock())->toBe($expected);
})->with([
    'owner' => [TenantRole::Owner, true],
    'manager' => [TenantRole::Manager, true],
    'operator' => [TenantRole::Operator, false],
]);

it('shows the activity log to owners only', function (TenantRole $role, bool $expected) {
    expect($role->canViewAuditLog())->toBe($expected);
})->with([
    'owner' => [TenantRole::Owner, true],
    'manager' => [TenantRole::Manager, false],
    'operator' => [TenantRole::Operator, false],
]);

it('exposes labelled options for forms', function () {
    expect(TenantRole::options())->toBe([
        'owner' => 'Proprietário',
        'manager' => 'Gestor',
        'operator' => 'Operador',
    ]);
});
