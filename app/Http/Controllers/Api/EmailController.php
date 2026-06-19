<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendEmailRequest;
use App\Models\EmailMessage;
use App\Services\EmailDispatcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailController extends Controller
{
    public function __construct(
        private readonly EmailDispatcherService $dispatcher,
    ) {}

    public function send(SendEmailRequest $request): JsonResponse
    {
        $message = $this->dispatcher->submit(
            user: $request->user(),
            data: $request->validated(),
            attachments: $request->file('attachments', []),
        );

        return response()->json([
            'id'           => $message->uuid,
            'status'       => $message->status,
            'scheduled_at' => $message->scheduled_at?->toIso8601String(),
            'message'      => 'Email queued successfully.',
        ], 202);
    }

    public function index(Request $request): JsonResponse
    {
        $messages = $request->user()
            ->emailMessages()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('external_id'), fn ($q) => $q->where('external_id', $request->external_id))
            ->when($request->filled('tag'), fn ($q) => $q->whereJsonContains('tags', $request->tag))
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 25));

        return response()->json([
            'data'  => $messages->map(fn ($m) => $this->messagePayload($m)),
            'meta'  => [
                'total'        => $messages->total(),
                'per_page'     => $messages->perPage(),
                'current_page' => $messages->currentPage(),
                'last_page'    => $messages->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $message = $request->user()
            ->emailMessages()
            ->with(['logs', 'attachments', 'smtpProvider:id,name,driver'])
            ->where('uuid', $uuid)
            ->firstOrFail();

        return response()->json($this->messagePayload($message, detailed: true));
    }

    public function cancel(Request $request, string $uuid): JsonResponse
    {
        $message = $request->user()
            ->emailMessages()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $cancelled = $this->dispatcher->cancel($message);

        if (! $cancelled) {
            return response()->json([
                'message' => "Cannot cancel an email with status [{$message->status}].",
            ], 422);
        }

        return response()->json(['message' => 'Email cancelled.']);
    }

    public function logs(Request $request, string $uuid): JsonResponse
    {
        $message = $request->user()
            ->emailMessages()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $logs = $message->logs()
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 50));

        return response()->json([
            'data' => $logs->map(fn ($l) => [
                'id'         => $l->id,
                'event'      => $l->event,
                'message'    => $l->message,
                'context'    => $l->context,
                'ip_address' => $l->ip_address,
                'created_at' => $l->created_at->toIso8601String(),
            ]),
            'meta' => [
                'total'        => $logs->total(),
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
            ],
        ]);
    }

    private function messagePayload(EmailMessage $m, bool $detailed = false): array
    {
        $base = [
            'id'          => $m->uuid,
            'external_id' => $m->external_id,
            'to'          => $m->to,
            'subject'     => $m->subject,
            'status'      => $m->status,
            'priority'    => $m->priority,
            'attempts'    => $m->attempts,
            'max_attempts'=> $m->max_attempts,
            'tags'        => $m->tags,
            'scheduled_at'=> $m->scheduled_at?->toIso8601String(),
            'sent_at'     => $m->sent_at?->toIso8601String(),
            'failed_at'   => $m->failed_at?->toIso8601String(),
            'created_at'  => $m->created_at->toIso8601String(),
        ];

        if ($detailed) {
            $base['cc']           = $m->cc;
            $base['bcc']          = $m->bcc;
            $base['html_body']    = $m->html_body;
            $base['text_body']    = $m->text_body;
            $base['headers']      = $m->headers;
            $base['metadata']     = $m->metadata;
            $base['message_id']   = $m->message_id;
            $base['last_error']   = $m->last_error;
            $base['smtp_provider']= $m->smtpProvider ? ['id' => $m->smtpProvider->id, 'name' => $m->smtpProvider->name, 'driver' => $m->smtpProvider->driver] : null;
            $base['attachments']  = $m->attachments->map(fn ($a) => ['filename' => $a->filename, 'mime_type' => $a->mime_type, 'size' => $a->size]);
            $base['logs']         = $m->logs->map(fn ($l) => ['event' => $l->event, 'message' => $l->message, 'created_at' => $l->created_at->toIso8601String()]);
        }

        return $base;
    }
}
