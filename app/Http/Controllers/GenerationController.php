<?php

namespace App\Http\Controllers;

use App\Actions\RefreshGeneration;
use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Http\Requests\GenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeError;
use App\Pricing\Estimator;
use App\Support\Nanodollars;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function __construct(
        private readonly PixelforgeClient $pixelforge,
        private readonly Estimator $estimator,
        private readonly Ledger $ledger,
    ) {}

    /**
     * The Generate page.
     */
    public function create(Request $request): Response
    {
        // "Try again" on a failed generation opens this page with its settings filled in.
        $from = $request->user()->generations()->find($request->integer('from'));
        $prefill = $from?->only(['prompt', 'size', 'quality', 'reference_images']);

        try {
            $pricing = $this->pixelforge->pricing();
        } catch (PixelforgeError) {
            return Inertia::render('Generate', ['pricing' => null, 'prefill' => $prefill]);
        }

        return Inertia::render('Generate', [
            'pricing' => [
                'sizes' => $pricing->sizes(),
                'qualities' => $pricing->qualities(),
                'rates' => $pricing->rates->toArray(),
                'output_tokens' => $pricing->outputTokens,
                'reasoning_tokens' => $pricing->reasoningTokens,
                'markup_percent' => (int) config('pixelforge.markup_percent'),
            ],
            'prefill' => $prefill,
        ]);
    }

    /**
     * Live price range for the form, computed on the server so there is one pricing implementation.
     */
    public function estimate(GenerationRequest $request): JsonResponse
    {
        $pricing = $this->pixelforge->pricing();
        $estimate = $this->estimator->estimate(
            $request->prompt(), $request->string('size'), $request->string('quality'), count($request->referenceImages()), $pricing,
        );
        $balance = $this->ledger->balance($request->user());

        return response()->json([
            'min' => GenerationResource::money($estimate->minCharge),
            'max' => GenerationResource::money($estimate->maxCharge),
            'tokens' => [
                'min' => (array) $estimate->minTokens,
                'max' => (array) $estimate->maxTokens,
            ],
            'can_afford' => $balance >= $estimate->maxCharge,
            'short_by' => GenerationResource::money(max(0, $estimate->maxCharge - $balance)),
        ]);
    }

    public function store(GenerationRequest $request): RedirectResponse
    {
        $estimate = $this->estimator->estimate(
            $request->prompt(), $request->string('size'), $request->string('quality'), count($request->referenceImages()), $this->pixelforge->pricing(),
        );

        $generation = DB::transaction(function () use ($request, $estimate): Generation {
            $generation = $request->user()->generations()->create([
                'uuid' => (string) Str::uuid(),
                'status' => GenerationStatus::Pending,
                'prompt' => $request->prompt(),
                'size' => $request->string('size'),
                'quality' => $request->string('quality'),
                'reference_images' => $request->referenceImages(),
                'estimated_min_charge' => $estimate->minCharge,
                'estimated_max_charge' => $estimate->maxCharge,
            ]);

            if (! $this->ledger->hold($generation)) {
                throw ValidationException::withMessages([
                    'balance' => 'Your balance is too low for this image (up to '.Nanodollars::format($estimate->maxCharge).'). Buy credits or pick a cheaper size or quality.',
                ]);
            }

            return $generation;
        });

        SubmitGeneration::dispatch($generation);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Sent to Pixelforge. You will pay the actual cost, at most '.Nanodollars::format($estimate->maxCharge).'.',
        ]);

        return to_route('history');
    }

    /**
     * The History page. Polls itself while anything is still in progress.
     */
    public function index(Request $request): Response
    {
        $generations = $request->user()->generations()->latest('id')->paginate(12);

        return Inertia::render('History', [
            'generations' => GenerationResource::collection($generations),
            'hasActive' => $request->user()->generations()
                ->whereIn('status', [GenerationStatus::Pending, GenerationStatus::Queued, GenerationStatus::Processing])
                ->exists(),
        ]);
    }

    /**
     * "Check now": ask Pixelforge for the latest state instead of waiting for a webhook.
     */
    public function refresh(Request $request, Generation $generation, RefreshGeneration $refresh): RedirectResponse
    {
        abort_unless($generation->user_id === $request->user()->id, 404);

        try {
            $refresh->handle($generation);
        } catch (PixelforgeError $error) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Could not reach Pixelforge ('.$error->errorCode.'). Status will update automatically.']);
        }

        return back();
    }
}
