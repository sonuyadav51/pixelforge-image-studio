<script setup lang="ts">
import { useNow } from '@vueuse/core';
import { Check, Sparkles } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';
import type { Generation } from '@/types';

/**
 * What a card shows while an image is being made: moving light, the real stages Pixelforge
 * reports (no invented percentage), the elapsed time and what to expect.
 */
const props = defineProps<{ generation: Generation }>();

const now = useNow({ interval: 1000 });

const steps = [
    { key: 'pending', label: 'Sending' },
    { key: 'queued', label: 'Queued' },
    { key: 'processing', label: 'Generating' },
    { key: 'succeeded', label: 'Done' },
] as const;

const currentIndex = computed(() =>
    steps.findIndex((step) => step.key === props.generation.status),
);

const elapsed = computed(() => {
    const seconds = Math.max(
        0,
        Math.round(
            (now.value.getTime() -
                new Date(props.generation.created_at).getTime()) /
                1000,
        ),
    );

    return seconds < 60
        ? `${seconds}s`
        : `${Math.floor(seconds / 60)}m ${seconds % 60}s`;
});

const hint = computed(() => {
    if (props.generation.status === 'pending') {
        return props.generation.retry_reason ?? 'Sending to Pixelforge';
    }
    if (props.generation.status === 'queued') {
        return 'Waiting for a free slot';
    }

    return props.generation.prompt.toLowerCase().includes('[slow]')
        ? 'Slow mode, usually 60 to 90 seconds'
        : 'Usually 5 to 30 seconds';
});
</script>

<template>
    <div
        class="pf-aurora pf-sweep relative flex size-full flex-col items-center justify-center overflow-hidden"
        role="status"
        :aria-label="`${steps[currentIndex]?.label ?? 'Working'}, ${elapsed}`"
    >
        <span class="pf-blob top-[10%] left-[8%] size-28 bg-indigo-400/70" />
        <span
            class="pf-blob right-[6%] bottom-[12%] size-32 bg-pink-400/70 [animation-delay:-3s]"
        />
        <span
            class="pf-blob top-[40%] left-[45%] size-20 bg-violet-400/70 [animation-delay:-5s]"
        />

        <div
            class="relative z-10 flex w-[85%] max-w-64 flex-col items-center gap-3 rounded-xl bg-white/70 px-4 py-3 shadow-sm backdrop-blur-sm dark:bg-black/40"
        >
            <div class="flex items-center gap-2 text-sm font-medium">
                <Sparkles
                    class="size-4 text-violet-600 motion-safe:animate-pulse dark:text-violet-300"
                />
                {{ steps[currentIndex]?.label ?? 'Working' }}
                <span class="text-muted-foreground tabular-nums">{{
                    elapsed
                }}</span>
            </div>

            <ol class="flex w-full items-center justify-between gap-1">
                <li
                    v-for="(step, index) in steps"
                    :key="step.key"
                    class="flex flex-1 items-center gap-1 last:flex-none"
                >
                    <span
                        :class="
                            cn(
                                'flex size-4 shrink-0 items-center justify-center rounded-full text-[9px] font-semibold',
                                index < currentIndex &&
                                    'bg-violet-600 text-white',
                                index === currentIndex &&
                                    'bg-white text-violet-700 ring-2 ring-violet-600 dark:bg-transparent dark:text-violet-200',
                                index > currentIndex &&
                                    'bg-black/10 text-muted-foreground dark:bg-white/15',
                            )
                        "
                        :title="step.label"
                    >
                        <Check v-if="index < currentIndex" class="size-2.5" />
                        <template v-else>{{ index + 1 }}</template>
                    </span>
                    <span
                        v-if="index < steps.length - 1"
                        :class="
                            cn(
                                'h-0.5 flex-1 rounded-full',
                                index < currentIndex
                                    ? 'bg-violet-600'
                                    : 'bg-black/10 dark:bg-white/15',
                            )
                        "
                    />
                </li>
            </ol>

            <div
                class="relative h-1 w-full overflow-hidden rounded-full bg-black/10 dark:bg-white/15"
            >
                <span class="pf-indeterminate" />
            </div>

            <p class="text-center text-xs text-muted-foreground">
                {{ hint }}
            </p>
        </div>
    </div>
</template>
