<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ImagePlus } from '@lucide/vue';
import { watch } from 'vue';
import GenerationCard from '@/components/pixelforge/GenerationCard.vue';
import { Button } from '@/components/ui/button';
import { generate, history } from '@/routes';
import type { Generation } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'History', href: history() }] },
});

type PageLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    generations: {
        data: Generation[];
        meta: { links: PageLink[]; total: number; last_page: number };
    };
    hasActive: boolean;
}>();

// Live status: reload just the list every 3 seconds while anything is in progress.
const { start, stop } = usePoll(
    3000,
    { only: ['generations', 'hasActive', 'balance'] },
    { autoStart: props.hasActive, keepAlive: false },
);

watch(
    () => props.hasActive,
    (active) => (active ? start() : stop()),
);
</script>

<template>
    <Head title="History" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">History</h1>
                <p class="text-sm text-muted-foreground">
                    Every image you asked for, with what it was estimated to
                    cost and what you paid. Hover any amount for the exact
                    figure.
                </p>
            </div>
            <Button as-child>
                <Link :href="generate()"><ImagePlus /> New image</Link>
            </Button>
        </div>

        <div
            v-if="generations.data.length === 0"
            class="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center"
        >
            <ImagePlus class="size-8 text-muted-foreground" />
            <p class="font-medium">No images yet</p>
            <p class="max-w-sm text-sm text-muted-foreground">
                Your images, their status and their cost will show up here.
            </p>
            <Button as-child>
                <Link :href="generate()">Generate your first image</Link>
            </Button>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <GenerationCard
                v-for="generation in generations.data"
                :key="generation.id"
                :generation="generation"
            />
        </div>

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
                    as-child
                >
                    <Link :href="link.url" preserve-scroll
                        ><span v-html="link.label"
                    /></Link>
                </Button>
            </template>
        </nav>
    </div>
</template>
