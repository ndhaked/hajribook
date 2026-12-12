<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A worker account asking to see a contractor's records about them. */
class LinkRequest extends Model
{
    use HasUuids;

    protected $fillable = [
        'contractor_id',
        'worker_id',
        'account_id',
        'account_name',
        'mobile',
        'status',
        'updated_at_ms',
        'deleted',
        'rev',
    ];

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    protected function casts(): array
    {
        return ['deleted' => 'boolean'];
    }
}
