<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailLog extends Model
{
    public const EVENT_QUEUED       = 'queued';
    public const EVENT_ATTEMPT      = 'attempt';
    public const EVENT_SENT         = 'sent';
    public const EVENT_FAILED       = 'failed';
    public const EVENT_OPENED       = 'opened';
    public const EVENT_CLICKED      = 'clicked';
    public const EVENT_BOUNCED      = 'bounced';
    public const EVENT_COMPLAINED   = 'complained';
    public const EVENT_UNSUBSCRIBED = 'unsubscribed';

    protected $fillable = [
        'email_message_id',
        'smtp_provider_id',
        'event',
        'message',
        'context',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'context' => 'array',
    ];

    public function emailMessage(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class);
    }

    public function smtpProvider(): BelongsTo
    {
        return $this->belongsTo(SmtpProvider::class);
    }
}
