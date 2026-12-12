<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use HasUuids;

    protected $table = 'attendance';

    protected $fillable = [
        'contractor_id',
        'worker_id',
        'site_id',
        'date',
        'status',
        'ot',
        'remark',
        'wage',
        'ot_multiplier',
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
            'ot' => 'float',
            'ot_multiplier' => 'float',
            'deleted' => 'boolean',
        ];
    }
}
