<script setup lang="ts">
import { ref } from 'vue';
import type { Money } from '@/types';

/**
 * An amount: short value, exact 9-decimal value on hover (desktop) or tap (touch screens).
 */
defineProps<{ money: Money | null; empty?: string }>();

const showExact = ref(false);
</script>

<template>
    <button
        v-if="money"
        type="button"
        :title="`Exact: ${money.exact}`"
        :aria-label="`${money.display}, exact ${money.exact}`"
        class="cursor-help tabular-nums underline decoration-muted-foreground/40 decoration-dotted underline-offset-4"
        @click.stop="showExact = !showExact"
    >
        {{ showExact ? money.exact : money.display }}
    </button>
    <span v-else class="text-muted-foreground">{{ empty ?? '-' }}</span>
</template>
