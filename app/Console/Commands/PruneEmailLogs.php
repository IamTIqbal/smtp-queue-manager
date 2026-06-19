<?php

namespace App\Console\Commands;

use App\Models\EmailLog;
use App\Models\EmailMessage;
use Illuminate\Console\Command;

class PruneEmailLogs extends Command
{
    protected $signature = 'email:prune
                            {--days=90 : Delete records older than this many days}
                            {--dry-run : Show counts without deleting}';

    protected $description = 'Prune old email records and logs to keep the database lean';

    public function handle(): int
    {
        $days  = (int) $this->option('days');
        $since = now()->subDays($days);

        $logCount     = EmailLog::where('created_at', '<', $since)->count();
        $messageCount = EmailMessage::onlyTrashed()->where('deleted_at', '<', $since)->count();

        $this->table(
            ['Resource', 'Records to prune'],
            [
                ['email_logs (old)', $logCount],
                ['email_messages (soft-deleted)', $messageCount],
            ],
        );

        if ($this->option('dry-run')) {
            $this->warn('Dry run — no records deleted.');

            return self::SUCCESS;
        }

        if (! $this->confirm("Delete these records? This cannot be undone.", false)) {
            return self::SUCCESS;
        }

        EmailLog::where('created_at', '<', $since)->delete();
        EmailMessage::onlyTrashed()->where('deleted_at', '<', $since)->forceDelete();

        $this->info("Pruned {$logCount} logs and {$messageCount} soft-deleted messages.");

        return self::SUCCESS;
    }
}
