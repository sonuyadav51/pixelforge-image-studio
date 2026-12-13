<script setup lang="ts">
import { Check, Circle } from '@lucide/vue';
import { computed } from 'vue';

/** Live checklist of the password policy (enforced on the server by Password::defaults()). */
const props = defineProps<{ value: string }>();

const rules = computed(() => [
    { label: 'At least 12 characters', met: [...props.value].length >= 12 },
    {
        label: 'Upper and lower case letters',
        met: /[a-z]/.test(props.value) && /[A-Z]/.test(props.value),
    },
    { label: 'A number', met: /\d/.test(props.value) },
    {
        label: 'A symbol, like ! ? # or @',
        met: /[^A-Za-z0-9\s]/.test(props.value),
    },
]);
</script>

<template>
    <ul class="grid gap-1 text-xs" aria-label="Password requirements">
        <li
            v-for="rule in rules"
            :key="rule.label"
            class="flex items-center gap-1.5"
            :class="
                rule.met
                    ? 'text-emerald-700 dark:text-emerald-400'
                    : 'text-muted-foreground'
            "
        >
            <Check v-if="rule.met" class="size-3.5" />
            <Circle v-else class="size-3.5" />
            {{ rule.label }}
            <span class="sr-only">{{ rule.met ? '(done)' : '(missing)' }}</span>
        </li>
        <li class="text-muted-foreground">
            Passwords found in known data breaches are refused.
        </li>
    </ul>
</template>
