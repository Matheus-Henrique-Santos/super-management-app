<?php

namespace App\Models;

use App\Enums\ContactReason;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message sent through the public website contact form.
 *
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string $email
 * @property ContactReason $reason
 * @property string $message
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    protected $fillable = ['name', 'phone', 'email', 'reason', 'message'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => ContactReason::class,
        ];
    }
}
