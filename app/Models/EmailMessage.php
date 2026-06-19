<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailMessage extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_QUEUED      = 'queued';
    public const STATUS_PROCESSING  = 'processing';
    public const STATUS_SENT        = 'sent';
    public const STATUS_FAILED      = 'failed';
    public const STATUS_CANCELLED   = 'cancelled';

    protected $fillable = [
        'uuid',
        'user_id',
        'smtp_provider_id',
        'to',
        'cc',
        'bcc',
        'reply_to',
        'from_address',
        'from_name',
        'subject',
        'html_body',
        'text_body',
        'headers',
        'tags',
        'metadata',
        'external_id',
        'status',
        'priority',
        'attempts',
        'max_attempts',
        'scheduled_at',
        'sent_at',
        'failed_at',
        'next_retry_at',
        'last_error',
        'track_opens',
        'track_clicks',
        'message_id',
    ];

    protected $casts = [
        'to'           => 'array',
        'cc'           => 'array',
        'bcc'          => 'array',
        'headers'      => 'array',
        'tags'         => 'array',
        'metadata'     => 'array',
        'track_opens'  => 'boolean',
        'track_clicks' => 'boolean',
        'scheduled_at' => 'datetime',
        'sent_at'      => 'datetime',
        'failed_at'    => 'datetime',
        'next_retry_at'=> 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = \Illuminate\Support\Str::uuid()->toString();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function smtpProvider(): BelongsTo
    {
        return $this->belongsTo(SmtpProvider::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(EmailAttachment::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_QUEUED)
            ->where(function ($q) {
                $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now());
            });
    }

    public function scopeDueForRetry($query)
    {
        return $query->where('status', self::STATUS_FAILED)
            ->where('attempts', '<', \Illuminate\Support\Facades\DB::raw('max_attempts'))
            ->where('next_retry_at', '<=', now());
    }

    public function markAsSent(string $messageId): void
    {
        $this->update([
            'status'     => self::STATUS_SENT,
            'sent_at'    => now(),
            'message_id' => $messageId,
            'last_error' => null,
        ]);
    }

    public function markAsFailed(string $error): void
    {
        $nextAttempt = $this->attempts + 1;
        $willRetry   = $nextAttempt < $this->max_attempts;

        $this->update([
            'status'        => $willRetry ? self::STATUS_QUEUED : self::STATUS_FAILED,
            'attempts'      => $nextAttempt,
            'last_error'    => $error,
            'failed_at'     => $willRetry ? null : now(),
            'next_retry_at' => $willRetry
                ? now()->addSeconds($this->backoffSeconds($nextAttempt))
                : null,
        ]);
    }

    private function backoffSeconds(int $attempt): int
    {
        // Exponential backoff: 60s, 300s, 900s, 3600s, ...
        return (int) min(pow(5, $attempt) * 12, 86400);
    }

    public function getFirstRecipientEmail(): string
    {
        $recipients = $this->to;
        $first      = is_array($recipients[0] ?? null) ? $recipients[0] : ['email' => $recipients[0]];

        return $first['email'] ?? '';
    }
}
