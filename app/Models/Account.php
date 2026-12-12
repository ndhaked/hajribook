<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** An app user: a contractor, a worker, or both (ADMIN_PANEL.md §4.1). */
class Account extends Model
{
    use HasUuids;

    protected $attributes = [
        'is_worker' => false,
    ];

    protected $fillable = [
        'name',
        'mobile',
        'email',
        'email_verified_at',
        'password',
        'photo_url',
        'village',
        'city',
        'district',
        'state',
        'pincode',
        'is_worker',
        'last_login_at',
    ];

    // Never shown in the panel (§6.6)
    protected $hidden = ['password'];

    public function contractor(): HasOne
    {
        return $this->hasOne(Contractor::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(AccountSession::class);
    }

    /** Worker rows in contractors' books that are linked to this account. */
    public function workerLinks(): HasMany
    {
        return $this->hasMany(Worker::class);
    }

    public function linkRequests(): HasMany
    {
        return $this->hasMany(LinkRequest::class);
    }

    /** @return list<'contractor'|'worker'> */
    public function roles(): array
    {
        return array_values(array_filter([
            $this->contractor ? 'contractor' : null,
            $this->is_worker ? 'worker' : null,
        ]));
    }

    public function emailVerified(): bool
    {
        return $this->email_verified_at !== null;
    }

    /** "Village, City, District, State 302001", skipping empty parts. */
    public function address(): string
    {
        $parts = array_filter([$this->village, $this->city, $this->district, $this->state]);

        return trim(implode(', ', array_unique($parts)).' '.$this->pincode);
    }

    /** "Ramji Prajapat (9876543210)", the way the audit log names an account. */
    public function label(): string
    {
        return "{$this->name} ({$this->mobile})";
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
            'is_worker' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }
}
