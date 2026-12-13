<script setup lang="ts">
import { useNow } from '@vueuse/core';
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { STATUS, STEPS } from '@/lib/generationStatus';
import { cn } from '@/lib/utils';
import type { Generation } from '@/types';

/**
 * What a card shows while an image is being made: moving light, the real stages Pixelforge
 * reports with their names (no invented percentage) and the elapsed time. The sentence about
 * what happens next is shown once, under the card (statusSentence).
 */
const props = defineProps<{ generation: Generation }>();

const now = useNow({ interval: 1000 });

const currentIndex = computed(() => STEPS.indexOf(props.generation.status));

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
</script>

<template>
    <div
        class="pf-aurora pf-sweep relative flex size-full flex-col items-center justify-center overflow-hidden"
        role="status"
        :aria-label="`${STATUS[generation.status].label}, ${elapsed}`"
    >
        <span class="pf-blob top-[10%] left-[8%] size-28 bg-indigo-400/70" />
        <span
            class="pf-blob right-[6%] bottom-[12%] size-32 bg-pink-400/70 [animation-delay:-3s]"
        />
        <span
            class="pf-blob top-[40%] left-[45%] size-20 bg-violet-400/70 [animation-delay:-5s]"
        />

        <div
            class="relative z-10 flex w-[88%] max-w-72 flex-col gap-3 rounded-xl bg-white/75 px-4 py-3 shadow-sm backdrop-blur-sm dark:bg-black/45"
        >
            <ol class="grid grid-cols-4 gap-1">
                <li
                    v-for="(step, index) in STEPS"
                    :key="step"
                    class="flex flex-col items-center gap-1"
                >
                    <span
                        :class="
                            cn(
                                'flex size-5 items-center justify-center rounded-full text-[10px] font-semibold',
                                index < currentIndex &&
                                    'bg-violet-600 text-white',
                                index === currentIndex &&
                                    'bg-white text-violet-700 ring-2 ring-violet-600 dark:bg-transparent dark:text-violet-200',
                                index > currentIndex &&
                                    'bg-black/10 text-muted-foreground dark:bg-white/15',
                            )
                        "
                    >
                        <Check v-if="index < currentIndex" class="size-3" />
                        <template v-else>{{ index + 1 }}</template>
                    </span>
                    <span
                        :class="
                            cn(
                                'text-[10px] leading-none',
                                index === currentIndex
                                    ? 'font-semibold text-foreground'
                                    : 'text-muted-foreground',
                            )
                        "
                        >{{ STATUS[step].label }}</span
                    >
                </li>
            </ol>

            <div
                class="relative h-1 w-full overflow-hidden rounded-full bg-black/10 dark:bg-white/15"
            >
                <span class="pf-indeterminate" />
            </div>

            <p class="text-center text-xs text-muted-foreground tabular-nums">
                {{ elapsed }} so far
            </p>
        </div>
    </div>
</template>
