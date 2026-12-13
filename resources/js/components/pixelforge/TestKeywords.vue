<script setup lang="ts">
/** Pixelforge's test keywords (the API is simulated): one click adds one to the prompt. */
const emit = defineEmits<{ add: [keyword: string] }>();

const keywords = [
    { keyword: '[fail]', hint: 'accepted, then fails (free)' },
    { keyword: '[slow]', hint: 'takes 60 to 90 seconds' },
    { keyword: '[duplicate]', hint: 'every webhook sent twice' },
    { keyword: '[succeed]', hint: 'never fails at random' },
    { keyword: '[blocked]', hint: 'rejected by content policy' },
    { keyword: '[overloaded]', hint: 'Pixelforge says busy' },
];
</script>

<template>
    <div class="flex flex-wrap items-center gap-1">
        <span class="text-muted-foreground">Demo test keywords:</span>
        <button
            v-for="item in keywords"
            :key="item.keyword"
            type="button"
            :title="item.hint"
            class="rounded border bg-muted/50 px-1.5 py-0.5 font-mono text-[11px] hover:bg-accent max-md:py-1.5"
            @click="emit('add', item.keyword)"
        >
            {{ item.keyword }}
        </button>
    </div>
</template>
