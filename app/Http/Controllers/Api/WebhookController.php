<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Webhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebhookController extends Controller
{
    public static array $validEvents = [
        'sent', 'failed', 'opened', 'clicked',
        'bounced', 'complained', 'unsubscribed', '*',
    ];

    public function index(Request $request): JsonResponse
    {
        $webhooks = $request->user()
            ->webhooks()
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($w) => $this->payload($w));

        return response()->json(['data' => $webhooks]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'url'       => ['required', 'url', 'max:500'],
            'events'    => ['required', 'array', 'min:1'],
            'events.*'  => [Rule::in(self::$validEvents)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $webhook = $request->user()->webhooks()->create([
            'url'       => $data['url'],
            'secret'    => Str::random(32),
            'events'    => $data['events'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json(array_merge($this->payload($webhook), ['secret' => $webhook->secret]), 201);
    }

    public function show(Request $request, Webhook $webhook): JsonResponse
    {
        $this->checkOwnership($request->user(), $webhook);

        return response()->json($this->payload($webhook));
    }

    public function update(Request $request, Webhook $webhook): JsonResponse
    {
        $this->checkOwnership($request->user(), $webhook);

        $data = $request->validate([
            'url'       => ['nullable', 'url', 'max:500'],
            'events'    => ['nullable', 'array'],
            'events.*'  => [Rule::in(self::$validEvents)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        // Only update keys that were explicitly sent (validated() only includes present keys)
        $webhook->update(array_filter($data, fn ($v) => ! is_null($v)));

        return response()->json($this->payload($webhook));
    }

    public function destroy(Request $request, Webhook $webhook): JsonResponse
    {
        $this->checkOwnership($request->user(), $webhook);

        $webhook->delete();

        return response()->json(['message' => 'Webhook deleted.']);
    }

    public function rotateSecret(Request $request, Webhook $webhook): JsonResponse
    {
        $this->checkOwnership($request->user(), $webhook);

        $secret = Str::random(32);
        $webhook->update(['secret' => $secret]);

        return response()->json(['secret' => $secret, 'message' => 'Secret rotated. Update your endpoint immediately.']);
    }

    private function checkOwnership(mixed $user, Webhook $webhook): void
    {
        abort_if($webhook->user_id !== $user->id, 403, 'Access denied.');
    }

    private function payload(Webhook $w): array
    {
        return [
            'id'                => $w->id,
            'url'               => $w->url,
            'events'            => $w->events,
            'is_active'         => $w->is_active,
            'failure_count'     => $w->failure_count,
            'last_triggered_at' => $w->last_triggered_at?->toIso8601String(),
            'last_failed_at'    => $w->last_failed_at?->toIso8601String(),
            'created_at'        => $w->created_at->toIso8601String(),
        ];
    }
}
