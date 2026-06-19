<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\EmailMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();

        $period = (int) $request->integer('days', 30);
        $since  = now()->subDays($period)->startOfDay();

        $totals = $user->emailMessages()
            ->where('created_at', '>=', $since)
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $dailySent = $user->emailMessages()
            ->where('status', EmailMessage::STATUS_SENT)
            ->where('sent_at', '>=', $since)
            ->selectRaw('DATE(sent_at) as date, count(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('count', 'date');

        $providers = $user->smtpProviders()
            ->withCount(['emailMessages as sent_count' => fn ($q) => $q->where('status', EmailMessage::STATUS_SENT)])
            ->orderByDesc('sent_count')
            ->get(['id', 'name', 'driver', 'is_active', 'consecutive_failures'])
            ->map(fn ($p) => [
                'id'         => $p->id,
                'name'       => $p->name,
                'driver'     => $p->driver,
                'is_active'  => $p->is_active,
                'is_healthy' => $p->isHealthy(),
                'sent_count' => $p->sent_count,
            ]);

        $queue = [
            'queued'     => $user->emailMessages()->where('status', EmailMessage::STATUS_QUEUED)->count(),
            'processing' => $user->emailMessages()->where('status', EmailMessage::STATUS_PROCESSING)->count(),
            'failed'     => $user->emailMessages()->where('status', EmailMessage::STATUS_FAILED)->count(),
        ];

        return response()->json([
            'period_days' => $period,
            'totals'      => [
                'sent'      => (int) ($totals[EmailMessage::STATUS_SENT] ?? 0),
                'queued'    => (int) ($totals[EmailMessage::STATUS_QUEUED] ?? 0),
                'failed'    => (int) ($totals[EmailMessage::STATUS_FAILED] ?? 0),
                'cancelled' => (int) ($totals[EmailMessage::STATUS_CANCELLED] ?? 0),
            ],
            'queue'      => $queue,
            'daily_sent' => $dailySent,
            'providers'  => $providers,
        ]);
    }
}
