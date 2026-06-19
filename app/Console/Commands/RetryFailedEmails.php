<?php

namespace App\Console\Commands;

use App\Jobs\SendEmailJob;
use App\Models\EmailMessage;
use Illuminate\Console\Command;

class RetryFailedEmails extends Command
{
    protected $signature = 'email:retry-failed
                            {--user= : Retry only for a specific user ID}
                            {--limit=100 : Max emails to retry per run}
                            {--force : Retry regardless of next_retry_at schedule}';

    protected $description = 'Re-queue failed emails that still have remaining attempts';

    public function handle(): int
    {
        $query = EmailMessage::query()
            ->where('status', EmailMessage::STATUS_FAILED)
            ->whereColumn('attempts', '<', 'max_attempts');

        if (! $this->option('force')) {
            $query->where(function ($q) {
                $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
            });
        }

        if ($userId = $this->option('user')) {
            $query->where('user_id', $userId);
        }

        $messages = $query->limit((int) $this->option('limit'))->get();

        if ($messages->isEmpty()) {
            $this->info('No failed emails to retry.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($messages->count());
        $bar->start();

        foreach ($messages as $message) {
            $message->update([
                'status'        => EmailMessage::STATUS_QUEUED,
                'next_retry_at' => null,
            ]);

            $queue = match (true) {
                $message->priority === 1  => config('smtp-queue.queues.urgent', 'emails-urgent'),
                $message->priority <= 3   => config('smtp-queue.queues.normal', 'emails-normal'),
                default                   => config('smtp-queue.queues.bulk', 'emails-bulk'),
            };

            SendEmailJob::dispatch($message)->onQueue($queue);

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Re-queued {$messages->count()} email(s).");

        return self::SUCCESS;
    }
}
