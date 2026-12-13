<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\ApplyGenerationUpdate;
use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Support\PixelforgeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Receives Pixelforge webhooks (signature already checked by VerifyPixelforgeSignature).
 *
 * Delivery is at least once and in any order, so:
 *  - the event id is stored with a unique index; a second delivery is acknowledged and ignored;
 *  - storing the event and applying it happen in one transaction: if applying fails, the
 *    event is not marked as seen, we answer 500 and Pixelforge retries it later;
 *  - ApplyGenerationUpdate never moves a status backwards.
 */
class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, ApplyGenerationUpdate $apply): JsonResponse
    {
        $event = json_decode($request->getContent(), true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            return response()->json(['error' => 'Malformed event.'], 400);
        }

        $object = $event['data']['object'] ?? null;
        $isGenerationEvent = str_starts_with($event['type'], 'generation.') && is_array($object);

        $result = DB::transaction(function () use ($event, $object, $isGenerationEvent, $request, $apply): string {
            $generation = $isGenerationEvent ? Generation::findForPixelforgeObject($object) : null;

            // Lock the generation first. Inserting the event takes a key-share lock on it (foreign key),
            // and taking FOR UPDATE afterwards could deadlock with another event for the same generation.
            if ($generation !== null) {
                Generation::query()->lockForUpdate()->find($generation->id);
            }

            // Returns 0 when this event id was stored before: a duplicate delivery.
            $inserted = WebhookEvent::query()->insertOrIgnore([
                'event_id' => $event['id'],
                'type' => $event['type'],
                'generation_id' => $generation?->id,
                'delivery_attempt' => (int) $request->header('Pixelforge-Delivery-Attempt') ?: null,
                'payload' => json_encode($event),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return 'duplicate';
            }

            if ($generation === null) {
                return $isGenerationEvent ? 'unknown_generation' : 'ignored';
            }

            $apply->handle($generation, $object);

            return 'applied';
        });

        $context = [
            'event_id' => $event['id'],
            'type' => $event['type'],
            'result' => $result,
            'delivery_attempt' => $request->header('Pixelforge-Delivery-Attempt'),
            'pixelforge_id' => $object['id'] ?? null,
        ];

        if ($result === 'unknown_generation') {
            PixelforgeLog::warning('webhook.unknown_generation', $context);
        } else {
            PixelforgeLog::info('webhook.received', $context);
        }

        return response()->json(['status' => $result]);
    }
}
