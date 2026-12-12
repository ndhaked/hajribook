<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An advance (kind "adv") or a payment (kind "pay") to a worker. */
class Transaction extends Model
{
    use HasUuids;

    public const ADVANCE = 'adv';
    public const PAYMENT = 'pay';

    protected $fillable = [
        'contractor_id',
        'worker_id',
        'site_id',
        'kind',
        'date',
        'amount',
        'note',
        'updated_at_ms',
        'deleted',
        'rev',
    ];

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'amount' => 'integer',
            'deleted' => 'boolean',
        ];
    }
}
