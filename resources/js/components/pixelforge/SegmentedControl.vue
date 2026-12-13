<script setup lang="ts" generic="T extends string">
import { cn } from '@/lib/utils';

/** A compact pick-one control (radio group) for toolbars. Arrow keys move between options. */
export type Segment<V> = {
    value: V;
    label: string;
    title?: string;
    icon?: unknown;
};

defineProps<{ options: Segment<T>[]; label: string }>();
const model = defineModel<T>({ required: true });
</script>

<template>
    <div
        role="radiogroup"
        :aria-label="label"
        class="inline-flex rounded-lg bg-muted p-0.5"
    >
        <label
            v-for="option in options"
            :key="option.value"
            :title="option.title"
            :class="
                cn(
                    'flex cursor-pointer items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium text-muted-foreground transition-colors select-none hover:text-foreground has-focus-visible:ring-2 has-focus-visible:ring-ring/50 max-md:py-2.5',
                    model === option.value &&
                        'bg-background text-foreground shadow-sm',
                )
            "
        >
            <input
                v-model="model"
                type="radio"
                class="sr-only"
                :name="label"
                :value="option.value"
            />
            <component :is="option.icon" v-if="option.icon" class="size-3.5" />
            {{ option.label }}
        </label>
    </div>
</template>
