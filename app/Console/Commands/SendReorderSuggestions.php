<?php

namespace App\Console\Commands;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ReorderSuggestionsReady;
use App\Purchasing\Replenishment\ReorderPlanner;
use App\Purchasing\Replenishment\ReorderSuggestion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Scheduled daily (routes/console.php). For each company, plans the reorder
 * suggestions and e-mails owners and managers when there is something to buy.
 * A company with nothing below the minimum gets no e-mail.
 */
class SendReorderSuggestions extends Command
{
    protected $signature = 'stock:reorder-suggestions
        {--tenant= : Only this company (slug)}
        {--dry-run : List the suggestions without sending e-mails}';

    protected $description = 'Plan reorder suggestions per company and alert owners and managers';

    public function handle(ReorderPlanner $planner): int
    {
        $slug = $this->option('tenant');
        $query = Tenant::query()->orderBy('id');

        if (is_string($slug) && $slug !== '') {
            $query->where('slug', $slug);

            if (! $query->exists()) {
                $this->error("Empresa [{$slug}] não encontrada.");

                return self::FAILURE;
            }
        }

        $query->each(function (Tenant $tenant) use ($planner): void {
            $suggestions = $planner->suggest($tenant);

            if ($suggestions->isEmpty()) {
                $this->line("{$tenant->slug}: nada abaixo do mínimo.");

                return;
            }

            $recipients = User::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('role', [TenantRole::Owner->value, TenantRole::Manager->value])
                ->get();

            $this->line("{$tenant->slug}: {$suggestions->count()} sugestão(ões), {$recipients->count()} destinatário(s).");

            if ($this->option('dry-run') || $recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new ReorderSuggestionsReady(
                companyName: $tenant->name,
                total: $suggestions->count(),
                lines: $suggestions->take(ReorderSuggestionsReady::PREVIEW_LINES)
                    ->map(fn (ReorderSuggestion $s): string => sprintf(
                        '%s · %s %s: saldo %d, a caminho %d, mínimo %d, sugerido %d',
                        $s->warehouse->code, $s->product->sku, $s->product->name,
                        $s->balance, $s->incoming, $s->product->min_stock, $s->quantity,
                    ))
                    ->values()
                    ->all(),
                url: route('replenishment.index'),
            ));
        });

        return self::SUCCESS;
    }
}
