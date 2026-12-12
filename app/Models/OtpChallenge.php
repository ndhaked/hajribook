<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An emailed 6-digit code (API.md §1.3 OtpChallenge). The code itself is stored hashed. */
class OtpChallenge extends Model
{
    use HasUuids;

    public const SIGNUP = 'signup';
    public const RESET = 'reset';
    public const EMAIL_CHANGE = 'email_change';
    public const INVITE = 'invite';

    protected $fillable = [
        'purpose',
        'account_id',
        'email',
        'code_hash',
        'dev_code',
        'payload',
        'locale',
        'attempts',
        'sends',
        'expires_at',
        'resend_after',
        'verified_at',
        'reset_token_hash',
        'reset_expires_at',
    ];

    protected $hidden = ['code_hash', 'dev_code', 'payload', 'reset_token_hash'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'attempts' => 'integer',
            'sends' => 'integer',
            'expires_at' => 'datetime',
            'resend_after' => 'datetime',
            'verified_at' => 'datetime',
            'reset_expires_at' => 'datetime',
        ];
    }
}
