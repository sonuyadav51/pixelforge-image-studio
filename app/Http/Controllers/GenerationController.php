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
use App\Pricing\CostCalculator;
use App\Pricing\Estimate;
use App\Pricing\Estimator;
use App\Pricing\Rates;
use App\Pricing\TokenUsage;
use App\Support\Nanodollars;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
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
                // Limits and token facts the form shows, from one place (the server).
                'limits' => [
                    'max_prompt_characters' => GenerationRequest::MAX_PROMPT_CHARACTERS,
                    'max_reference_images' => GenerationRequest::MAX_REFERENCE_IMAGES,
                    'characters_per_text_token' => $pricing->charactersPerTextToken,
                    'tokens_per_reference_image' => $pricing->tokensPerReferenceImage,
                    'default_size' => $pricing->sizes()[0] ?? '1024x1024',
                    'default_quality' => in_array('medium', $pricing->qualities(), true) ? 'medium' : ($pricing->qualities()[0] ?? 'medium'),
                    'upload_max_kilobytes' => (int) config('pixelforge.reference_uploads.max_kilobytes'),
                    'uploads_base_url' => rtrim(Storage::disk((string) config('pixelforge.reference_uploads.disk'))->url(''), '/').'/',
                ],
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
            'min' => Nanodollars::toMoney($estimate->minCharge),
            'max' => Nanodollars::toMoney($estimate->maxCharge),
            'tokens' => [
                'min' => (array) $estimate->minTokens,
                'max' => (array) $estimate->maxTokens,
            ],
            // Pixelforge cost (before our fee) of each token type, min and max, for the breakdown table.
            'line_costs' => $this->lineCosts($estimate, $pricing->rates),
            // The most each quality could cost at this size, so the page can point to a cheaper option.
            'max_by_quality' => collect($pricing->qualities())->mapWithKeys(fn (string $quality) => [
                $quality => Nanodollars::toMoney($this->estimator->estimate(
                    $request->prompt(), $request->string('size')->toString(), $quality, count($request->referenceImages()), $pricing,
                )->maxCharge),
            ]),
            'can_afford' => $balance >= $estimate->maxCharge,
            'short_by' => Nanodollars::toMoney(max(0, $estimate->maxCharge - $balance)),
        ]);
    }

    /**
     * @return array<string, array{min: array{display: string, exact: string}|null, max: array{display: string, exact: string}|null}>
     */
    private function lineCosts(Estimate $estimate, Rates $rates): array
    {
        $calculator = app(CostCalculator::class);
        $only = fn (TokenUsage $usage, string $type): TokenUsage => new TokenUsage(
            $type === 'inputText' ? $usage->inputText : 0,
            $type === 'inputImage' ? $usage->inputImage : 0,
            $type === 'output' ? $usage->output : 0,
            $type === 'reasoning' ? $usage->reasoning : 0,
        );

        $lines = [];
        foreach (['inputText', 'inputImage', 'output', 'reasoning'] as $type) {
            $lines[$type] = [
                'min' => Nanodollars::toMoney($calculator->providerCost($only($estimate->minTokens, $type), $rates)),
                'max' => Nanodollars::toMoney($calculator->providerCost($only($estimate->maxTokens, $type), $rates)),
            ];
        }

        return $lines;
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
     * The History page: a compact list with a status filter and totals. Polls while anything is in progress.
     */
    public function index(Request $request): Response
    {
        $filter = in_array($request->query('status'), ['active', 'succeeded', 'failed'], true)
            ? (string) $request->query('status')
            : 'all';

        $generations = $request->user()->generations()
            ->when($filter === 'active', fn ($query) => $query->inProgress())
            ->when(in_array($filter, ['succeeded', 'failed'], true), fn ($query) => $query->where('status', $filter))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $monthStart = now('UTC')->startOfMonth();
        $mine = fn () => $request->user()->generations();

        return Inertia::render('History', [
            'generations' => GenerationResource::collection($generations),
            'filter' => $filter,
            'totals' => [
                'spent_this_month' => Nanodollars::toMoney((int) $mine()->where('status', GenerationStatus::Succeeded)->where('completed_at', '>=', $monthStart)->sum('charged')),
                'images' => $mine()->where('status', GenerationStatus::Succeeded)->count(),
                'failed' => $mine()->where('status', GenerationStatus::Failed)->count(),
                'in_progress' => $mine()->inProgress()->count(),
            ],
            'hasActive' => $mine()->inProgress()->exists(),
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
                ->inProgress()
                ->exists(),
        ];
    }

    /**
     * "Check now": ask Pixelforge for the latest state instead of waiting for a webhook.
     */
    public function refresh(Request $request, Generation $generation, RefreshGeneration $refresh): RedirectResponse
    {
        abort_unless($request->user()->can('view', $generation), 404);

        try {
            $refresh->handle($generation);
        } catch (PixelforgeError $error) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Could not reach Pixelforge ('.$error->errorCode.'). Status will update automatically.']);
        }

        return back();
    }
}
