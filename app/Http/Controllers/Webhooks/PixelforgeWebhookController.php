<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\ApplyGenerationUpdate;
use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

        if ($result === 'unknown_generation') {
            Log::warning('Pixelforge webhook for a generation we do not know', ['event_id' => $event['id']]);
        }

        return response()->json(['status' => $result]);
    }
}
