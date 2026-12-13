<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { useNow } from '@vueuse/core';
import {
    CircleAlert,
    ImageOff,
    Maximize2,
    RefreshCw,
    RotateCcw,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Amount from '@/components/pixelforge/Amount.vue';
import GeneratingPlaceholder from '@/components/pixelforge/GeneratingPlaceholder.vue';
import StatusBadge from '@/components/pixelforge/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { dateTime, fromNow } from '@/lib/time';
import { generate } from '@/routes';
import { refresh } from '@/routes/generations';
import type { Generation } from '@/types';

const props = defineProps<{ generation: Generation }>();
const emit = defineEmits<{ preview: [] }>();
const g = computed(() => props.generation);

const now = useNow({ interval: 1000 });
const checking = ref(false);
const showDetails = ref(false);
const imageLoaded = ref(false);

const inProgress = computed(() =>
    ['pending', 'queued', 'processing'].includes(g.value.status),
);

/** One plain sentence: what is happening now and what happens next. */
const statusLine = computed(() => {
    switch (g.value.status) {
        case 'pending':
            if (g.value.retry_reason && g.value.next_retry_at) {
                const at = new Date(g.value.next_retry_at).getTime();
                const wait =
                    at > now.value.getTime()
                        ? fromNow(g.value.next_retry_at, now.value.getTime())
                        : 'now';

                return `${g.value.retry_reason} Next try ${wait}.`;
            }

            return 'Sending to Pixelforge...';
        case 'queued':
            return "In Pixelforge's queue. It usually starts within a few seconds.";
        case 'processing':
            return g.value.prompt.toLowerCase().includes('[slow]')
                ? 'Generating. Slow mode takes 60 to 90 seconds.'
                : 'Generating. This usually takes 5 to 30 seconds.';
        case 'succeeded':
            return g.value.image_expired
                ? 'Done. The image link expired after 24 hours.'
                : 'Done.';
        default:
            return g.value.error_message ?? 'This image failed.';
    }
});

const sizeLabel = computed(() => g.value.size.replace('x', ' x '));

function checkNow(): void {
    router.post(
        refresh(g.value.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (checking.value = true),
            onFinish: () => (checking.value = false),
        },
    );
}
</script>

<template>
    <article class="flex flex-col overflow-hidden rounded-xl border bg-card">
        <!-- Image area -->
        <div
            class="relative flex aspect-square items-center justify-center bg-muted/60"
        >
            <button
                v-if="g.image_url"
                type="button"
                class="group relative block size-full overflow-hidden"
                :aria-label="`View image: ${g.prompt}`"
                @click="emit('preview')"
            >
                <img
                    :src="g.image_url"
                    :alt="g.prompt"
                    loading="lazy"
                    :class="[
                        'pf-reveal size-full object-contain',
                        imageLoaded
                            ? 'blur-0 scale-100 opacity-100'
                            : 'scale-105 opacity-0 blur-xl',
                    ]"
                    @load="imageLoaded = true"
                />
                <span
                    class="absolute right-2 bottom-2 flex items-center gap-1 rounded-md bg-black/60 px-2 py-1 text-xs font-medium text-white opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                >
                    <Maximize2 class="size-3.5" /> View
                </span>
            </button>
            <GeneratingPlaceholder v-else-if="inProgress" :generation="g" />
            <div
                v-else-if="g.status === 'failed'"
                class="flex flex-col items-center gap-2 p-6 text-center text-sm text-muted-foreground"
            >
                <CircleAlert class="size-8 text-red-500" />
                No image. You were not charged.
            </div>
            <div
                v-else
                class="flex flex-col items-center gap-2 p-6 text-center text-sm text-muted-foreground"
            >
                <ImageOff class="size-8" />
                Image link expired
            </div>

            <div class="absolute top-2 left-2">
                <StatusBadge :status="g.status" :retrying="!!g.retry_reason" />
            </div>
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <p class="line-clamp-2 text-sm font-medium" :title="g.prompt">
                {{ g.prompt }}
            </p>
            <p class="text-xs text-muted-foreground">
                {{ sizeLabel }} · {{ g.quality }}
                <template v-if="g.reference_images.length">
                    · {{ g.reference_images.length }} reference
                    {{ g.reference_images.length === 1 ? 'image' : 'images' }}
                </template>
                ·
                <span :title="dateTime(g.created_at)">{{
                    fromNow(g.created_at, now.getTime())
                }}</span>
            </p>

            <p
                class="text-sm"
                :class="
                    g.status === 'failed'
                        ? 'text-red-700 dark:text-red-400'
                        : 'text-muted-foreground'
                "
                role="status"
            >
                {{ statusLine }}
            </p>

            <!-- Money -->
            <dl
                class="grid grid-cols-2 gap-2 rounded-lg bg-muted/50 p-3 text-sm"
            >
                <div>
                    <dt class="text-xs text-muted-foreground">Estimated</dt>
                    <dd>
                        <Amount :money="g.estimated_min" /> to
                        <Amount :money="g.estimated_max" />
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">You paid</dt>
                    <dd class="font-semibold">
                        <template v-if="g.status === 'succeeded'">
                            <Amount :money="g.charged" />
                        </template>
                        <template v-else-if="g.status === 'failed'"
                            >$0.00 (free)</template
                        >
                        <span v-else class="font-normal text-muted-foreground"
                            >When ready</span
                        >
                    </dd>
                </div>
            </dl>

            <button
                v-if="g.tokens"
                type="button"
                class="self-start text-xs text-muted-foreground underline underline-offset-4"
                @click="showDetails = !showDetails"
            >
                {{ showDetails ? 'Hide' : 'Show' }} token details
            </button>
            <dl
                v-if="showDetails && g.tokens"
                class="grid grid-cols-2 gap-x-4 gap-y-1 text-xs"
            >
                <dt class="text-muted-foreground">Prompt text</dt>
                <dd class="text-right tabular-nums">
                    {{ g.tokens.input_text.toLocaleString() }}
                </dd>
                <dt class="text-muted-foreground">Reference images</dt>
                <dd class="text-right tabular-nums">
                    {{ g.tokens.input_image.toLocaleString() }}
                </dd>
                <dt class="text-muted-foreground">Image output</dt>
                <dd class="text-right tabular-nums">
                    {{ g.tokens.output.toLocaleString() }}
                </dd>
                <dt class="text-muted-foreground">Reasoning</dt>
                <dd class="text-right tabular-nums">
                    {{ g.tokens.reasoning.toLocaleString() }}
                </dd>
                <dt class="text-muted-foreground">Pixelforge cost</dt>
                <dd class="text-right"><Amount :money="g.provider_cost" /></dd>
                <dt class="text-muted-foreground">Pixelforge id</dt>
                <dd class="truncate text-right font-mono">
                    {{ g.pixelforge_id }}
                </dd>
            </dl>

            <div class="mt-auto flex gap-2 pt-1">
                <Button
                    v-if="g.status === 'queued' || g.status === 'processing'"
                    variant="outline"
                    size="sm"
                    :disabled="checking"
                    @click="checkNow"
                >
                    <RefreshCw :class="checking && 'animate-spin'" /> Check now
                </Button>
                <Button
                    v-if="g.status === 'failed'"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link :href="generate({ query: { from: g.id } })">
                        <RotateCcw /> Try again
                    </Link>
                </Button>
            </div>
        </div>
    </article>
</template>
