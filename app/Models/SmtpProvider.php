<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class SmtpProvider extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'name',
        'driver',
        'host',
        'port',
        'encryption',
        'username',
        'password',
        'from_address',
        'from_name',
        'settings',
        'daily_limit',
        'priority',
        'is_active',
        'is_default',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'settings'       => 'array',
        'is_active'      => 'boolean',
        'is_default'     => 'boolean',
        'sent_today_date'=> 'date',
        'last_used_at'   => 'datetime',
        'last_failed_at' => 'datetime',
    ];

    protected function password(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Crypt::decryptString($value) : null,
            set: fn (?string $value) => $value ? Crypt::encryptString($value) : null,
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isOverDailyLimit(): bool
    {
        if ($this->daily_limit === 0) {
            return false;
        }

        if ($this->sent_today_date?->isToday()) {
            return $this->sent_today >= $this->daily_limit;
        }

        return false;
    }

    public function incrementDailySent(): void
    {
        if (! $this->sent_today_date?->isToday()) {
            // Reset counter in DB before incrementing so yesterday's count is discarded
            $this->update(['sent_today' => 0, 'sent_today_date' => now()->toDateString()]);
        }

        $this->increment('sent_today');
        $this->update(['last_used_at' => now()]);
    }

    public function recordFailure(): void
    {
        $this->increment('consecutive_failures');
        $this->update(['last_failed_at' => now()]);
    }

    public function resetFailures(): void
    {
        $this->update(['consecutive_failures' => 0]);
    }

    public function isHealthy(): bool
    {
        return $this->consecutive_failures < 5;
    }
}
