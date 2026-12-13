import { useHttp } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { estimate as estimateRoute } from '@/routes';
import type { Estimate } from '@/types';

export type EstimateInput = {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};

/**
 * The live price for the Generate form, computed on the server (one pricing implementation).
 *
 * The price shown is never stale: while the input is invalid the estimate is cleared and the
 * field errors are returned, and a network failure is reported instead of keeping an old price.
 */
export function useEstimate(input: () => EstimateInput, enabled: Ref<boolean>) {
    const http = useHttp<EstimateInput, Estimate>({
        prompt: '',
        size: '',
        quality: '',
        reference_images: [],
    });

    const estimate = ref<Estimate | null>(null);
    const state = ref<'idle' | 'loading' | 'ready' | 'invalid' | 'error'>(
        'idle',
    );
    const errors = ref<Record<string, string>>({});

    const refresh = useDebounceFn(async () => {
        if (!enabled.value) {
            return;
        }
        const data = input();
        http.cancel();
        Object.assign(http, {
            ...data,
            reference_images: data.reference_images.filter(
                (url) => url.trim() !== '',
            ),
        });
        state.value = 'loading';

        // A rejected input resolves without a result (or throws, depending on the error):
        // check the outcome explicitly instead of trusting the return value.
        const result = await http
            .post(estimateRoute().url)
            .catch(() => undefined);
        const fieldErrors = { ...(http.errors as Record<string, string>) };

        if (Object.keys(fieldErrors).length > 0) {
            // Invalid input: show the problem, never the price of the previous input.
            errors.value = fieldErrors;
            estimate.value = null;
            state.value = 'invalid';
        } else if (result) {
            estimate.value = result;
            errors.value = {};
            state.value = 'ready';
        } else if (!http.processing) {
            // Network or server error (a cancelled request leaves http.processing to the newer one).
            estimate.value = null;
            state.value = 'error';
        }
    }, 250);

    watch(input, refresh, { deep: true, immediate: true });

    return {
        estimate,
        state,
        errors,
        isUpdating: computed(() => state.value === 'loading'),
    };
}
