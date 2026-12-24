<?php

use App\Http\Controllers\Audit\ActivityLogController;
use App\Http\Controllers\Auth\AcceptInvitationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisteredTenantController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\WarehouseController;
use App\Http\Controllers\Panel\DashboardController;
use App\Http\Controllers\Purchasing\ProductController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\ReplenishmentController;
use App\Http\Controllers\Purchasing\SupplierController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Team\ApiTokenController;
use App\Http\Controllers\Team\InvitationController;
use App\Http\Controllers\Team\MemberController;
use App\Http\Controllers\Team\TeamController;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('site.index');
Route::get('/sobre-nos', [PageController::class, 'about'])->name('site.sobre-nos');

Route::get('/contato', [ContactController::class, 'create'])->name('site.contato');
Route::post('/contato', [ContactController::class, 'store'])
    ->middleware('throttle:contact-form')
    ->name('site.contato.store');

Route::middleware('guest')->group(function () {
    Route::get('/cadastro', [RegisteredTenantController::class, 'create'])->name('register');
    Route::post('/cadastro', [RegisteredTenantController::class, 'store'])
        ->middleware('throttle:registration')
        ->name('register.store');

    Route::get('/entrar', [SessionController::class, 'create'])->name('login');
    Route::post('/entrar', [SessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    // Links from invitation e-mails: temporary signed URLs, single use.
    Route::middleware('signed')->group(function () {
        Route::get('/convites/{invitation}', [AcceptInvitationController::class, 'show'])->name('invitations.accept');
        Route::post('/convites/{invitation}', [AcceptInvitationController::class, 'store'])
            ->middleware('throttle:registration')
            ->name('invitations.accept.store');
    });
});

// Not for guests only: the link in the e-mail, and asking for another when it expired,
// must work in a browser that is signed in.
Route::get('/esqueci-minha-senha', [ForgotPasswordController::class, 'create'])->name('password.request');
Route::post('/esqueci-minha-senha', [ForgotPasswordController::class, 'store'])
    ->middleware('throttle:password-email')
    ->name('password.email');
Route::get('/redefinir-senha/{token}', [ResetPasswordController::class, 'edit'])
    ->middleware('throttle:password-reset-view')
    ->name('password.reset');
Route::post('/redefinir-senha', [ResetPasswordController::class, 'update'])
    ->middleware('throttle:password-reset')
    ->name('password.update');

Route::middleware('auth')->group(function () {
    Route::post('/sair', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/painel', DashboardController::class)->name('dashboard');

    Route::get('/conta/senha', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/conta/senha', [PasswordController::class, 'update'])
        ->middleware('throttle:password-change')
        ->name('account.password.update');

    Route::get('/equipe', TeamController::class)->middleware('can:view-team')->name('team.index');

    Route::middleware('can:manage-team')->prefix('equipe')->group(function () {
        Route::post('/convites', [InvitationController::class, 'store'])->name('team.invitations.store');
        Route::delete('/convites/{invitation}', [InvitationController::class, 'destroy'])->name('team.invitations.destroy');
        Route::patch('/membros/{member}', [MemberController::class, 'update'])->name('team.members.update');
        Route::delete('/membros/{member}', [MemberController::class, 'destroy'])->name('team.members.destroy');
    });

    Route::middleware('can:manage-api-tokens')->prefix('equipe/tokens')->name('team.tokens.')->group(function () {
        Route::get('/', [ApiTokenController::class, 'index'])->name('index');
        Route::post('/', [ApiTokenController::class, 'store'])->name('store');
        Route::delete('/{apiToken}', [ApiTokenController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('fornecedores')->name('suppliers.')->group(function () {
        Route::get('/', [SupplierController::class, 'index'])->can('viewAny', Supplier::class)->name('index');
        Route::get('/novo', [SupplierController::class, 'create'])->can('create', Supplier::class)->name('create');
        Route::get('/{supplier}/editar', [SupplierController::class, 'edit'])->can('update', 'supplier')->name('edit');
    });

    Route::prefix('produtos')->name('products.')->group(function () {
        Route::get('/', [ProductController::class, 'index'])->can('viewAny', Product::class)->name('index');
        Route::get('/novo', [ProductController::class, 'create'])->can('create', Product::class)->name('create');
        Route::get('/importar', [ProductController::class, 'import'])->can('import', Product::class)->name('import');
        Route::get('/{product}/editar', [ProductController::class, 'edit'])->can('update', 'product')->name('edit');
    });

    Route::prefix('filiais')->name('warehouses.')->group(function () {
        Route::get('/', [WarehouseController::class, 'index'])->can('viewAny', Warehouse::class)->name('index');
        Route::get('/nova', [WarehouseController::class, 'create'])->can('create', Warehouse::class)->name('create');
        Route::get('/{warehouse}/editar', [WarehouseController::class, 'edit'])->can('update', 'warehouse')->name('edit');
    });

    Route::prefix('compras')->name('purchase-orders.')->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->can('viewAny', PurchaseOrder::class)->name('index');
        Route::get('/novo', [PurchaseOrderController::class, 'create'])->can('create', PurchaseOrder::class)->name('create');
        Route::get('/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->can('view', 'purchaseOrder')->name('show');
    });

    Route::get('/reposicao', ReplenishmentController::class)->can('viewAny', PurchaseOrder::class)->name('replenishment.index');

    Route::get('/auditoria', ActivityLogController::class)->middleware('can:view-audit-log')->name('audit.index');

    Route::get('/estoque', StockController::class)->can('viewAny', Warehouse::class)->name('stock.index');
});
