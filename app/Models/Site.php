<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    use HasUuids;

    protected $fillable = ['contractor_id', 'name', 'updated_at_ms', 'deleted', 'rev'];

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function workers(): HasMany
    {
        return $this->hasMany(Worker::class)->where('deleted', false);
    }

    protected function casts(): array
    {
        return ['deleted' => 'boolean'];
    }
}
