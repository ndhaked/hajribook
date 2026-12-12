<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One issued refresh token. Only its SHA-256 hash is stored. */
class RefreshToken extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['session_id', 'token_hash', 'expires_at', 'used_at'];

    protected $hidden = ['token_hash'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AccountSession::class, 'session_id');
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
