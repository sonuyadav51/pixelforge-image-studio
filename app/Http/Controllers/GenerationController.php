<?php

namespace App\Http\Controllers;

use App\Actions\CreateGeneration;
use App\Actions\RefreshGeneration;
use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Http\Requests\GenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeError;
use App\Pixelforge\PricingUnavailable;
use App\Pricing\Estimator;
use App\Support\Nanodollars;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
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
        } catch (PricingUnavailable) {
            return Inertia::render('Generate', ['pricing' => null, 'prefill' => $prefill, ...$this->recent($request)]);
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
            ...$this->recent($request),
        ]);
    }

    /**
     * Live price range for the form, computed on the server so there is one pricing implementation.
     */
    public function estimate(GenerationRequest $request): JsonResponse
    {
        $pricing = $this->pixelforge->pricing();
        $estimate = $this->estimator->estimate(
            $request->prompt(), $request->string('size')->toString(), $request->string('quality')->toString(), count($request->referenceImages()), $pricing,
        );
        $balance = $this->ledger->balance($request->user());

        return response()->json([
            'min' => GenerationResource::money($estimate->minCharge),
            'max' => GenerationResource::money($estimate->maxCharge),
            'tokens' => [
                'min' => (array) $estimate->minTokens,
                'max' => (array) $estimate->maxTokens,
            ],
            // The most each quality could cost at this size, so the page can point to a cheaper option.
            'max_by_quality' => collect($pricing->qualities())->mapWithKeys(fn (string $quality) => [
                $quality => GenerationResource::money($this->estimator->estimate(
                    $request->prompt(), $request->string('size')->toString(), $quality, count($request->referenceImages()), $pricing,
                )->maxCharge),
            ]),
            'can_afford' => $balance >= $estimate->maxCharge,
            'short_by' => GenerationResource::money(max(0, $estimate->maxCharge - $balance)),
        ]);
    }

    public function store(GenerationRequest $request, CreateGeneration $create): RedirectResponse
    {
        $generation = $create->handle(
            $request->user(), $request->prompt(), $request->string('size')->toString(), $request->string('quality')->toString(), $request->referenceImages(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Sent to Pixelforge. You will pay the actual cost, at most '.Nanodollars::format($generation->estimated_max_charge).'.',
        ]);

        // Stay on the Generate page: the new image appears in "Recent" below and updates live.
        return to_route('generate');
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
     * The latest images for the Generate page, and whether any is still in progress (to poll).
     *
     * @return array{recent: AnonymousResourceCollection, hasActive: bool}
     */
    private function recent(Request $request): array
    {
        return [
            'recent' => GenerationResource::collection($request->user()->generations()->latest('id')->limit(6)->get()),
            'hasActive' => $request->user()->generations()
                ->whereIn('status', [GenerationStatus::Pending, GenerationStatus::Queued, GenerationStatus::Processing])
                ->exists(),
        ];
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
