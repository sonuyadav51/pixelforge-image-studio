<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { ImageUp, Link2, Lock, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { destroy, store } from '@/routes/reference-images';

/**
 * One reference image: paste a link, or upload a file to our storage (Cloudflare R2 in
 * production). After an upload the field shows our hosted link, read only, with a thumbnail.
 * The browser checks type and size first for a quick answer; the server checks everything again.
 */
const props = defineProps<{
    position: number;
    error?: string;
    maxKilobytes: number;
    uploadsBaseUrl: string;
}>();
const emit = defineEmits<{ remove: [] }>();
const url = defineModel<string>({ required: true });

const ACCEPTED = ['image/png', 'image/jpeg', 'image/webp'];

const isUploaded = computed(() => url.value.startsWith(props.uploadsBaseUrl));
const mode = ref<'link' | 'upload'>(isUploaded.value ? 'upload' : 'link');
const uploadId = ref<string | null>(null);
const localError = ref<string | null>(null);
const dragging = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);

type UploadResponse = {
    id: string;
    url: string;
    width: number;
    height: number;
    bytes: number;
};
const upload = useHttp<{ file: File | null }, UploadResponse>({ file: null });
const remover = useHttp({});

async function send(file: File | undefined): Promise<void> {
    localError.value = null;
    if (!file) {
        return;
    }
    if (!ACCEPTED.includes(file.type)) {
        localError.value = 'Choose a PNG, JPEG or WebP image.';

        return;
    }
    if (file.size > props.maxKilobytes * 1024) {
        localError.value = `Images can be at most ${Math.round(props.maxKilobytes / 1024)} MB.`;

        return;
    }

    upload.file = file;
    const result = await upload.post(store().url).catch(() => undefined);
    const serverError = (upload.errors as Record<string, string>).file;

    if (result) {
        url.value = result.url;
        uploadId.value = result.id;
    } else {
        localError.value =
            serverError ?? 'The upload failed. Please try again.';
    }
    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    void send(event.dataTransfer?.files?.[0]);
}

async function remove(): Promise<void> {
    if (uploadId.value) {
        await remover
            .delete(destroy(uploadId.value).url)
            .catch(() => undefined);
    }
    emit('remove');
}

const progress = computed(() => upload.progress?.percentage ?? 0);
const uploading = computed(() => upload.processing);
</script>

<template>
    <div class="rounded-lg border bg-background p-2.5">
        <div class="mb-2 flex items-center justify-between gap-2">
            <div
                class="inline-flex rounded-md bg-muted p-0.5 text-xs"
                role="radiogroup"
                :aria-label="`Reference image ${position}: link or upload`"
            >
                <button
                    v-for="option in [
                        { value: 'link', label: 'Paste link', icon: Link2 },
                        { value: 'upload', label: 'Upload', icon: ImageUp },
                    ] as const"
                    :key="option.value"
                    type="button"
                    role="radio"
                    :aria-checked="mode === option.value"
                    :disabled="isUploaded && option.value === 'link'"
                    :class="
                        cn(
                            'flex items-center gap-1 rounded px-2 py-1 font-medium text-muted-foreground max-md:py-2',
                            mode === option.value &&
                                'bg-background text-foreground shadow-sm',
                        )
                    "
                    @click="mode = option.value"
                >
                    <component :is="option.icon" class="size-3.5" />
                    {{ option.label }}
                </button>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                :aria-label="`Remove reference image ${position}`"
                @click="remove"
            >
                <X />
            </Button>
        </div>

        <!-- Paste a link -->
        <Input
            v-if="mode === 'link'"
            v-model="url"
            type="url"
            placeholder="https://example.com/style.png"
            :aria-label="`Reference image ${position} link`"
        />

        <!-- Uploaded: our hosted link, read only -->
        <div v-else-if="isUploaded" class="flex items-center gap-2">
            <img
                :src="url"
                alt=""
                class="size-10 shrink-0 rounded border object-cover"
            />
            <div class="relative min-w-0 flex-1">
                <Lock
                    class="absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    :model-value="url"
                    readonly
                    class="truncate bg-muted/50 pl-8 text-xs text-muted-foreground"
                    :aria-label="`Reference image ${position}, uploaded`"
                />
            </div>
        </div>

        <!-- Upload -->
        <div v-else>
            <label
                :class="
                    cn(
                        'flex cursor-pointer flex-col items-center gap-1 rounded-md border border-dashed px-3 py-4 text-center text-xs text-muted-foreground transition-colors hover:bg-accent/50',
                        dragging && 'border-primary bg-accent/60',
                        uploading && 'pointer-events-none opacity-70',
                    )
                "
                @dragover.prevent="dragging = true"
                @dragleave="dragging = false"
                @drop.prevent="onDrop"
            >
                <ImageUp class="size-5" />
                <span class="font-medium text-foreground"
                    >Drop an image or choose a file</span
                >
                <span
                    >PNG, JPEG or WebP, up to
                    {{ Math.round(maxKilobytes / 1024) }} MB, 64 to 4,096 pixels
                    per side</span
                >
                <input
                    ref="fileInput"
                    type="file"
                    class="sr-only"
                    accept="image/png,image/jpeg,image/webp"
                    @change="
                        send(($event.target as HTMLInputElement).files?.[0])
                    "
                />
            </label>
            <div
                v-if="uploading"
                class="mt-2 h-1 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                :aria-valuenow="progress"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div
                    class="h-full bg-gradient-to-r from-indigo-600 to-pink-600 transition-[width]"
                    :style="{ width: `${progress || 10}%` }"
                />
            </div>
        </div>

        <InputError :message="localError ?? error" />
    </div>
</template>
