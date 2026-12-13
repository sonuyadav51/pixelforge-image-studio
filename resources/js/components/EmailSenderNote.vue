<script setup lang="ts">
import { Mail } from '@lucide/vue';
import { usePage } from '@inertiajs/vue3';

defineProps<{ what: string }>();

const page = usePage();
</script>

<template>
    <p
        class="flex gap-2 rounded-lg border bg-muted/40 p-3 text-left text-xs text-muted-foreground"
    >
        <Mail class="mt-px size-4 shrink-0" />
        <span>
            We send {{ what }} from
            <strong class="font-medium text-foreground">{{
                page.props.mailFrom
            }}</strong>
            (our sending domain for this demo). If it is not in your inbox
            within a minute, check the spam folder.
        </span>
    </p>
</template>
