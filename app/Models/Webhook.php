<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Webhook extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'url',
        'secret',
        'events',
        'is_active',
    ];

    protected $hidden = ['secret'];

    protected $casts = [
        'events'    => 'array',
        'is_active' => 'boolean',
        'last_triggered_at' => 'datetime',
        'last_failed_at'    => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function listensTo(string $event): bool
    {
        return in_array($event, $this->events, true) || in_array('*', $this->events, true);
    }

    public function sign(array $payload): string
    {
        return hash_hmac('sha256', json_encode($payload), $this->secret ?? '');
    }
}
