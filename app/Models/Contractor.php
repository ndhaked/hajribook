<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The contractor role of an account, with its approval status (ADMIN_PANEL.md §4.2). */
class Contractor extends Model
{
    use HasUuids;

    public const PENDING = 'pending_admin';
    public const ACTIVE = 'active';
    public const REJECTED = 'rejected';
    public const SUSPENDED = 'suspended';

    public const STATUSES = [self::PENDING, self::ACTIVE, self::REJECTED, self::SUSPENDED];

    /** Same defaults as the table, so a new model has them before it is reloaded. */
    protected $attributes = [
        'status' => self::PENDING,
        'ot_multiplier' => 1,
    ];

    protected $fillable = [
        'account_id',
        'status',
        'reject_reason',
        'suspend_reason',
        'trade',
        'first_site_name',
        'ot_multiplier',
        'approved_at',
        'last_sync_at',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class)->where('deleted', false);
    }

    public function workers(): HasMany
    {
        return $this->hasMany(Worker::class)->where('deleted', false);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(Attendance::class)->where('deleted', false);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class)->where('deleted', false);
    }

    public function scopeStatus(Builder $query, string $status): void
    {
        $query->where('status', $status);
    }

    /** Matches the account's name, mobile or email. */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $digits = preg_replace('/\D/', '', $term);

        $query->whereHas('account', fn (Builder $q) => $q->where(fn (Builder $q) => $q
            ->where('name', 'like', "%{$term}%")
            ->orWhere('email', 'like', "%{$term}%")
            ->when($digits !== '', fn (Builder $q) => $q->orWhere('mobile', 'like', "%{$digits}%"))));
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::PENDING => 'Pending',
            self::ACTIVE => 'Active',
            self::REJECTED => 'Rejected',
            self::SUSPENDED => 'Suspended',
            default => ucfirst($status),
        };
    }

    /** Which actions §4.2 allows from the current status. */
    public function allows(string $action): bool
    {
        return in_array($this->status, match ($action) {
            'approve' => [self::PENDING, self::REJECTED],
            'reject' => [self::PENDING],
            'suspend' => [self::ACTIVE],
            'reactivate' => [self::SUSPENDED],
            default => [],
        }, true);
    }

    protected function casts(): array
    {
        return [
            'ot_multiplier' => 'float',
            'approved_at' => 'datetime',
            'last_sync_at' => 'datetime',
        ];
    }
}
