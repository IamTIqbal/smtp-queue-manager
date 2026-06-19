<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Max Delivery Attempts
    |--------------------------------------------------------------------------
    | How many times to attempt delivery before marking the email as failed.
    | Can be overridden per-email via the API.
    */
    'max_attempts' => env('EMAIL_MAX_ATTEMPTS', 3),

    /*
    |--------------------------------------------------------------------------
    | Consecutive Failure Threshold
    |--------------------------------------------------------------------------
    | After this many consecutive SMTP failures on a provider, it is considered
    | unhealthy and will be skipped in favour of the next available provider.
    */
    'provider_failure_threshold' => env('EMAIL_PROVIDER_FAILURE_THRESHOLD', 5),

    /*
    |--------------------------------------------------------------------------
    | Queue Names
    |--------------------------------------------------------------------------
    */
    'queues' => [
        'urgent' => env('EMAIL_QUEUE_URGENT', 'emails-urgent'),
        'normal' => env('EMAIL_QUEUE_NORMAL', 'emails-normal'),
        'bulk'   => env('EMAIL_QUEUE_BULK',   'emails-bulk'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tracking
    |--------------------------------------------------------------------------
    | Enable open/click tracking globally. Can still be toggled per-email.
    */
    'tracking' => [
        'opens'  => env('EMAIL_TRACK_OPENS',  true),
        'clicks' => env('EMAIL_TRACK_CLICKS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachment Storage
    |--------------------------------------------------------------------------
    */
    'attachment_disk'    => env('EMAIL_ATTACHMENT_DISK', 'local'),
    'max_attachment_mb'  => env('EMAIL_MAX_ATTACHMENT_MB', 25),

    /*
    |--------------------------------------------------------------------------
    | Pruning
    |--------------------------------------------------------------------------
    | Days to retain email logs and soft-deleted records.
    */
    'prune_after_days' => env('EMAIL_PRUNE_DAYS', 90),

];
