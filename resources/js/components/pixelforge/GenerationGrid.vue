<script setup lang="ts">
import { computed, ref } from 'vue';
import GenerationCard from '@/components/pixelforge/GenerationCard.vue';
import ImagePreview from '@/components/pixelforge/ImagePreview.vue';
import type { Generation } from '@/types';

/** Cards with a smooth entrance for new ones, and the in-app image preview. */
const props = defineProps<{ generations: Generation[] }>();

const viewable = computed(() =>
    props.generations.filter((generation) => generation.image_url),
);
const previewIndex = ref<number | null>(null);

function openPreview(generation: Generation): void {
    const index = viewable.value.findIndex((item) => item.id === generation.id);
    previewIndex.value = index === -1 ? null : index;
}
</script>

<template>
    <div>
        <TransitionGroup
            tag="div"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
            enter-active-class="transition duration-500 ease-out motion-reduce:transition-none"
            enter-from-class="translate-y-3 opacity-0"
            move-class="transition-transform duration-500 motion-reduce:transition-none"
        >
            <GenerationCard
                v-for="generation in generations"
                :key="generation.id"
                :generation="generation"
                @preview="openPreview(generation)"
            />
        </TransitionGroup>

        <ImagePreview v-model="previewIndex" :items="viewable" />
    </div>
</template>
