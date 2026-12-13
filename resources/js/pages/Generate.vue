<script setup lang="ts">
import { Head, Link, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { onKeyStroke } from '@vueuse/core';
import {
    ChevronDown,
    CircleAlert,
    ImagePlus,
    RectangleHorizontal,
    RectangleVertical,
    Sparkles,
    Square,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import Amount from '@/components/pixelforge/Amount.vue';
import CostDetails from '@/components/pixelforge/CostDetails.vue';
import GenerationGrid from '@/components/pixelforge/GenerationGrid.vue';
import ReferenceImageField from '@/components/pixelforge/ReferenceImageField.vue';
import SegmentedControl from '@/components/pixelforge/SegmentedControl.vue';
import TestKeywords from '@/components/pixelforge/TestKeywords.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { useEstimate } from '@/composables/useEstimate';
import { buyCreditsOpen } from '@/lib/buyCredits';
import { generate, history } from '@/routes';
import { store } from '@/routes/generations';
import type { Generation, Pricing } from '@/types';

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
const limits = computed(() => props.pricing?.limits);

const form = useForm({
    prompt: props.prefill?.prompt ?? '',
    size:
        props.prefill?.size ??
        props.pricing?.limits.default_size ??
        '1024x1024',
    quality:
        props.prefill?.quality ??
        props.pricing?.limits.default_quality ??
        'medium',
    reference_images: [...(props.prefill?.reference_images ?? [])] as string[],
});

/* ---------- Options ---------- */

const capitalise = (value: string): string =>
    value.charAt(0).toUpperCase() + value.slice(1);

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
        label: capitalise(quality),
        title: qualityHints[quality],
    })),
);

/* ---------- Live price (never stale, see useEstimate) ---------- */

const {
    estimate,
    state: estimateState,
    errors: estimateErrors,
    isUpdating,
} = useEstimate(
    () => ({
        prompt: form.prompt,
        size: form.size,
        quality: form.quality,
        reference_images: [...form.reference_images],
    }),
    computed(() => !!props.pricing),
);

const characters = computed(() => [...form.prompt].length);
const showDetails = ref(false);

/** Errors from submitting win; otherwise show what the live price check found. */
const errorFor = (key: string): string | undefined =>
    (form.errors as Record<string, string>)[key] ?? estimateErrors.value[key];

/* ---------- Live status of recent images ---------- */

const { start, stop } = usePoll(
    3000,
    { only: ['recent', 'hasActive', 'balance', 'reserved'] },
    { autoStart: props.hasActive, keepAlive: false },
);
watch(
    () => props.hasActive,
    (active) => (active ? start() : stop()),
);

/* ---------- Actions ---------- */

const promptField = ref<HTMLTextAreaElement | null>(null);
const promptHint = ref<string | null>(null);

function addKeyword(keyword: string): void {
    form.prompt = form.prompt.includes(keyword)
        ? form.prompt
        : `${form.prompt.trimEnd()} ${keyword}`.trimStart();
}

function addReference(): void {
    if (
        form.reference_images.length < (limits.value?.max_reference_images ?? 4)
    ) {
        form.reference_images.push('');
    }
}

function removeReference(index: number): void {
    form.reference_images.splice(index, 1);
}

const referenceIndexes = computed(() =>
    form.reference_images.map((_, index) => index),
);

const blocked = computed(
    () =>
        !props.pricing ||
        characters.value > (limits.value?.max_prompt_characters ?? 4000) ||
        estimateState.value === 'invalid' ||
        (estimate.value !== null && !estimate.value.can_afford) ||
        form.processing,
);

function submit(): void {
    // An empty prompt does not disable the button: it says what is missing.
    if (form.prompt.trim() === '') {
        promptHint.value = 'Describe the image you want first.';
        promptField.value?.focus();

        return;
    }
    if (blocked.value) {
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

watch(
    () => form.prompt,
    () => (promptHint.value = null),
);

// Cmd/Ctrl + Enter sends, like most AI apps.
onKeyStroke('Enter', (event) => {
    if (event.metaKey || event.ctrlKey) {
        event.preventDefault();
        submit();
    }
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
                        ref="promptField"
                        v-model="form.prompt"
                        rows="3"
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                        :aria-invalid="!!promptHint || !!errorFor('prompt')"
                        class="block max-h-64 min-h-24 w-full resize-y rounded-t-2xl bg-transparent px-4 pt-4 pb-6 text-base outline-none placeholder:text-muted-foreground md:text-sm"
                    />
                    <span
                        class="pointer-events-none absolute right-4 bottom-1.5 text-[11px] tabular-nums"
                        :class="
                            characters > (limits?.max_prompt_characters ?? 4000)
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                        >{{ characters.toLocaleString() }} /
                        {{
                            (
                                limits?.max_prompt_characters ?? 4000
                            ).toLocaleString()
                        }}</span
                    >
                </div>

                <div
                    v-if="form.reference_images.length"
                    class="grid gap-2 border-t px-4 py-3"
                >
                    <p class="text-xs text-muted-foreground">
                        Reference images guide the style: paste a link or upload
                        a file. Each one adds
                        {{ limits?.tokens_per_reference_image }} input tokens.
                    </p>
                    <ReferenceImageField
                        v-for="index in referenceIndexes"
                        :key="index"
                        v-model="form.reference_images[index]"
                        :position="index + 1"
                        :error="errorFor(`reference_images.${index}`)"
                        :max-kilobytes="limits?.upload_max_kilobytes ?? 5120"
                        :uploads-base-url="limits?.uploads_base_url ?? ''"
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
                        class="max-md:h-10"
                        :disabled="
                            form.reference_images.length >=
                            (limits?.max_reference_images ?? 4)
                        "
                        @click="addReference"
                    >
                        <ImagePlus />
                        Reference
                        <span
                            v-if="form.reference_images.length"
                            class="text-muted-foreground"
                            >{{ form.reference_images.length }}/{{
                                limits?.max_reference_images
                            }}</span
                        >
                    </Button>

                    <div class="ml-auto flex items-center gap-2">
                        <button
                            type="button"
                            class="flex items-center gap-1 rounded-md px-2 py-1 text-right text-xs hover:bg-accent"
                            :aria-expanded="showDetails"
                            aria-controls="cost-details"
                            :disabled="!estimate"
                            @click="showDetails = !showDetails"
                        >
                            <span v-if="estimate" class="leading-tight">
                                <span class="block text-muted-foreground"
                                    >Estimated</span
                                >
                                <span
                                    class="font-semibold tabular-nums"
                                    :class="isUpdating && 'opacity-60'"
                                    >{{ estimate.min.display }} to
                                    {{ estimate.max.display }}</span
                                >
                            </span>
                            <span
                                v-else-if="estimateState === 'invalid'"
                                class="max-w-40 leading-tight text-destructive"
                                >Fix the highlighted field to see the
                                price</span
                            >
                            <span
                                v-else-if="estimateState === 'error'"
                                class="max-w-40 leading-tight text-destructive"
                                >Could not update the price. Check your
                                connection.</span
                            >
                            <Skeleton v-else class="h-8 w-24" />
                            <ChevronDown
                                v-if="estimate"
                                class="size-3.5 text-muted-foreground transition-transform"
                                :class="showDetails && 'rotate-180'"
                            />
                        </button>
                        <Button
                            type="submit"
                            :disabled="blocked"
                            class="bg-gradient-to-r from-indigo-600 via-violet-600 to-pink-600 text-white shadow-sm hover:opacity-95 disabled:from-muted-foreground/40 disabled:via-muted-foreground/40 disabled:to-muted-foreground/40 max-md:h-10"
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
                    v-if="showDetails && estimate && pricing"
                    id="cost-details"
                    class="border-t px-4 py-3"
                >
                    <CostDetails
                        :estimate="estimate"
                        :pricing="pricing"
                        :quality="form.quality"
                        @choose-quality="(quality) => (form.quality = quality)"
                    />
                </div>
            </form>

            <!-- Under the composer: balance, errors, test keywords -->
            <div
                class="mt-2 flex flex-wrap items-start justify-between gap-2 px-1 text-xs"
            >
                <div class="space-y-1">
                    <p class="text-muted-foreground">
                        Balance <Amount :money="page.props.balance" />
                        <template
                            v-if="
                                page.props.reserved &&
                                page.props.reserved.exact !== '$0.000000000'
                            "
                        >
                            · <Amount :money="page.props.reserved" /> reserved
                            for images in progress
                        </template>
                    </p>
                    <p
                        v-if="estimate && !estimate.can_afford"
                        class="flex flex-wrap items-center gap-2 text-destructive"
                    >
                        You need <Amount :money="estimate.short_by" /> more for
                        this image.
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            class="h-7"
                            @click="buyCreditsOpen = true"
                            >Buy credits</Button
                        >
                    </p>
                    <InputError :message="promptHint ?? errorFor('prompt')" />
                    <InputError :message="errorFor('size')" />
                    <InputError :message="errorFor('quality')" />
                    <InputError :message="errorFor('reference_images')" />
                    <InputError :message="errorFor('balance')" />
                    <InputError :message="errorFor('daily_limit')" />
                </div>
                <TestKeywords @add="addKeyword" />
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
