<script setup lang="ts">
import {
    Head,
    Link,
    useForm,
    useHttp,
    usePage,
    usePoll,
} from '@inertiajs/vue3';
import { onKeyStroke, useDebounceFn } from '@vueuse/core';
import {
    ChevronDown,
    CircleAlert,
    ImagePlus,
    RectangleHorizontal,
    RectangleVertical,
    Sparkles,
    Square,
} from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import Amount from '@/components/pixelforge/Amount.vue';
import GenerationGrid from '@/components/pixelforge/GenerationGrid.vue';
import ReferenceImageField from '@/components/pixelforge/ReferenceImageField.vue';
import SegmentedControl from '@/components/pixelforge/SegmentedControl.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { estimate as estimateRoute, generate, history } from '@/routes';
import { store } from '@/routes/generations';
import type { Estimate, Generation, Pricing } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Generate', href: generate() }] },
});

type Prefill = {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};

const props = defineProps<{
    pricing: Pricing | null;
    prefill: Prefill | null;
    recent: { data: Generation[] };
    hasActive: boolean;
}>();

const page = usePage();
const MAX_PROMPT = 4000;
const MAX_REFERENCES = 4;

const form = useForm({
    prompt: props.prefill?.prompt ?? '',
    size: props.prefill?.size ?? '1024x1024',
    quality: props.prefill?.quality ?? 'medium',
    reference_images: [...(props.prefill?.reference_images ?? [])] as string[],
});

/* ---------- Options ---------- */

const sizeMeta: Record<string, { label: string; icon: unknown }> = {
    '1024x1024': { label: 'Square', icon: Square },
    '1536x1024': { label: 'Landscape', icon: RectangleHorizontal },
    '1024x1536': { label: 'Portrait', icon: RectangleVertical },
};
const qualityHints: Record<string, string> = {
    low: 'Fast drafts, cheapest',
    medium: 'Good for most uses',
    high: 'Most detail, costs most',
};

const sizeOptions = computed(() =>
    (props.pricing?.sizes ?? []).map((size) => ({
        value: size,
        label: sizeMeta[size]?.label ?? size,
        icon: sizeMeta[size]?.icon,
        title: size.replace('x', ' x '),
    })),
);
const qualityOptions = computed(() =>
    (props.pricing?.qualities ?? []).map((quality) => ({
        value: quality,
        label: quality.charAt(0).toUpperCase() + quality.slice(1),
        title: qualityHints[quality],
    })),
);

/* ---------- Live estimate: priced on the server, one pricing implementation ---------- */

const http = useHttp<
    {
        prompt: string;
        size: string;
        quality: string;
        reference_images: string[];
    },
    Estimate
>({ prompt: '', size: '', quality: '', reference_images: [] });

const refreshEstimate = useDebounceFn(() => {
    if (!props.pricing) {
        return;
    }
    http.cancel();
    http.prompt = form.prompt;
    http.size = form.size;
    http.quality = form.quality;
    http.reference_images = form.reference_images.filter(
        (url) => url.trim() !== '',
    );
    http.post(estimateRoute().url).catch(() => {});
}, 250);

watch(
    () => [form.prompt, form.size, form.quality, [...form.reference_images]],
    refreshEstimate,
);
onMounted(refreshEstimate);

const estimate = computed(() => http.response);
const characters = computed(() => [...form.prompt].length);
const showDetails = ref(false);

/* ---------- Live status of recent images ---------- */

const { start, stop } = usePoll(
    3000,
    { only: ['recent', 'hasActive', 'balance'] },
    { autoStart: props.hasActive, keepAlive: false },
);
watch(
    () => props.hasActive,
    (active) => (active ? start() : stop()),
);

/* ---------- Actions ---------- */

const testKeywords = [
    { keyword: '[fail]', hint: 'accepted, then fails (free)' },
    { keyword: '[slow]', hint: 'takes 60 to 90 seconds' },
    { keyword: '[duplicate]', hint: 'every webhook sent twice' },
    { keyword: '[succeed]', hint: 'never fails at random' },
    { keyword: '[blocked]', hint: 'rejected by content policy' },
    { keyword: '[overloaded]', hint: 'Pixelforge says busy' },
];

function addKeyword(keyword: string): void {
    form.prompt = form.prompt.includes(keyword)
        ? form.prompt
        : `${form.prompt.trimEnd()} ${keyword}`.trimStart();
}

function addReference(): void {
    if (form.reference_images.length < MAX_REFERENCES) {
        form.reference_images.push('');
    }
}

function removeReference(index: number): void {
    form.reference_images.splice(index, 1);
}

const referenceIndexes = computed(() =>
    form.reference_images.map((_, index) => index),
);

function referenceError(index: number): string | undefined {
    return (form.errors as Record<string, string>)[`reference_images.${index}`];
}

const canSubmit = computed(
    () =>
        !!props.pricing &&
        form.prompt.trim() !== '' &&
        characters.value <= MAX_PROMPT &&
        (estimate.value?.can_afford ?? true) &&
        !form.processing,
);

function submit(): void {
    if (!canSubmit.value) {
        return;
    }
    form.transform((data) => ({
        ...data,
        reference_images: data.reference_images.filter(
            (url) => url.trim() !== '',
        ),
    })).post(store().url, {
        preserveScroll: true,
        onSuccess: () => form.reset('prompt', 'reference_images'),
    });
}

// Cmd/Ctrl + Enter sends, like most AI apps.
onKeyStroke('Enter', (event) => {
    if (event.metaKey || event.ctrlKey) {
        event.preventDefault();
        submit();
    }
});

const errorFor = (key: string): string | undefined =>
    (form.errors as Record<string, string>)[key];

/* ---------- Cost details ---------- */

const tokenRows = computed(() => {
    const e = estimate.value;
    if (!e || !props.pricing) {
        return [];
    }
    const r = props.pricing.rates;

    return [
        {
            label: 'Prompt text',
            min: e.tokens.min.inputText,
            max: e.tokens.max.inputText,
            rate: r.input_text_tokens,
            note: 'about 1 per 4 characters',
        },
        {
            label: 'Reference images',
            min: e.tokens.min.inputImage,
            max: e.tokens.max.inputImage,
            rate: r.input_image_tokens,
            note: '765 per image',
        },
        {
            label: 'Image output',
            min: e.tokens.min.output,
            max: e.tokens.max.output,
            rate: r.output_tokens,
            note: 'exact, by size and quality',
        },
        {
            label: 'Reasoning',
            min: e.tokens.min.reasoning,
            max: e.tokens.max.reasoning,
            rate: r.reasoning_tokens,
            note: 'known after it runs',
        },
    ];
});

const formatTokens = (min: number, max: number): string =>
    min === max
        ? min.toLocaleString()
        : `${min.toLocaleString()} to ${max.toLocaleString()}`;

const cheaperOptions = computed(() => {
    const e = estimate.value;
    if (!e?.max_by_quality) {
        return [];
    }
    const qualities = props.pricing?.qualities ?? [];
    const current = qualities.indexOf(form.quality);

    return qualities
        .slice(0, Math.max(current, 0))
        .reverse()
        .filter((quality) => e.max_by_quality[quality])
        .map((quality) => ({
            quality,
            label: quality.charAt(0).toUpperCase() + quality.slice(1),
            max: e.max_by_quality[quality],
        }));
});
</script>

<template>
    <Head title="Generate" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-4 md:p-6">
        <Alert v-if="!pricing" variant="destructive">
            <CircleAlert />
            <AlertTitle>Prices are unavailable</AlertTitle>
            <AlertDescription>
                We could not load Pixelforge's price list, so we cannot show a
                cost or send images right now. Nothing was charged. Reload the
                page in a minute.
            </AlertDescription>
        </Alert>

        <section v-else>
            <h1 class="mb-1 text-xl font-semibold">What do you want to see?</h1>
            <p class="mb-4 text-sm text-muted-foreground">
                You see the price before you send and pay only the actual cost.
                Failed images are free.
            </p>

            <!-- Composer -->
            <form
                class="rounded-2xl border bg-card shadow-sm transition-shadow focus-within:shadow-md focus-within:ring-2 focus-within:ring-ring/30"
                @submit.prevent="submit"
            >
                <div class="relative">
                    <label for="prompt" class="sr-only">Prompt</label>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="3"
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                        class="block max-h-64 min-h-24 w-full resize-y rounded-t-2xl bg-transparent px-4 pt-4 pb-6 text-base outline-none placeholder:text-muted-foreground md:text-sm"
                    />
                    <span
                        class="pointer-events-none absolute right-4 bottom-1.5 text-[11px] tabular-nums"
                        :class="
                            characters > MAX_PROMPT
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                        >{{ characters.toLocaleString() }} /
                        {{ MAX_PROMPT.toLocaleString() }}</span
                    >
                </div>

                <div
                    v-if="form.reference_images.length"
                    class="grid gap-2 border-t px-4 py-3"
                >
                    <p class="text-xs text-muted-foreground">
                        Reference images guide the style. Each one adds 765
                        input tokens.
                    </p>
                    <ReferenceImageField
                        v-for="index in referenceIndexes"
                        :key="index"
                        v-model="form.reference_images[index]"
                        :position="index + 1"
                        :error="referenceError(index)"
                        @remove="removeReference(index)"
                    />
                </div>

                <!-- Toolbar: options, price and the main action, always in view -->
                <div
                    class="flex flex-wrap items-center gap-2 border-t px-3 py-2.5"
                >
                    <SegmentedControl
                        v-model="form.size"
                        label="Size"
                        :options="sizeOptions"
                    />
                    <SegmentedControl
                        v-model="form.quality"
                        label="Quality"
                        :options="qualityOptions"
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        :disabled="
                            form.reference_images.length >= MAX_REFERENCES
                        "
                        @click="addReference"
                    >
                        <ImagePlus />
                        Reference
                        <span
                            v-if="form.reference_images.length"
                            class="text-muted-foreground"
                            >{{ form.reference_images.length }}/{{
                                MAX_REFERENCES
                            }}</span
                        >
                    </Button>

                    <div class="ml-auto flex items-center gap-2">
                        <button
                            type="button"
                            class="flex items-center gap-1 rounded-md px-2 py-1 text-right text-xs hover:bg-accent"
                            :aria-expanded="showDetails"
                            aria-controls="cost-details"
                            @click="showDetails = !showDetails"
                        >
                            <span v-if="estimate" class="leading-tight">
                                <span class="block text-muted-foreground"
                                    >Estimated</span
                                >
                                <span
                                    class="font-semibold tabular-nums"
                                    :class="http.processing && 'opacity-60'"
                                    >{{ estimate.min.display }} to
                                    {{ estimate.max.display }}</span
                                >
                            </span>
                            <Skeleton v-else class="h-8 w-24" />
                            <ChevronDown
                                class="size-3.5 text-muted-foreground transition-transform"
                                :class="showDetails && 'rotate-180'"
                            />
                        </button>
                        <Button
                            type="submit"
                            :disabled="!canSubmit"
                            class="bg-gradient-to-r from-indigo-600 via-violet-600 to-pink-600 text-white shadow-sm hover:opacity-95"
                            title="Generate (Cmd or Ctrl + Enter)"
                        >
                            <Spinner v-if="form.processing" />
                            <Sparkles v-else />
                            Generate
                        </Button>
                    </div>
                </div>

                <!-- Cost details, on request -->
                <div
                    v-if="showDetails && estimate"
                    id="cost-details"
                    class="grid gap-3 border-t px-4 py-3 text-xs md:grid-cols-[1fr_16rem]"
                >
                    <table class="w-full">
                        <tbody>
                            <tr
                                v-for="row in tokenRows"
                                :key="row.label"
                                class="border-b last:border-0"
                            >
                                <td class="py-1.5">
                                    {{ row.label }}
                                    <span class="text-muted-foreground"
                                        >· {{ row.note }}, ${{ row.rate }} per
                                        1M</span
                                    >
                                </td>
                                <td class="py-1.5 text-right tabular-nums">
                                    {{ formatTokens(row.min, row.max) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="space-y-2 text-muted-foreground">
                        <p>
                            You pay the actual cost when the image is ready,
                            never more than
                            <strong class="text-foreground"
                                ><Amount :money="estimate.max" /></strong
                            >. That is Pixelforge's token price plus our
                            {{ pricing.markup_percent }}% fee. We hold the
                            maximum and refund the difference right after.
                        </p>
                        <p v-if="cheaperOptions.length">
                            Want to spend less?
                            <template
                                v-for="(option, index) in cheaperOptions"
                                :key="option.quality"
                            >
                                <button
                                    type="button"
                                    class="font-medium text-foreground underline underline-offset-4"
                                    @click="form.quality = option.quality"
                                >
                                    {{ option.label }}</button
                                >&nbsp;costs at most {{ option.max.display
                                }}{{
                                    index < cheaperOptions.length - 1
                                        ? ','
                                        : '.'
                                }}
                            </template>
                        </p>
                    </div>
                </div>
            </form>

            <!-- Under the composer: balance, errors, test keywords -->
            <div
                class="mt-2 flex flex-wrap items-start justify-between gap-2 px-1 text-xs"
            >
                <div class="space-y-1">
                    <p class="text-muted-foreground">
                        Balance
                        <Amount :money="page.props.balance" />
                        <template v-if="estimate && !estimate.can_afford">
                            ·
                            <span class="text-destructive"
                                >You need
                                <Amount :money="estimate.short_by" /> more. Use
                                "Buy credits" in the sidebar or pick a lower
                                quality.</span
                            >
                        </template>
                    </p>
                    <InputError :message="form.errors.prompt" />
                    <InputError :message="form.errors.size" />
                    <InputError :message="form.errors.quality" />
                    <InputError :message="form.errors.reference_images" />
                    <InputError :message="errorFor('balance')" />
                    <InputError :message="errorFor('daily_limit')" />
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    <span class="text-muted-foreground"
                        >Test (simulated API):</span
                    >
                    <button
                        v-for="item in testKeywords"
                        :key="item.keyword"
                        type="button"
                        :title="item.hint"
                        class="rounded border bg-muted/50 px-1.5 py-0.5 font-mono text-[11px] hover:bg-accent"
                        @click="addKeyword(item.keyword)"
                    >
                        {{ item.keyword }}
                    </button>
                </div>
            </div>
        </section>

        <!-- Recent images, updating live -->
        <section>
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold">Recent</h2>
                <Link
                    v-if="recent.data.length"
                    :href="history()"
                    class="text-xs text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                    >View all</Link
                >
            </div>
            <p
                v-if="recent.data.length === 0"
                class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                Your images will appear here as they are made.
            </p>
            <GenerationGrid v-else :generations="recent.data" />
        </section>
    </div>
</template>
