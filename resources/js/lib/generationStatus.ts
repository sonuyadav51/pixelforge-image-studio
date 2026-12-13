import { CircleAlert, CircleCheck, Clock, LoaderCircle } from '@lucide/vue';
import type { Component } from 'vue';
import type { Generation, GenerationStatus } from '@/types';

/**
 * The one place that says what each status means on screen: its word, colour, icon and the
 * sentence a card shows. Badges, cards, the generating animation and History all use this.
 */
type StatusInfo = {
    label: string;
    icon: Component;
    tone: string;
    spin?: boolean;
};

export const STATUS: Record<GenerationStatus, StatusInfo> = {
    pending: {
        label: 'Sending',
        icon: Clock,
        tone: 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-300',
    },
    queued: {
        label: 'Queued',
        icon: Clock,
        tone: 'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-300',
    },
    processing: {
        label: 'Generating',
        icon: LoaderCircle,
        tone: 'bg-violet-100 text-violet-900 dark:bg-violet-500/15 dark:text-violet-300',
        spin: true,
    },
    succeeded: {
        label: 'Done',
        icon: CircleCheck,
        tone: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-300',
    },
    failed: {
        label: 'Failed',
        icon: CircleAlert,
        tone: 'bg-red-100 text-red-900 dark:bg-red-500/15 dark:text-red-300',
    },
};

/** The steps of a generation, in order (the generating animation shows them). */
export const STEPS: GenerationStatus[] = [
    'pending',
    'queued',
    'processing',
    'succeeded',
];

export function isActive(generation: Pick<Generation, 'status'>): boolean {
    return ['pending', 'queued', 'processing'].includes(generation.status);
}

export function isSlow(generation: Pick<Generation, 'prompt'>): boolean {
    return generation.prompt.toLowerCase().includes('[slow]');
}

/** One plain sentence: what is happening now and what happens next (or what went wrong). */
export function statusSentence(generation: Generation, now: number): string {
    switch (generation.status) {
        case 'pending':
            if (generation.retry_reason && generation.next_retry_at) {
                const seconds = Math.max(
                    0,
                    Math.round(
                        (new Date(generation.next_retry_at).getTime() - now) /
                            1000,
                    ),
                );

                return `${generation.retry_reason} Next try in ${seconds}s.`;
            }

            return 'Sending to Pixelforge.';
        case 'queued':
            return "Waiting in Pixelforge's queue for a free slot.";
        case 'processing':
            return isSlow(generation)
                ? 'Slow mode: usually 60 to 90 seconds.'
                : 'Usually 5 to 30 seconds.';
        case 'succeeded':
            return generation.image_expired
                ? 'Done. The image link expired.'
                : 'Done.';
        default:
            return (
                generation.error_message ??
                'This image failed. You were not charged.'
            );
    }
}
