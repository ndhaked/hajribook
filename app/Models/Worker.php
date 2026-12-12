<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A worker row in one contractor's book (ADMIN_PANEL.md §4.3). */
class Worker extends Model
{
    use HasUuids;

    protected $fillable = [
        'contractor_id',
        'site_id',
        'name',
        'mobile',
        'skill',
        'wage',
        'join',
        'idref',
        'active',
        'photo_url',
        'link_status',
        'account_id',
        'left_at',
        'left_by',
        'updated_at_ms',
        'deleted',
        'rev',
    ];

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(Attendance::class)->where('deleted', false);
    }

    /** "bar_bender" → "Bar bender" (§4.4: the key is only a label). */
    public function skillLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->skill));
    }

    protected function casts(): array
    {
        return [
            'join' => 'date',
            'left_at' => 'date',
            'active' => 'boolean',
            'deleted' => 'boolean',
            'wage' => 'integer',
        ];
    }
}
