<script setup lang="ts">
import { computed } from 'vue';
import { STATUS } from '@/lib/generationStatus';
import { cn } from '@/lib/utils';
import type { GenerationStatus } from '@/types';

const props = defineProps<{ status: GenerationStatus; retrying?: boolean }>();

const info = computed(() => STATUS[props.status]);
const label = computed(() =>
    props.status === 'pending' && props.retrying
        ? 'Waiting to retry'
        : info.value.label,
);
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium shadow-sm',
                info.tone,
            )
        "
    >
        <component
            :is="info.icon"
            :class="cn('size-3.5', info.spin && 'motion-safe:animate-spin')"
        />
        {{ label }}
    </span>
</template>
