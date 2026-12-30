<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhookEvent;
use App\Models\Integration;
use App\Models\WebhookEvent;
use App\Support\MetaWebhookResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IntegrationWebhookController extends Controller
{
    public function metaVerifyShared(Request $request, MetaWebhookResolver $resolver): Response
    {
        $integrationModel = $resolver->findIntegrationByVerifyToken($request->query('hub_verify_token'));

        return $this->verifyMetaRequest(
            $request,
            $resolver->verifyToken($integrationModel),
            $integrationModel
        );
    }

    public function metaVerify(Request $request, string $integration, MetaWebhookResolver $resolver): Response
    {
        $integrationModel = $this->findIntegrationByWebhookKey($integration);

        if (! $integrationModel || $integrationModel->platform !== 'meta' || ! in_array($integrationModel->status, ['draft', 'active'], true)) {
            $this->logRejectedWebhook($request, 'meta', $integrationModel, 'Meta verify rejected: invalid webhook key, platform, or status.');

            abort(404);
        }

        return $this->verifyMetaRequest(
            $request,
            $resolver->verifyToken($integrationModel),
            $integrationModel
        );
    }

    public function metaReceiveShared(Request $request, MetaWebhookResolver $resolver): JsonResponse
    {
        $payload = $this->payloadFromRequest($request);
        $integrationModel = $resolver->resolveIntegration($payload);

        if (! $integrationModel) {
            $this->logRejectedWebhook($request, 'meta', null, 'Meta webhook rejected: no active integration matched form_id or page_id.');

            abort(404);
        }

        return $this->receive($request, $integrationModel, 'meta');
    }

    public function metaReceive(Request $request, string $integration): JsonResponse
    {
        $integrationModel = $this->findIntegrationByWebhookKey($integration);

        if (! $integrationModel || $integrationModel->platform !== 'meta' || $integrationModel->status !== 'active') {
            $this->logRejectedWebhook($request, 'meta', $integrationModel, 'Meta webhook rejected: invalid webhook key, platform, or inactive integration.');

            abort(404);
        }

        return $this->receive($request, $integrationModel, 'meta');
    }

    private function verifyMetaRequest(Request $request, ?string $expectedVerifyToken, ?Integration $integrationModel): Response
    {
        $mode = $request->query('hub_mode');
        $verifyToken = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        if (
            $mode !== 'subscribe'
            || ! filled($expectedVerifyToken)
            || ! hash_equals($expectedVerifyToken, (string) $verifyToken)
        ) {
            $this->logRejectedWebhook($request, 'meta', $integrationModel, 'Meta verify rejected: verify token mismatch.');

            abort(403);
        }

        return response((string) $challenge, 200);
    }

    public function googleReceive(Request $request, Integration $integration): JsonResponse
    {
        abort_unless($integration->platform === 'google' && $integration->status === 'active', 404);

        if (! $this->googleKeyMatches($integration, $request)) {
            $message = 'Google webhook rejected: invalid google_key. Make sure the Google Ads Webhook Key matches this integration Webhook Secret.';

            $this->logRejectedWebhook($request, 'google', $integration, $message);
            $integration->forceFill([
                'last_error_at' => now(),
                'last_error_message' => $message,
            ])->save();

            return response()->json([
                'message' => 'Invalid google_key.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $this->receive($request, $integration, 'google', Response::HTTP_OK, (object) []);
    }

    public function tiktokReceive(Request $request, Integration $integration): JsonResponse
    {
        abort_unless($integration->platform === 'tiktok' && $integration->status === 'active', 404);

        return $this->receive($request, $integration, 'tiktok');
    }

    public function yad2Receive(Request $request, Integration $integration): JsonResponse
    {
        abort_unless($integration->platform === 'yad2' && $integration->status === 'active', 404);

        if (! $this->tokenMatches($integration, $request)) {
            $this->logRejectedWebhook($request, 'yad2', $integration, 'Yad2 webhook rejected: invalid token.');
            return response()->json(['message' => 'Invalid token.'], Response::HTTP_FORBIDDEN);
        }

        return $this->receive($request, $integration, 'yad2', Response::HTTP_OK, ['ok' => true, 'status' => 'success']);
    }

    public function genericReceive(Request $request, Integration $integration): JsonResponse
    {
        abort_unless($integration->platform === 'generic' && $integration->status === 'active', 404);

        if (! $this->tokenMatches($integration, $request)) {
            $this->logRejectedWebhook($request, 'generic', $integration, 'Generic webhook rejected: invalid token.');
            return response()->json(['message' => 'Invalid token.'], Response::HTTP_FORBIDDEN);
        }

        return $this->receive($request, $integration, 'generic', Response::HTTP_OK, [
            'ok' => true,
            'status' => 'success',
            'message' => 'Lead received successfully.',
        ]);
    }

    private function receive(
        Request $request,
        Integration $integration,
        string $platform,
        int $successStatus = Response::HTTP_ACCEPTED,
        mixed $responsePayload = null,
    ): JsonResponse
    {
        $payload = $this->payloadFromRequest($request);

        $event = WebhookEvent::create([
            'integration_id' => $integration->id,
            'platform' => $platform,
            'event_type' => $this->extractEventType($platform, $payload),
            'external_event_id' => $this->extractExternalEventId($payload),
            'external_form_id' => $this->extractExternalFormId($payload),
            'status' => 'received',
            'headers' => collect($request->headers->all())
                ->map(fn (array $values) => implode(', ', $values))
                ->all(),
            'payload' => $payload,
            'received_at' => now(),
        ]);

        $integration->forceFill([
            'last_webhook_at' => now(),
            'last_error_at' => null,
            'last_error_message' => null,
        ])->save();

        // Process immediately so webhooks work without a background queue worker.
        (new ProcessWebhookEvent($event->id))->handle();

        if (is_array($responsePayload)) {
            $responsePayload = array_merge([
                'event_id' => $event->id,
            ], $responsePayload);
        }

        return response()->json($responsePayload ?? [
            'status' => 'accepted',
            'event_id' => $event->id,
        ], $successStatus);
    }

    private function findIntegrationByWebhookKey(string $webhookKey): ?Integration
    {
        return Integration::where('webhook_key', $webhookKey)->first();
    }

    private function logRejectedWebhook(Request $request, string $platform, ?Integration $integration, string $message): void
    {
        WebhookEvent::create([
            'integration_id' => $integration?->id,
            'platform' => $platform,
            'event_type' => $request->isMethod('GET') ? 'webhook_verify' : $this->extractEventType($platform, $this->payloadFromRequest($request)),
            'external_event_id' => null,
            'external_form_id' => null,
            'status' => 'rejected',
            'headers' => collect($request->headers->all())
                ->map(fn (array $values) => implode(', ', $values))
                ->all(),
            'payload' => [
                'query' => $request->query(),
                'body' => $this->payloadFromRequest($request),
                'path' => $request->path(),
                'method' => $request->method(),
            ],
            'error_message' => $message,
            'received_at' => now(),
            'processed_at' => now(),
        ]);
    }

    private function extractEventType(string $platform, array $payload): string
    {
        return match ($platform) {
            'meta' => (string) (data_get($payload, 'entry.0.changes.0.field') ?: data_get($payload, 'object') ?: 'meta_event'),
            'google' => (string) (data_get($payload, 'lead_stage') ?: (data_get($payload, 'is_test') ? 'google_test_lead' : 'google_lead')),
            'tiktok' => (string) (data_get($payload, 'event') ?: data_get($payload, 'type') ?: 'tiktok_event'),
            default => (string) ($payload['event_type'] ?? 'generic_event'),
        };
    }

    private function extractExternalEventId(array $payload): ?string
    {
        foreach ([
            data_get($payload, 'event_id'),
            data_get($payload, 'id'),
            data_get($payload, 'lead_id'),
            data_get($payload, 'data.event_id'),
            data_get($payload, 'data.lead_id'),
            data_get($payload, 'entry.0.id'),
        ] as $candidate) {
            if (is_scalar($candidate) && (string) $candidate !== '') {
                return (string) $candidate;
            }
        }

        return null;
    }

    private function extractExternalFormId(array $payload): ?string
    {
        foreach ([
            data_get($payload, 'external_form_id'),
            data_get($payload, 'form_id'),
            data_get($payload, 'data.form_id'),
            data_get($payload, 'entry.0.changes.0.value.form_id'),
        ] as $candidate) {
            if (is_scalar($candidate) && (string) $candidate !== '') {
                return (string) $candidate;
            }
        }

        return null;
    }

    private function payloadFromRequest(Request $request): array
    {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            $payload = $request->all();
        }

        if (! is_array($payload)) {
            $payload = ['_raw' => $request->getContent()];
        }

        return $payload;
    }

    private function googleKeyMatches(Integration $integration, Request $request): bool
    {
        if (! filled($integration->webhook_secret)) {
            return true;
        }

        $providedKey = $this->extractGoogleKey($this->payloadFromRequest($request));

        return is_string($providedKey)
            && $providedKey !== ''
            && hash_equals($integration->webhook_secret, $providedKey);
    }

    private function tokenMatches(Integration $integration, Request $request): bool
    {
        if (! filled($integration->access_token)) {
            return true;
        }

        $authorization = (string) $request->header('Authorization');
        $provided = preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
            ? $matches[1]
            : ($request->header('X-API-Token') ?: $request->header('X-Webhook-Token') ?: $request->query('token'));

        return is_string($provided) && $provided !== '' && hash_equals($integration->access_token, $provided);
    }

    private function extractGoogleKey(array $payload): ?string
    {
        foreach ([
            data_get($payload, 'google_key'),
            data_get($payload, 'Google_key'),
            data_get($payload, 'data.google_key'),
        ] as $candidate) {
            if (is_scalar($candidate) && trim((string) $candidate) !== '') {
                return trim((string) $candidate);
            }
        }

        return null;
    }
}
