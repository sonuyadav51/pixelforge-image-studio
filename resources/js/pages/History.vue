<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { useNow } from '@vueuse/core';
import { CircleAlert, ImageOff, ImagePlus, RotateCcw } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Amount from '@/components/pixelforge/Amount.vue';
import ImagePreview from '@/components/pixelforge/ImagePreview.vue';
import StatusBadge from '@/components/pixelforge/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { isActive, statusSentence } from '@/lib/generationStatus';
import { dateTime, fromNow } from '@/lib/time';
import { generate, history } from '@/routes';
import type { Generation, Money } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'History', href: history() }] },
});

type PageLink = { url: string | null; label: string; active: boolean };
type Filter = 'all' | 'active' | 'succeeded' | 'failed';

const props = defineProps<{
    generations: {
        data: Generation[];
        meta: { links: PageLink[]; total: number; last_page: number };
    };
    filter: Filter;
    totals: {
        spent_this_month: Money;
        images: number;
        failed: number;
        in_progress: number;
    };
    hasActive: boolean;
}>();

const filters: { value: Filter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'active', label: 'In progress' },
    { value: 'succeeded', label: 'Done' },
    { value: 'failed', label: 'Failed' },
];

const now = useNow({ interval: 1000 });

// Live status: reload just this data every 3 seconds while anything is in progress.
const { start, stop } = usePoll(
    3000,
    { only: ['generations', 'totals', 'hasActive', 'balance', 'reserved'] },
    { autoStart: props.hasActive, keepAlive: false },
);
watch(
    () => props.hasActive,
    (active) => (active ? start() : stop()),
);

/* Preview, keyed by generation id so a live update cannot swap the open image. */
const viewable = computed(() =>
    props.generations.data.filter((generation) => generation.image_url),
);
const previewId = ref<number | null>(null);
const previewIndex = computed({
    get: () => {
        const index = viewable.value.findIndex((g) => g.id === previewId.value);

        return index === -1 ? null : index;
    },
    set: (index: number | null) => {
        previewId.value =
            index === null ? null : (viewable.value[index]?.id ?? null);
    },
});

function pageLabel(label: string): string {
    return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
    <Head title="History" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">History</h1>
                <p class="text-sm text-muted-foreground">
                    Every image, its estimate and what you paid. Tap any amount
                    for the exact figure.
                </p>
            </div>
            <Button as-child>
                <Link :href="generate()"><ImagePlus /> New image</Link>
            </Button>
        </div>

        <!-- Totals -->
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl border bg-card p-3">
                <dt class="text-xs text-muted-foreground">Spent this month</dt>
                <dd class="mt-1 text-lg font-semibold">
                    <Amount :money="totals.spent_this_month" />
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-3">
                <dt class="text-xs text-muted-foreground">Images</dt>
                <dd class="mt-1 text-lg font-semibold tabular-nums">
                    {{ totals.images }}
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-3">
                <dt class="text-xs text-muted-foreground">Failed (free)</dt>
                <dd class="mt-1 text-lg font-semibold tabular-nums">
                    {{ totals.failed }}
                </dd>
            </div>
            <div class="rounded-xl border bg-card p-3">
                <dt class="text-xs text-muted-foreground">In progress</dt>
                <dd class="mt-1 text-lg font-semibold tabular-nums">
                    {{ totals.in_progress }}
                </dd>
            </div>
        </dl>

        <!-- Filter (underline tabs) -->
        <nav class="flex gap-1 border-b" aria-label="Filter by status">
            <Link
                v-for="option in filters"
                :key="option.value"
                :href="
                    history({
                        query:
                            option.value === 'all'
                                ? {}
                                : { status: option.value },
                    })
                "
                preserve-scroll
                class="-mb-px border-b-2 px-3 py-2 text-sm"
                :class="
                    filter === option.value
                        ? 'border-primary font-medium'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-current="filter === option.value ? 'page' : undefined"
                >{{ option.label }}</Link
            >
        </nav>

        <div
            v-if="generations.data.length === 0"
            class="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center"
        >
            <ImagePlus class="size-8 text-muted-foreground" />
            <p class="font-medium">
                {{ filter === 'all' ? 'No images yet' : 'Nothing here' }}
            </p>
            <Button v-if="filter === 'all'" as-child>
                <Link :href="generate()">Generate your first image</Link>
            </Button>
        </div>

        <!-- Compact list -->
        <ul v-else class="divide-y overflow-hidden rounded-xl border bg-card">
            <li
                v-for="g in generations.data"
                :key="g.id"
                class="grid grid-cols-[3.5rem_1fr] gap-3 p-3 sm:grid-cols-[3.5rem_1fr_9rem_7rem] sm:items-center"
            >
                <button
                    v-if="g.image_url"
                    type="button"
                    class="size-14 overflow-hidden rounded-md bg-muted"
                    :aria-label="`View image: ${g.prompt}`"
                    @click="previewId = g.id"
                >
                    <img
                        :src="g.image_url"
                        :alt="''"
                        loading="lazy"
                        class="size-full object-cover"
                    />
                </button>
                <div
                    v-else
                    class="flex size-14 items-center justify-center rounded-md"
                    :class="isActive(g) ? 'pf-aurora' : 'bg-muted'"
                    aria-hidden="true"
                >
                    <CircleAlert
                        v-if="g.status === 'failed'"
                        class="size-5 text-red-500"
                    />
                    <ImageOff
                        v-else-if="g.image_expired"
                        class="size-5 text-muted-foreground"
                    />
                </div>

                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <StatusBadge
                            :status="g.status"
                            :retrying="!!g.retry_reason"
                        />
                        <span
                            class="truncate text-sm font-medium"
                            :title="g.prompt"
                            >{{ g.prompt }}</span
                        >
                    </div>
                    <p class="mt-1 truncate text-xs text-muted-foreground">
                        {{ g.size.replace('x', ' x ') }} · {{ g.quality }} ·
                        <span :title="dateTime(g.created_at)">{{
                            fromNow(g.created_at, now.getTime())
                        }}</span>
                        <template v-if="g.status !== 'succeeded'">
                            · {{ statusSentence(g, now.getTime()) }}</template
                        >
                    </p>
                    <Link
                        v-if="g.status === 'failed'"
                        :href="generate({ query: { from: g.id } })"
                        class="mt-1 inline-flex items-center gap-1 text-xs font-medium underline underline-offset-4"
                        ><RotateCcw class="size-3" /> Try again</Link
                    >
                </div>

                <div
                    class="col-start-2 text-xs sm:col-start-auto sm:text-right"
                >
                    <span class="text-muted-foreground">Estimated </span>
                    <Amount :money="g.estimated_min" /> to
                    <Amount :money="g.estimated_max" />
                </div>
                <div
                    class="col-start-2 text-sm font-semibold sm:col-start-auto sm:text-right"
                >
                    <template v-if="g.status === 'succeeded'"
                        ><Amount :money="g.charged"
                    /></template>
                    <template v-else-if="g.status === 'failed'"
                        >$0.00
                        <span class="font-normal text-muted-foreground"
                            >free</span
                        ></template
                    >
                    <span
                        v-else
                        class="text-xs font-normal text-muted-foreground"
                        >at most <Amount :money="g.estimated_max"
                    /></span>
                </div>
            </li>
        </ul>

        <nav
            v-if="generations.meta.last_page > 1"
            class="flex flex-wrap justify-center gap-1"
            aria-label="Pages"
        >
            <template v-for="link in generations.meta.links" :key="link.label">
                <Button
                    v-if="link.url"
                    :variant="link.active ? 'default' : 'outline'"
                    size="sm"
                    @click="router.visit(link.url, { preserveScroll: true })"
                    >{{ pageLabel(link.label) }}</Button
                >
            </template>
        </nav>

        <ImagePreview v-model="previewIndex" :items="viewable" />
    </div>
</template>
