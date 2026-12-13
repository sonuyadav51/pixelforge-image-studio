<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- A picture frame with a spark: an image, generated. -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        :class="className"
        v-bind="$attrs"
    >
        <rect x="3" y="5" width="15" height="14" rx="2" />
        <path d="m3 16 4-4 4 4 2-2 5 5" />
        <path d="M19 2v4M17 4h4" />
    </svg>
</template>
