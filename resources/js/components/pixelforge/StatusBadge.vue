<script setup lang="ts">
import { CircleAlert, CircleCheck, Clock, LoaderCircle } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';
import type { GenerationStatus } from '@/types';

const props = defineProps<{ status: GenerationStatus; retrying?: boolean }>();

const config = computed(() => {
    switch (props.status) {
        case 'pending':
            return {
                label: props.retrying ? 'Waiting to retry' : 'Sending',
                icon: Clock,
                class: 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-300',
            };
        case 'queued':
            return {
                label: 'Queued',
                icon: Clock,
                class: 'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-300',
            };
        case 'processing':
            return {
                label: 'Processing',
                icon: LoaderCircle,
                class: 'bg-violet-100 text-violet-900 dark:bg-violet-500/15 dark:text-violet-300',
                spin: true,
            };
        case 'succeeded':
            return {
                label: 'Succeeded',
                icon: CircleCheck,
                class: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-300',
            };
        default:
            return {
                label: 'Failed',
                icon: CircleAlert,
                class: 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-300',
            };
    }
});
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium',
                config.class,
            )
        "
    >
        <component
            :is="config.icon"
            :class="cn('size-3.5', config.spin && 'animate-spin')"
        />
        {{ config.label }}
    </span>
</template>
