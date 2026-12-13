<script setup lang="ts">
import { Deferred, Head, Link } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from '@lucide/vue';
import Amount from '@/components/pixelforge/Amount.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { report } from '@/routes/admin';
import type { Money } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Admin report', href: report() }] },
});

type Totals = {
    generations: number;
    charged: Money;
    provider_cost: Money;
    profit: Money;
};

type ReconciliationRow = {
    date: string;
    our_generations: number;
    their_generations: number;
    our_cost: Money;
    their_cost: Money;
    matches: boolean;
};

defineProps<{
    days: number;
    from: string;
    to: string;
    totals: Totals;
    perDay: (Totals & { date: string })[];
    perUser: (Totals & { user: string; email: string })[];
    reconciliation?: { error: string | null; rows: ReconciliationRow[] };
    failedCount: number;
}>();

const ranges = [7, 30, 90];
</script>

<template>
    <Head title="Admin report" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">Admin report</h1>
                <p class="text-sm text-muted-foreground">
                    {{ from }} to {{ to }} (UTC). Days are when an image
                    finished, the same way Pixelforge bills in
                    <code>GET /v1/usage</code>.
                </p>
            </div>
            <div class="flex gap-1 border-b">
                <Link
                    v-for="range in ranges"
                    :key="range"
                    :href="report({ query: { days: range } })"
                    preserve-scroll
                    class="-mb-px border-b-2 px-3 py-1.5 text-sm"
                    :class="
                        range === days
                            ? 'border-primary font-medium'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                    >Last {{ range }} days</Link
                >
            </div>
        </div>

        <!-- Totals -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Paid images</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">
                    {{ totals.generations }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ failedCount }} failed (free)
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Charged to users</p>
                <p class="mt-1 text-2xl font-semibold">
                    <Amount :money="totals.charged" />
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Pixelforge cost</p>
                <p class="mt-1 text-2xl font-semibold">
                    <Amount :money="totals.provider_cost" />
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Profit</p>
                <p class="mt-1 text-2xl font-semibold">
                    <Amount :money="totals.profit" />
                </p>
            </div>
        </div>

        <!-- Reconciliation -->
        <section class="rounded-xl border bg-card">
            <div class="border-b p-4">
                <h2 class="font-medium">Check against Pixelforge</h2>
                <p class="text-sm text-muted-foreground">
                    Our recorded Pixelforge cost per day next to what
                    <code>GET /v1/usage</code> says for this API key. They
                    should match to the nanodollar.
                </p>
            </div>
            <Deferred data="reconciliation">
                <template #fallback>
                    <div class="space-y-2 p-4" aria-busy="true">
                        <Skeleton v-for="i in 4" :key="i" class="h-7" />
                    </div>
                </template>
                <p
                    v-if="reconciliation?.error"
                    class="p-4 text-sm text-destructive"
                >
                    {{ reconciliation.error }}
                </p>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-xs text-muted-foreground">
                            <tr class="border-b">
                                <th class="p-3 font-medium">Day</th>
                                <th class="p-3 text-right font-medium">
                                    Images (ours / theirs)
                                </th>
                                <th class="p-3 text-right font-medium">
                                    Our record
                                </th>
                                <th class="p-3 text-right font-medium">
                                    Pixelforge
                                </th>
                                <th class="p-3 font-medium">Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in reconciliation?.rows.filter(
                                    (r) =>
                                        r.our_generations > 0 ||
                                        r.their_generations > 0,
                                )"
                                :key="row.date"
                                class="border-b last:border-0"
                            >
                                <td class="p-3">{{ row.date }}</td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ row.our_generations }} /
                                    {{ row.their_generations }}
                                </td>
                                <td class="p-3 text-right font-mono text-xs">
                                    {{ row.our_cost.exact }}
                                </td>
                                <td class="p-3 text-right font-mono text-xs">
                                    {{ row.their_cost.exact }}
                                </td>
                                <td class="p-3">
                                    <span
                                        v-if="row.matches"
                                        class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400"
                                        ><CircleCheck class="size-4" />
                                        Matches</span
                                    >
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 text-red-700 dark:text-red-400"
                                        ><CircleAlert class="size-4" />
                                        Differs</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-if="
                            !reconciliation?.rows.some(
                                (r) =>
                                    r.our_generations > 0 ||
                                    r.their_generations > 0,
                            )
                        "
                        class="p-4 text-sm text-muted-foreground"
                    >
                        No billed images in this range yet.
                    </p>
                </div>
            </Deferred>
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Per day -->
            <section class="rounded-xl border bg-card">
                <h2 class="border-b p-4 font-medium">Per day</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-xs text-muted-foreground">
                            <tr class="border-b">
                                <th class="p-3 font-medium">Day</th>
                                <th class="p-3 text-right font-medium">
                                    Paid images
                                </th>
                                <th class="p-3 text-right font-medium">
                                    Charged
                                </th>
                                <th class="p-3 text-right font-medium">Cost</th>
                                <th class="p-3 text-right font-medium">
                                    Profit
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in perDay.filter(
                                    (r) => r.generations > 0,
                                )"
                                :key="row.date"
                                class="border-b last:border-0"
                            >
                                <td class="p-3">{{ row.date }}</td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ row.generations }}
                                </td>
                                <td class="p-3 text-right">
                                    <Amount :money="row.charged" />
                                </td>
                                <td class="p-3 text-right">
                                    <Amount :money="row.provider_cost" />
                                </td>
                                <td class="p-3 text-right">
                                    <Amount :money="row.profit" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-if="!perDay.some((r) => r.generations > 0)"
                        class="p-4 text-sm text-muted-foreground"
                    >
                        No images finished in this range.
                    </p>
                </div>
            </section>

            <!-- Per user -->
            <section class="rounded-xl border bg-card">
                <h2 class="border-b p-4 font-medium">Per user</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-xs text-muted-foreground">
                            <tr class="border-b">
                                <th class="p-3 font-medium">User</th>
                                <th class="p-3 text-right font-medium">
                                    Paid images
                                </th>
                                <th class="p-3 text-right font-medium">
                                    Charged
                                </th>
                                <th class="p-3 text-right font-medium">Cost</th>
                                <th class="p-3 text-right font-medium">
                                    Profit
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in perUser"
                                :key="row.email"
                                class="border-b last:border-0"
                            >
                                <td class="p-3">
                                    {{ row.user }}
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ row.email }}</span
                                    >
                                </td>
                                <td class="p-3 text-right tabular-nums">
                                    {{ row.generations }}
                                </td>
                                <td class="p-3 text-right">
                                    <Amount :money="row.charged" />
                                </td>
                                <td class="p-3 text-right">
                                    <Amount :money="row.provider_cost" />
                                </td>
                                <td class="p-3 text-right">
                                    <Amount :money="row.profit" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-if="perUser.length === 0"
                        class="p-4 text-sm text-muted-foreground"
                    >
                        No spend in this range.
                    </p>
                </div>
            </section>
        </div>
    </div>
</template>
