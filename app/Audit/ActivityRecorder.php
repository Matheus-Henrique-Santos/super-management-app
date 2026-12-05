<?php

namespace App\Audit;

use App\Enums\AuditAction;
use App\Enums\AuditSubject;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns model events into activity log entries.
 *
 * Values are stored raw (as written to the database), only for the fields that
 * changed, and never for fields the model hides or excludes from auditing. The
 * entry belongs to the record's own company, which also covers writes made
 * outside a request (sign-up, queued imports, console commands).
 */
final class ActivityRecorder
{
    public function __construct(private readonly AuthFactory $auth) {}

    public function created(Model $subject): void
    {
        $after = $this->auditable($subject, $subject->getAttributes());

        $this->record($subject, AuditAction::Created, ['after' => $after]);
    }

    public function updated(Model $subject): void
    {
        $changed = array_keys($this->auditable($subject, $subject->getChanges()));

        if ($changed === []) {
            return;
        }

        $before = [];
        $after = [];

        foreach ($changed as $field) {
            $before[$field] = $subject->getRawOriginal($field);
            $after[$field] = $subject->getAttributes()[$field] ?? null;
        }

        $this->record($subject, AuditAction::Updated, ['before' => $before, 'after' => $after]);
    }

    public function deleted(Model $subject): void
    {
        $before = $this->auditable($subject, $subject->getRawOriginal());

        $this->record($subject, AuditAction::Deleted, ['before' => $before]);
    }

    public function restored(Model $subject): void
    {
        $this->record($subject, AuditAction::Restored, []);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(Model $subject, AuditAction $action, array $changes): void
    {
        $tenantId = $subject->getAttributes()['tenant_id'] ?? null;

        if ($tenantId === null) {
            return;
        }

        $actor = $this->auth->guard()->user();
        $actor = $actor instanceof User && $actor->tenant_id === (int) $tenantId ? $actor : null;

        $activity = new Activity;
        $activity->forceFill([
            'tenant_id' => (int) $tenantId,
            'user_id' => $actor?->id,
            'user_name' => $actor?->name,
            'action' => $action,
            'subject_type' => AuditSubject::of($subject),
            'subject_id' => (int) $subject->getKey(),
            'subject_label' => mb_substr($this->label($subject), 0, 200),
            'changes' => $changes,
        ]);

        // The company comes from the record itself, which already passed its own tenancy
        // checks (or, for members, is not tenant-scoped at all). Skipping model events here
        // only skips the "current tenant" guard, which would wrongly refuse platform-level
        // writes such as sign-up; immutability is enforced on update and delete, not create.
        Activity::withoutEvents(fn (): bool => $activity->save());
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function auditable(Model $subject, array $attributes): array
    {
        $excluded = [
            'id', 'tenant_id', 'created_at', 'updated_at', 'deleted_at',
            'password', 'remember_token',
            ...$subject->getHidden(),
            ...(method_exists($subject, 'auditExclude') ? $subject->auditExclude() : []),
        ];

        return array_diff_key($attributes, array_flip($excluded));
    }

    private function label(Model $subject): string
    {
        if (method_exists($subject, 'auditLabel')) {
            return (string) $subject->auditLabel();
        }

        $attributes = $subject->getAttributes();

        return (string) ($attributes['name'] ?? $attributes['code'] ?? '#'.$subject->getKey());
    }
}
