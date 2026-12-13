<script setup lang="ts">
import { Head, useForm, useHttp, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { CircleAlert, ImagePlus, Info, Sparkles } from '@lucide/vue';
import { computed, onMounted, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import Amount from '@/components/pixelforge/Amount.vue';
import ChoiceCards from '@/components/pixelforge/ChoiceCards.vue';
import ReferenceImageField from '@/components/pixelforge/ReferenceImageField.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { estimate as estimateRoute, generate } from '@/routes';
import { store } from '@/routes/generations';
import type { Estimate, Pricing } from '@/types';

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

const sizeLabels: Record<string, string> = {
    '1024x1024': 'Square',
    '1536x1024': 'Landscape',
    '1024x1536': 'Portrait',
};
const qualityHints: Record<string, string> = {
    low: 'Fast drafts',
    medium: 'Good for most uses',
    high: 'Most detail, costs most',
};

const sizeOptions = computed(() =>
    (props.pricing?.sizes ?? []).map((size) => ({
        value: size,
        label: sizeLabels[size] ?? size,
        hint: size.replace('x', ' x '),
    })),
);
const qualityOptions = computed(() =>
    (props.pricing?.qualities ?? []).map((quality) => ({
        value: quality,
        label: quality.charAt(0).toUpperCase() + quality.slice(1),
        hint: qualityHints[quality],
    })),
);

/* Live estimate: the server prices it, so there is one pricing implementation. */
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

function submit(): void {
    form.transform((data) => ({
        ...data,
        reference_images: data.reference_images.filter(
            (url) => url.trim() !== '',
        ),
    })).post(store().url);
}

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
            note: 'about 1 per 4 characters, exact count known after',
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
            note: 'exact, set by size and quality',
        },
        {
            label: 'Reasoning',
            min: e.tokens.min.reasoning,
            max: e.tokens.max.reasoning,
            rate: r.reasoning_tokens,
            note: 'varies per image, known after',
        },
    ];
});

const cheaperOptions = computed(() => {
    const e = estimate.value;
    if (!e?.max_by_quality) {
        return [];
    }
    const qualities = props.pricing?.qualities ?? [];
    const current = qualities.indexOf(form.quality);

    // Lower qualities than the selected one, cheapest last (the list is ordered low to high).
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

const formatTokens = (min: number, max: number): string =>
    min === max
        ? min.toLocaleString()
        : `${min.toLocaleString()} to ${max.toLocaleString()}`;

const canSubmit = computed(
    () =>
        !!props.pricing &&
        form.prompt.trim() !== '' &&
        characters.value <= MAX_PROMPT &&
        (estimate.value?.can_afford ?? true) &&
        !form.processing,
);
</script>

<template>
    <Head title="Generate" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <div>
            <h1 class="text-xl font-semibold">Generate an image</h1>
            <p class="text-sm text-muted-foreground">
                Describe what you want. You see the price range before you send,
                and pay only the actual cost once the image is ready. Failed
                images are free.
            </p>
        </div>

        <Alert v-if="!pricing" variant="destructive">
            <CircleAlert />
            <AlertTitle>Prices are unavailable</AlertTitle>
            <AlertDescription>
                We could not load Pixelforge's price list, so we cannot show a
                cost or send images right now. Nothing was charged. Reload the
                page in a minute.
            </AlertDescription>
        </Alert>

        <form
            v-else
            class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]"
            @submit.prevent="submit"
        >
            <div class="flex flex-col gap-6">
                <!-- Prompt -->
                <section class="rounded-xl border bg-card p-4 md:p-5">
                    <div class="flex items-baseline justify-between">
                        <Label for="prompt" class="text-base">Prompt</Label>
                        <span
                            class="text-xs tabular-nums"
                            :class="
                                characters > MAX_PROMPT
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                            >{{ characters.toLocaleString() }} /
                            {{ MAX_PROMPT.toLocaleString() }}</span
                        >
                    </div>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="5"
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                        class="mt-2 w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                    />
                    <InputError :message="form.errors.prompt" />

                    <div class="mt-3">
                        <p class="text-xs text-muted-foreground">
                            Test keywords (Pixelforge is simulated). Click to
                            add one:
                        </p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <button
                                v-for="item in testKeywords"
                                :key="item.keyword"
                                type="button"
                                :title="item.hint"
                                class="rounded-md border bg-muted/50 px-2 py-0.5 font-mono text-xs hover:bg-accent"
                                @click="addKeyword(item.keyword)"
                            >
                                {{ item.keyword }}
                            </button>
                        </div>
                    </div>
                </section>

                <!-- Size and quality -->
                <section
                    class="grid gap-5 rounded-xl border bg-card p-4 md:p-5"
                >
                    <div class="grid gap-2">
                        <Label class="text-base">Size</Label>
                        <ChoiceCards
                            v-model="form.size"
                            name="size"
                            :options="sizeOptions"
                        />
                        <InputError :message="form.errors.size" />
                    </div>
                    <div class="grid gap-2">
                        <Label class="text-base">Quality</Label>
                        <ChoiceCards
                            v-model="form.quality"
                            name="quality"
                            :options="qualityOptions"
                        />
                        <InputError :message="form.errors.quality" />
                    </div>
                </section>

                <!-- Reference images -->
                <section class="rounded-xl border bg-card p-4 md:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <Label class="text-base"
                                >Reference images
                                <span class="font-normal text-muted-foreground"
                                    >(optional)</span
                                ></Label
                            >
                            <p class="text-xs text-muted-foreground">
                                Links to images that guide the style. Up to
                                {{ MAX_REFERENCES }}, each adds 765 input
                                tokens.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="
                                form.reference_images.length >= MAX_REFERENCES
                            "
                            @click="addReference"
                        >
                            <ImagePlus /> Add image link
                        </Button>
                    </div>

                    <div
                        v-if="form.reference_images.length"
                        class="mt-3 grid gap-2"
                    >
                        <ReferenceImageField
                            v-for="index in referenceIndexes"
                            :key="index"
                            v-model="form.reference_images[index]"
                            :position="index + 1"
                            :error="referenceError(index)"
                            @remove="removeReference(index)"
                        />
                    </div>
                    <InputError :message="form.errors.reference_images" />
                </section>
            </div>

            <!-- Cost panel -->
            <aside class="lg:sticky lg:top-4 lg:self-start">
                <section class="rounded-xl border bg-card p-4 md:p-5">
                    <h2 class="text-sm font-medium text-muted-foreground">
                        Estimated cost
                    </h2>

                    <template v-if="estimate">
                        <p
                            class="mt-1 text-2xl font-semibold tabular-nums"
                            :class="http.processing && 'opacity-60'"
                        >
                            <Amount :money="estimate.min" />
                            <span
                                class="mx-1 text-base font-normal text-muted-foreground"
                                >to</span
                            >
                            <Amount :money="estimate.max" />
                        </p>
                        <p class="mt-1 text-sm">
                            You pay the actual cost when the image is ready,
                            never more than
                            <strong><Amount :money="estimate.max" /></strong>.
                            Failed images cost nothing.
                        </p>

                        <p
                            v-if="cheaperOptions.length"
                            class="mt-3 rounded-md bg-muted/60 px-3 py-2 text-xs"
                        >
                            Want to spend less?
                            <template
                                v-for="(option, index) in cheaperOptions"
                                :key="option.quality"
                            >
                                <button
                                    type="button"
                                    class="font-medium underline underline-offset-4"
                                    @click="form.quality = option.quality"
                                >
                                    {{ option.label }}
                                </button>
                                costs at most {{ option.max.display
                                }}{{
                                    index < cheaperOptions.length - 1
                                        ? ','
                                        : '.'
                                }}
                            </template>
                        </p>

                        <table class="mt-4 w-full text-xs">
                            <thead class="text-muted-foreground">
                                <tr class="border-b">
                                    <th class="py-1.5 text-left font-medium">
                                        Tokens
                                    </th>
                                    <th class="py-1.5 text-right font-medium">
                                        Count
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in tokenRows"
                                    :key="row.label"
                                    class="border-b last:border-0"
                                >
                                    <td class="py-1.5">
                                        {{ row.label }}
                                        <span
                                            class="block text-[11px] text-muted-foreground"
                                            >{{ row.note }}, ${{ row.rate }} per
                                            1M</span
                                        >
                                    </td>
                                    <td
                                        class="py-1.5 text-right align-top tabular-nums"
                                    >
                                        {{ formatTokens(row.min, row.max) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <p
                            class="mt-3 flex gap-1.5 text-[11px] text-muted-foreground"
                        >
                            <Info class="mt-px size-3.5 shrink-0" />
                            Pixelforge's token price plus our
                            {{ pricing?.markup_percent }}% fee. We hold the
                            maximum while the image is made and refund the
                            difference right after.
                        </p>
                    </template>

                    <!-- Skeleton shaped like the panel while the first estimate loads -->
                    <div v-else class="mt-2 space-y-3" aria-busy="true">
                        <Skeleton class="h-8 w-48" />
                        <Skeleton class="h-4 w-full" />
                        <Skeleton class="h-4 w-3/4" />
                        <div class="space-y-2 pt-2">
                            <Skeleton v-for="i in 4" :key="i" class="h-6" />
                        </div>
                    </div>
                </section>
            </aside>

            <!-- Bottom bar: the main action -->
            <div
                class="flex flex-col gap-3 rounded-xl border bg-card p-4 sm:flex-row sm:items-center sm:justify-between lg:col-span-2"
            >
                <div class="text-sm">
                    <p>
                        Balance
                        <strong><Amount :money="page.props.balance" /></strong>
                        <template v-if="estimate">
                            · this image costs at most
                            <strong><Amount :money="estimate.max" /></strong>
                        </template>
                    </p>
                    <p
                        v-if="estimate && !estimate.can_afford"
                        class="text-destructive"
                    >
                        You need <Amount :money="estimate.short_by" /> more. Use
                        "Buy credits" in the sidebar, or pick a smaller size or
                        lower quality.
                    </p>
                    <InputError
                        :message="
                            (form.errors as Record<string, string>).balance
                        "
                    />
                    <InputError
                        :message="
                            (form.errors as Record<string, string>).daily_limit
                        "
                    />
                </div>
                <Button type="submit" size="lg" :disabled="!canSubmit">
                    <Spinner v-if="form.processing" />
                    <Sparkles v-else />
                    Generate image
                </Button>
            </div>
        </form>
    </div>
</template>
