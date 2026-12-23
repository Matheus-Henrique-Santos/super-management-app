<?php

namespace App\Livewire\Audit;

use App\Audit\Activity;
use App\Enums\AuditSubject;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\LocalTime;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The company's activity log, newest first, filtered by member, kind of record
 * and period. Owners only; entries of other companies never match the tenant scope.
 */
class ActivityLog extends Component
{
    use WithPagination;

    public const PER_PAGE = 25;

    /** Member id, "sistema" for writes without a member, or empty for everyone. */
    #[Url(as: 'usuario', except: '')]
    public string $member = '';

    #[Url(as: 'tipo', except: '')]
    public string $subject = '';

    #[Url(as: 'de', except: '')]
    public string $from = '';

    #[Url(as: 'ate', except: '')]
    public string $until = '';

    public function mount(): void
    {
        Gate::authorize('view-audit-log');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['member', 'subject', 'from', 'until'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('member', 'subject', 'from', 'until');
        $this->resetPage();
    }

    public function render(CurrentTenant $currentTenant): View
    {
        Gate::authorize('view-audit-log');

        $activities = $this->activities();

        return view('livewire.audit.activity-log', [
            'activities' => $activities,
            'references' => $this->referenceNames($activities->items()),
            'members' => User::query()->where('tenant_id', $currentTenant->id())->orderBy('name')->pluck('name', 'id'),
            'subjects' => AuditSubject::options(),
            'periodInverted' => $this->periodInverted(),
        ]);
    }

    /** "De" after "Até" matches nothing: the screen says so instead of an empty "no activity". */
    private function periodInverted(): bool
    {
        $from = $this->date($this->from);
        $until = $this->date($this->until);

        return $from !== null && $until !== null && $from->greaterThan($until);
    }

    /**
     * @return LengthAwarePaginator<int, Activity>
     */
    private function activities(): LengthAwarePaginator
    {
        $subject = AuditSubject::tryFrom($this->subject);
        $from = $this->date($this->from)?->startOfDay()->utc();
        $until = $this->date($this->until)?->endOfDay()->utc();

        return Activity::query()
            ->when($this->member === 'sistema', fn ($query) => $query->whereNull('user_id'))
            ->when(ctype_digit($this->member), fn ($query) => $query->where('user_id', (int) $this->member))
            ->when($subject !== null, fn ($query) => $query->where('subject_type', $subject))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($until !== null, fn ($query) => $query->where('created_at', '<=', $until))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Names of the suppliers, branches and members the page's entries point to, loaded in one
     * query per kind (removed records included), so the diff shows names, not ids.
     *
     * @param  array<int, Activity>  $activities
     * @return array<string, array<int, string>>
     */
    private function referenceNames(array $activities): array
    {
        $ids = [];

        foreach ($activities as $activity) {
            foreach (Activity::REFERENCES as $field) {
                foreach ([$activity->diff['before'][$field] ?? null, $activity->diff['after'][$field] ?? null] as $id) {
                    if (is_numeric($id)) {
                        $ids[$field][] = (int) $id;
                    }
                }
            }
        }

        $names = [];

        if (isset($ids['supplier_id'])) {
            $names['supplier_id'] = Supplier::withTrashed()->whereIn('id', array_unique($ids['supplier_id']))->pluck('name', 'id')->all();
        }

        if (isset($ids['warehouse_id'])) {
            $names['warehouse_id'] = Warehouse::query()->whereIn('id', array_unique($ids['warehouse_id']))->pluck('name', 'id')->all();
        }

        if (isset($ids['created_by'])) {
            $names['created_by'] = $this->memberNames(array_unique($ids['created_by']));
        }

        return $names;
    }

    /**
     * Someone who left the team keeps the name they had in their last entry of the log.
     *
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    private function memberNames(array $ids): array
    {
        $names = User::query()->where('tenant_id', app(CurrentTenant::class)->id())->whereIn('id', $ids)->pluck('name', 'id')->all();
        $gone = array_diff($ids, array_keys($names));

        if ($gone === []) {
            return $names;
        }

        $last = Activity::query()->selectRaw('max(id)')->whereIn('user_id', $gone)->whereNotNull('user_name')->groupBy('user_id');

        return $names + Activity::query()->whereIn('id', $last)->pluck('user_name', 'user_id')->all();
    }

    /** Dates typed in the filter; anything unparseable is ignored rather than failing the page. */
    private function date(string $value): ?Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value, LocalTime::TIMEZONE);

        return $date instanceof Carbon && $date->format('Y-m-d') === $value ? $date : null;
    }
}
