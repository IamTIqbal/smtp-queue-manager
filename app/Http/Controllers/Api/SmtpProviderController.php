<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SmtpProviderRequest;
use App\Models\SmtpProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmtpProviderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $providers = $request->user()
            ->smtpProviders()
            ->withCount('emailMessages')
            ->orderBy('priority')
            ->get()
            ->map(fn ($p) => $this->providerPayload($p));

        return response()->json(['data' => $providers]);
    }

    public function store(SmtpProviderRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! empty($data['is_default']) && $data['is_default']) {
            $request->user()->smtpProviders()->update(['is_default' => false]);
        }

        $provider = $request->user()->smtpProviders()->create($data);

        return response()->json($this->providerPayload($provider), 201);
    }

    public function show(Request $request, SmtpProvider $smtpProvider): JsonResponse
    {
        $this->checkOwnership($request->user(), $smtpProvider);

        $smtpProvider->loadCount('emailMessages');

        return response()->json($this->providerPayload($smtpProvider));
    }

    public function update(SmtpProviderRequest $request, SmtpProvider $smtpProvider): JsonResponse
    {
        $this->checkOwnership($request->user(), $smtpProvider);

        $data = $request->validated();

        if (! empty($data['is_default']) && $data['is_default']) {
            $request->user()->smtpProviders()->where('id', '!=', $smtpProvider->id)->update(['is_default' => false]);
        }

        $smtpProvider->update($data);

        return response()->json($this->providerPayload($smtpProvider));
    }

    public function destroy(Request $request, SmtpProvider $smtpProvider): JsonResponse
    {
        $this->checkOwnership($request->user(), $smtpProvider);

        $smtpProvider->delete();

        return response()->json(['message' => 'Provider deleted.']);
    }

    public function test(Request $request, SmtpProvider $smtpProvider): JsonResponse
    {
        $this->checkOwnership($request->user(), $smtpProvider);

        $data = $request->validate([
            'to' => ['required', 'email'],
        ]);

        try {
            /** @var \App\Services\SmtpProviderService $service */
            $service = app(\App\Services\SmtpProviderService::class);
            $mailer  = $service->buildMailer($smtpProvider);

            $mailer->raw(
                "This is a test email from SMTP Queue Manager to verify your provider [{$smtpProvider->name}] is configured correctly.",
                function (\Illuminate\Mail\Message $msg) use ($smtpProvider, $data) {
                    $msg->to($data['to'])
                        ->from($smtpProvider->from_address, $smtpProvider->from_name)
                        ->subject('SMTP Queue Manager — Provider Test');
                },
            );

            $smtpProvider->resetFailures();

            return response()->json(['message' => 'Test email sent successfully.', 'provider' => $smtpProvider->name]);
        } catch (\Throwable $e) {
            $smtpProvider->recordFailure();

            return response()->json(['message' => 'Test failed: ' . $e->getMessage()], 422);
        }
    }

    private function checkOwnership(mixed $user, SmtpProvider $provider): void
    {
        abort_if($provider->user_id !== $user->id, 403, 'Access denied.');
    }

    private function providerPayload(SmtpProvider $p): array
    {
        return [
            'id'                   => $p->id,
            'name'                 => $p->name,
            'driver'               => $p->driver,
            'host'                 => $p->host,
            'port'                 => $p->port,
            'encryption'           => $p->encryption,
            'username'             => $p->username,
            'from_address'         => $p->from_address,
            'from_name'            => $p->from_name,
            'daily_limit'          => $p->daily_limit,
            'sent_today'           => $p->sent_today,
            'priority'             => $p->priority,
            'is_active'            => $p->is_active,
            'is_default'           => $p->is_default,
            'is_healthy'           => $p->isHealthy(),
            'consecutive_failures' => $p->consecutive_failures,
            'last_used_at'         => $p->last_used_at?->toIso8601String(),
            'email_messages_count' => $p->email_messages_count ?? null,
            'created_at'           => $p->created_at->toIso8601String(),
        ];
    }
}
