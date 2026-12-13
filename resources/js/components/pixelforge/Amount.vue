<script setup lang="ts">
import type { Money } from '@/types';

defineProps<{ money: Money | null; empty?: string }>();
</script>

<template>
    <span
        v-if="money"
        :title="`Exact: ${money.exact}`"
        class="cursor-help tabular-nums underline decoration-muted-foreground/40 decoration-dotted underline-offset-4"
        >{{ money.display }}</span
    >
    <span v-else class="text-muted-foreground">{{ empty ?? '-' }}</span>
</template>
