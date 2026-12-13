<script setup lang="ts">
import { computed } from 'vue';
import Amount from '@/components/pixelforge/Amount.vue';
import type { Estimate, Pricing } from '@/types';

/** The breakdown behind the price: tokens and Pixelforge cost per token type (all priced on the server), the fee, cheaper options. */
const props = defineProps<{
    estimate: Estimate;
    pricing: Pricing;
    quality: string;
}>();
const emit = defineEmits<{ chooseQuality: [quality: string] }>();

const capitalise = (value: string): string =>
    value.charAt(0).toUpperCase() + value.slice(1);

const rows = computed(() => {
    const e = props.estimate.tokens;
    const r = props.pricing.rates;
    const l = props.pricing.limits;
    const c = props.estimate.line_costs;

    return [
        {
            label: 'Prompt text',
            min: e.min.inputText,
            max: e.max.inputText,
            rate: r.input_text_tokens,
            cost: c.inputText,
            note: `about 1 per ${l.characters_per_text_token} characters`,
        },
        {
            label: 'Reference images',
            min: e.min.inputImage,
            max: e.max.inputImage,
            rate: r.input_image_tokens,
            cost: c.inputImage,
            note: `${l.tokens_per_reference_image} per image`,
        },
        {
            label: 'Image output',
            min: e.min.output,
            max: e.max.output,
            rate: r.output_tokens,
            cost: c.output,
            note: 'exact, by size and quality',
        },
        {
            label: 'Reasoning',
            min: e.min.reasoning,
            max: e.max.reasoning,
            rate: r.reasoning_tokens,
            cost: c.reasoning,
            note: 'varies, known after it runs',
        },
    ];
});

const range = (min: string, max: string): string =>
    min === max ? min : `${min} to ${max}`;

const cheaper = computed(() => {
    const qualities = props.pricing.qualities;
    const current = qualities.indexOf(props.quality);

    return qualities
        .slice(0, Math.max(current, 0))
        .reverse()
        .filter((quality) => props.estimate.max_by_quality[quality])
        .map((quality) => ({
            quality,
            label: capitalise(quality),
            max: props.estimate.max_by_quality[quality].display,
        }));
});
</script>

<template>
    <div class="grid gap-3 text-xs md:grid-cols-[1fr_16rem]">
        <table class="w-full">
            <thead class="text-muted-foreground">
                <tr class="border-b">
                    <th class="py-1.5 text-left font-medium">Tokens</th>
                    <th class="py-1.5 text-right font-medium">Count</th>
                    <th class="py-1.5 text-right font-medium">
                        Pixelforge cost
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in rows"
                    :key="row.label"
                    class="border-b last:border-0"
                >
                    <td class="py-1.5">
                        {{ row.label }}
                        <span class="block text-muted-foreground"
                            >{{ row.note }}, ${{ row.rate }} per 1M</span
                        >
                    </td>
                    <td class="py-1.5 text-right align-top tabular-nums">
                        {{
                            range(
                                row.min.toLocaleString(),
                                row.max.toLocaleString(),
                            )
                        }}
                    </td>
                    <td class="py-1.5 text-right align-top tabular-nums">
                        {{ range(row.cost.min.display, row.cost.max.display) }}
                    </td>
                </tr>
            </tbody>
        </table>
        <div class="space-y-2 text-muted-foreground">
            <p>
                You pay the actual cost when the image is ready, never more than
                <strong class="text-foreground"
                    ><Amount :money="estimate.max" /></strong
                >: Pixelforge's token price plus our
                {{ pricing.markup_percent }}% fee. We reserve the maximum and
                refund the difference right after.
            </p>
            <p v-if="cheaper.length">
                Want to spend less?
                <span v-for="(option, index) in cheaper" :key="option.quality">
                    <button
                        type="button"
                        class="font-medium text-foreground underline underline-offset-4"
                        @click="emit('chooseQuality', option.quality)"
                    >
                        {{ option.label }}
                    </button>
                    costs at most {{ option.max
                    }}{{ index < cheaper.length - 1 ? ', ' : '.' }}
                </span>
            </p>
        </div>
    </div>
</template>
