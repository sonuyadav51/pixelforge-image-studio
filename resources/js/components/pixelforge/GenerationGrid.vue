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
// Keyed by generation id, so a live update cannot swap the image that is open.
const previewId = ref<number | null>(null);
const previewIndex = computed({
    get: () => {
        const index = viewable.value.findIndex((g) => g.id === previewId.value);

        return index === -1 ? null : index;
    },
    set: (index: number | null) => {
        previewId.value =
            index === null ? null : (viewable.value[index]?.id ?? null);
    },
});

function openPreview(generation: Generation): void {
    previewId.value = generation.id;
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
