<script setup lang="ts">
import { useId } from 'vue';
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();

// Unique gradient id, so several logos on one page do not share a definition.
const gradientId = `logo-gradient-${useId()}`;
</script>

<template>
    <!-- Pixelforge Studio mark: a picture frame with a spark, on a gradient tile. -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 32 32"
        role="img"
        aria-label="Pixelforge Studio"
        :class="className"
        v-bind="$attrs"
    >
        <defs>
            <linearGradient :id="gradientId" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#4F46E5" />
                <stop offset="0.55" stop-color="#9333EA" />
                <stop offset="1" stop-color="#EC4899" />
            </linearGradient>
        </defs>
        <rect width="32" height="32" rx="8" :fill="`url(#${gradientId})`" />
        <g
            fill="none"
            stroke="#fff"
            stroke-width="2.2"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <rect x="6.5" y="10" width="15.5" height="14" rx="3" />
            <path d="m7.5 21.5 4.5-4.5 3.8 3.8 2.2-2.2 3.5 3.5" />
        </g>
        <path
            fill="#fff"
            d="M24.5 3.8 25.7 7l3.2 1.2-3.2 1.2-1.2 3.2-1.2-3.2-3.2-1.2L23.3 7z"
        />
    </svg>
</template>
