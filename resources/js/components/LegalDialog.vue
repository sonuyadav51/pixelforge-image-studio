<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/** Terms of Service and Privacy Policy, shown in a pop-up from the sign up form. */
const props = defineProps<{ document: 'terms' | 'privacy' }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ accept: [] }>();

const page = usePage();

function accept(): void {
    emit('accept');
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{
                    props.document === 'terms'
                        ? 'Terms of Service'
                        : 'Privacy Policy'
                }}</DialogTitle>
                <DialogDescription>
                    Pixelforge Studio is a demo built for a hiring assessment.
                    Last updated 13 December 2026.
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="props.document === 'terms'"
                class="space-y-3 text-sm text-muted-foreground [&_strong]:text-foreground"
            >
                <p>
                    <strong>What this is.</strong> A demo app that creates
                    images through Pixelforge, a simulated image API. Images are
                    abstract placeholders, not real AI artwork.
                </p>
                <p>
                    <strong>Credits.</strong> Credits are shown in US dollars
                    but are not money. "Buy credits" takes no payment. Credits
                    have no cash value, cannot be withdrawn and may be reset.
                </p>
                <p>
                    <strong>Fair use.</strong> One account per person. Do not
                    try to get around rate limits or daily caps, attack the
                    service, or submit unlawful, hateful or sexual content
                    involving minors. We may suspend accounts that do.
                </p>
                <p>
                    <strong>Availability.</strong> The service is provided as
                    is, without uptime or quality promises, and will be shut
                    down when the assessment ends. Download any image you want
                    to keep; image links expire after 24 hours.
                </p>
                <p>
                    <strong>Liability.</strong> To the extent the law allows, we
                    are not liable for any loss from using this demo.
                </p>
            </div>

            <div
                v-else
                class="space-y-3 text-sm text-muted-foreground [&_strong]:text-foreground"
            >
                <p>
                    <strong>What we store.</strong> Your name, email address and
                    a hashed password (never the password itself); passkeys and
                    two-factor settings if you add them; your prompts, image
                    settings, costs and credit history.
                </p>
                <p>
                    <strong>Who sees it.</strong> Prompts and settings are sent
                    to Pixelforge to create images. Emails are sent through
                    Amazon SES from <strong>{{ page.props.mailFrom }}</strong>.
                    Nothing is sold or shared for advertising, and there are no
                    tracking cookies, only the session and security cookies the
                    app needs.
                </p>
                <p>
                    <strong>Security.</strong> HTTPS everywhere, encrypted X
                    kept for 14 days. Server logs are kept for up to 30 days.
                </p>
                <p>
                    <strong>Your choices.</strong> You can delete your account
                    at any time in Settings, which removes your data. All data
                    is deleted when the demo is shut down.
                </p>
            </div>

            <DialogFooter>
                <Button variant="outline" @click="open = false">Close</Button>
                <Button @click="accept">I agree</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
