<?php

namespace App\Http\Controllers\Panel;

use App\Audit\Activity;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Panel\DashboardMetrics;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    /** Entries of the activity log shown on the panel (owners only). */
    public const RECENT_ACTIVITY = 8;

    public function __invoke(Request $request, CurrentTenant $currentTenant, DashboardMetrics $metrics): View
    {
        $tenant = $currentTenant->get();

        if ($tenant === null) {
            abort(403);
        }

        /** @var User $user */
        $user = $request->user();
        $canViewAudit = $user->can('view-audit-log');

        return view('panel.dashboard', [
            'tenant' => $tenant,
            'metrics' => $metrics->for($tenant->id, Carbon::today('America/Sao_Paulo')),
            'teamSize' => $tenant->users()->count(),
            'supplierCount' => Supplier::query()->count(),
            'productCount' => Product::query()->count(),
            'warehouseCount' => Warehouse::query()->count(),
            'canViewAudit' => $canViewAudit,
            'recentActivity' => $canViewAudit
                ? Activity::query()->orderByDesc('id')->limit(self::RECENT_ACTIVITY)->get()
                : collect(),
        ]);
    }
}
