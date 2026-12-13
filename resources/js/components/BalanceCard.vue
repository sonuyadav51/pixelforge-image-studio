<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Wallet } from '@lucide/vue';
import { ref } from 'vue';
import Amount from '@/components/pixelforge/Amount.vue';
import InputError from '@/components/InputError.vue';
import ChoiceCards from '@/components/pixelforge/ChoiceCards.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { store } from '@/routes/credits';
import { buyCreditsOpen } from '@/lib/buyCredits';

const page = usePage();
const open = buyCreditsOpen;
const pack = ref<string>(String(page.props.creditPacks[1] ?? 10));
const processing = ref(false);

function buy(): void {
    router.post(
        store(),
        { dollars: Number(pack.value) },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onSuccess: () => (open.value = false),
        },
    );
}
</script>

<template>
    <div
        v-if="page.props.balance"
        class="rounded-lg border border-sidebar-border bg-sidebar-accent/40 p-3 text-sm group-data-[collapsible=icon]:hidden"
    >
        <div class="flex items-center gap-2 text-xs text-muted-foreground">
            <Wallet class="size-3.5" /> Credit balance
        </div>
        <div class="mt-1 text-lg font-semibold">
            <Amount :money="page.props.balance" />
        </div>
        <p
            v-if="
                page.props.reserved &&
                page.props.reserved.exact !== '$0.000000000'
            "
            class="text-xs text-muted-foreground"
        >
            <Amount :money="page.props.reserved" /> reserved for images in
            progress, refunded down to the actual cost when they finish.
        </p>
        <Button
            variant="outline"
            size="sm"
            class="mt-2 w-full"
            @click="open = true"
            >Buy credits</Button
        >
    </div>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Buy credits</DialogTitle>
                <DialogDescription>
                    This is a demo: no payment is taken. Credits are US dollars
                    and each image costs Pixelforge's price plus 25%.
                </DialogDescription>
            </DialogHeader>

            <ChoiceCards
                v-model="pack"
                name="credit-pack"
                :options="
                    page.props.creditPacks.map((dollars) => ({
                        value: String(dollars),
                        label: `$${dollars}.00`,
                        hint: `Roughly ${Math.floor(dollars / 0.07)} medium square images`,
                    }))
                "
            />
            <InputError :message="page.props.errors?.dollars" />

            <DialogFooter>
                <Button variant="outline" @click="open = false">Cancel</Button>
                <Button :disabled="processing" @click="buy"
                    >Add ${{ pack }}.00</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
