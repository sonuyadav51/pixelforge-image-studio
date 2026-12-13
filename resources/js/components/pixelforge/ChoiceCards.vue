<script setup lang="ts" generic="T extends string">
import { Check } from '@lucide/vue';
import { cn } from '@/lib/utils';

export type Choice<V> = { value: V; label: string; hint?: string };

defineProps<{
    options: Choice<T>[];
    name: string;
    columns?: number;
}>();

const model = defineModel<T>({ required: true });
</script>

<template>
    <div
        role="radiogroup"
        class="grid gap-2"
        :style="{
            gridTemplateColumns: `repeat(${columns ?? options.length}, minmax(0, 1fr))`,
        }"
    >
        <label
            v-for="option in options"
            :key="option.value"
            :class="
                cn(
                    'relative flex cursor-pointer flex-col gap-0.5 rounded-lg border bg-background p-3 text-sm transition-colors hover:bg-accent/60 has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                    model === option.value &&
                        'border-primary bg-accent/60 ring-1 ring-primary',
                )
            "
        >
            <input
                v-model="model"
                type="radio"
                :name="name"
                :value="option.value"
                class="sr-only"
            />
            <span class="font-medium">{{ option.label }}</span>
            <span v-if="option.hint" class="text-xs text-muted-foreground">{{
                option.hint
            }}</span>
            <Check
                v-if="model === option.value"
                class="absolute top-2.5 right-2.5 size-4 text-primary"
            />
        </label>
    </div>
</template>
