<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One admin action (ADMIN_PANEL.md §9.6). Written by the server only, never edited. */
class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'admin_id',
        'admin_name',
        'admin_role',
        'action',
        'target_type',
        'target_id',
        'target_label',
        'reason',
        'meta',
        'ip_address',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public static function record(Admin $admin, string $action, ?Model $target = null, ?string $label = null, ?string $reason = null, array $meta = []): self
    {
        return self::create([
            'admin_id' => $admin->id,
            'admin_name' => $admin->name,
            'admin_role' => $admin->role,
            'action' => $action,
            'target_type' => $target ? strtolower(class_basename($target)) : null,
            'target_id' => $target?->getKey(),
            'target_label' => $label,
            'reason' => $reason,
            'meta' => $meta ?: null,
            'ip_address' => request()->ip(),
        ]);
    }

    /** "contractor.approve" → "Approved contractor" */
    public function actionLabel(): string
    {
        return match ($this->action) {
            'contractor.approve' => 'Approved contractor',
            'contractor.reject' => 'Rejected contractor',
            'contractor.suspend' => 'Suspended contractor',
            'contractor.reactivate' => 'Reactivated contractor',
            'account.logout' => 'Forced logout',
            'account.delete' => 'Deleted account',
            'worker.release' => 'Released worker',
            'admin.login' => 'Logged in',
            default => $this->action,
        };
    }

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
