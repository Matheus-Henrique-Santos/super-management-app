<?php

namespace App\Audit;

use App\Audit\Exceptions\ImmutableActivity;
use App\Enums\AuditAction;
use App\Enums\AuditSubject;
use App\Enums\ProductUnit;
use App\Enums\PurchaseOrderStatus;
use App\Enums\TenantRole;
use App\Support\Cnpj;
use App\Support\LocalTime;
use App\Support\Money;
use App\Tenancy\BelongsToTenant;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One entry of a company's activity log: who did what to which record, with the
 * changed fields before and after. Written only by ActivityRecorder and never
 * changed afterwards (the model refuses it, and so does a trigger on PostgreSQL).
 *
 * Actor and subject are snapshots (name and label at the time), so the history
 * still reads correctly after a member leaves or a product is renamed.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id
 * @property string|null $user_name
 * @property AuditAction $action
 * @property AuditSubject $subject_type
 * @property int $subject_id
 * @property string $subject_label
 * @property array{before?: array<string, mixed>, after?: array<string, mixed>} $diff
 * @property Carbon $created_at
 */
class Activity extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'activity_log';

    /** Only ActivityRecorder writes entries, with explicit attributes. */
    protected $guarded = ['*'];

    /** Field names shown in Portuguese on the audit screen; others are shown as stored. */
    private const FIELD_LABELS = [
        'name' => 'Nome',
        'trade_name' => 'Nome fantasia',
        'cnpj' => 'CNPJ',
        'email' => 'E-mail',
        'phone' => 'Telefone',
        'city' => 'Cidade',
        'state' => 'UF',
        'sku' => 'SKU',
        'description' => 'Descrição',
        'unit' => 'Unidade',
        'price_cents' => 'Preço',
        'min_stock' => 'Estoque mínimo',
        'max_stock' => 'Estoque máximo',
        'code' => 'Código',
        'role' => 'Papel',
        'status' => 'Situação',
        'expected_on' => 'Previsão de entrega',
        'notes' => 'Observações',
        'supplier_id' => 'Fornecedor',
        'warehouse_id' => 'Filial',
        'created_by' => 'Criado por',
        'number' => 'Número',
        'username' => 'Usuário',
        'submitted_at' => 'Enviado em',
        'received_at' => 'Recebido em',
        'cancelled_at' => 'Cancelado em',
        'email_verified_at' => 'E-mail confirmado em',
        'length_mm' => 'Comprimento (mm)',
        'width_mm' => 'Largura (mm)',
        'height_mm' => 'Altura (mm)',
        'weight_g' => 'Peso (g)',
    ];

    /**
     * Fields whose stored value is a code; shown by the enum's Portuguese label.
     *
     * @var array<string, class-string<PurchaseOrderStatus|TenantRole|ProductUnit>>
     */
    private const ENUM_FIELDS = [
        'status' => PurchaseOrderStatus::class,
        'role' => TenantRole::class,
        'unit' => ProductUnit::class,
    ];

    /** Fields that point to another record; the screen passes their names in. */
    public const REFERENCES = ['supplier_id', 'warehouse_id', 'created_by'];

    /**
     * Fields that changed, with their value before and after, ready for display.
     *
     * @param  array<string, array<int, string>>  $references  names by field and id (see REFERENCES)
     * @return list<array{field: string, before: string, after: string}>
     */
    public function changedFields(array $references = []): array
    {
        $before = $this->diff['before'] ?? [];
        $after = $this->diff['after'] ?? [];
        $rows = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $rows[] = [
                'field' => self::FIELD_LABELS[$field] ?? $field,
                'before' => self::present($field, $before[$field] ?? null, $references[$field] ?? []),
                'after' => self::present($field, $after[$field] ?? null, $references[$field] ?? []),
            ];
        }

        return $rows;
    }

    public function actorName(): string
    {
        return $this->user_name ?? 'Sistema';
    }

    /**
     * @param  Builder<Activity>  $query
     */
    public function scopeForSubject(Builder $query, AuditSubject $subject, int $id): void
    {
        $query->where('subject_type', $subject)->where('subject_id', $id);
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw ImmutableActivity::cannot('update'));
        static::deleting(fn (): never => throw ImmutableActivity::cannot('delete'));
    }

    /**
     * @param  array<int, string>  $names
     */
    private static function present(string $field, mixed $value, array $names = []): string
    {
        $enum = self::ENUM_FIELDS[$field] ?? null;

        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? 'Sim' : 'Não',
            str_ends_with($field, '_cents') && is_numeric($value) => Money::fromCents((int) $value)->format(),
            $enum !== null && is_string($value) && $enum::tryFrom($value) !== null => $enum::from($value)->label(),
            in_array($field, self::REFERENCES, true) && is_numeric($value) => $names[(int) $value] ?? '#'.$value.' (removido)',
            $field === 'cnpj' && is_string($value) => Cnpj::tryFrom($value)?->formatted() ?? $value,
            (str_ends_with($field, '_at') || str_ends_with($field, '_on')) && is_string($value) => self::moment($value, calendar: str_ends_with($field, '_on')),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
        };
    }

    /**
     * A stored date or moment in the company's format. Values come from old entries and
     * raw columns, so anything that is not a real ISO date is shown as stored instead of
     * breaking the whole audit screen (or being read as "tomorrow" by the date parser).
     * A bare date on a moment field ("2026-12-05" in received_at) is a calendar day and
     * is not shifted to the previous evening.
     */
    private static function moment(string $value, bool $calendar): string
    {
        $iso = '/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/';

        if (preg_match($iso, $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $value;
        }

        try {
            return $calendar || strlen($value) === 10
                ? LocalTime::calendarDate($value)
                : LocalTime::dateTime($value);
        } catch (InvalidFormatException) {
            return $value;
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'subject_type' => AuditSubject::class,
            'subject_id' => 'integer',
            'diff' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
