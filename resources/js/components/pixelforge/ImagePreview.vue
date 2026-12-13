<script setup lang="ts">
import { onKeyStroke } from '@vueuse/core';
import { ChevronLeft, ChevronRight, Download } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Amount from '@/components/pixelforge/Amount.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { dateTime } from '@/lib/time';
import type { Generation } from '@/types';

/** In-app image viewer: large image, details, download, previous and next (arrow keys too). */
const props = defineProps<{ items: Generation[] }>();
const index = defineModel<number | null>({ required: true });

const open = computed({
    get: () => index.value !== null,
    set: (value: boolean) => {
        if (!value) {
            index.value = null;
        }
    },
});

const current = computed(() =>
    index.value === null ? null : (props.items[index.value] ?? null),
);
const loaded = ref(false);

watch(
    () => current.value?.id,
    () => (loaded.value = false),
);

function go(step: number): void {
    if (index.value === null || props.items.length === 0) {
        return;
    }
    index.value =
        (index.value + step + props.items.length) % props.items.length;
}

onKeyStroke('ArrowLeft', () => open.value && go(-1));
onKeyStroke('ArrowRight', () => open.value && go(1));
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            v-if="current"
            class="max-h-[92vh] gap-0 overflow-hidden p-0 sm:max-w-5xl"
        >
            <div class="grid md:grid-cols-[minmax(0,1fr)_18rem]">
                <div
                    class="relative flex min-h-64 items-center justify-center bg-neutral-950"
                >
                    <img
                        :key="current.id"
                        :src="current.image_url ?? ''"
                        :alt="current.prompt"
                        :class="[
                            'pf-reveal max-h-[80vh] w-full object-contain',
                            loaded
                                ? 'blur-0 scale-100 opacity-100'
                                : 'scale-[1.02] opacity-0 blur-lg',
                        ]"
                        @load="loaded = true"
                    />
                    <template v-if="items.length > 1">
                        <Button
                            variant="secondary"
                            size="icon"
                            class="absolute top-1/2 left-3 -translate-y-1/2 rounded-full opacity-80 hover:opacity-100"
                            aria-label="Previous image"
                            @click="go(-1)"
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="secondary"
                            size="icon"
                            class="absolute top-1/2 right-3 -translate-y-1/2 rounded-full opacity-80 hover:opacity-100"
                            aria-label="Next image"
                            @click="go(1)"
                        >
                            <ChevronRight />
                        </Button>
                    </template>
                </div>

                <div class="flex flex-col gap-4 p-5">
                    <div>
                        <DialogTitle class="pr-6 text-base leading-snug">{{
                            current.prompt
                        }}</DialogTitle>
                        <DialogDescription class="mt-1">
                            {{ current.size.replace('x', ' x ') }} ·
                            {{ current.quality }} quality ·
                            {{ dateTime(current.created_at) }}
                        </DialogDescription>
                    </div>

                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                You paid
                            </dt>
                            <dd class="font-semibold">
                                <Amount :money="current.charged" />
                            </dd>
                            <dd
                                v-if="current.provider_cost"
                                class="text-xs text-muted-foreground"
                            >
                                Pixelforge
                                <Amount :money="current.provider_cost" /> + our
                                fee
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Estimated
                            </dt>
                            <dd>
                                <Amount :money="current.estimated_min" /> to
                                <Amount :money="current.estimated_max" />
                            </dd>
                        </div>
                        <div v-if="current.tokens" class="col-span-2">
                            <dt class="text-xs text-muted-foreground">
                                Tokens
                            </dt>
                            <dd class="text-xs tabular-nums">
                                {{ current.tokens.input_text }} text ·
                                {{ current.tokens.input_image }} image ·
                                {{ current.tokens.output.toLocaleString() }}
                                output ·
                                {{ current.tokens.reasoning.toLocaleString() }}
                                reasoning
                            </dd>
                        </div>
                    </dl>

                    <p class="text-xs text-muted-foreground">
                        {{
                            current.image_stored
                                ? 'Saved in your library, it will not expire.'
                                : 'Saving a copy to your library.'
                        }}
                        Pixelforge is a simulated API, so images are
                        placeholders captioned with your prompt.
                    </p>

                    <div class="mt-auto flex gap-2">
                        <Button
                            v-if="current.download_url"
                            as-child
                            class="flex-1"
                        >
                            <a :href="current.download_url"
                                ><Download /> Download</a
                            >
                        </Button>
                    </div>
                    <p
                        v-if="items.length > 1"
                        class="text-center text-xs text-muted-foreground"
                    >
                        {{ (index ?? 0) + 1 }} of {{ items.length }} · use the
                        arrow keys
                    </p>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
