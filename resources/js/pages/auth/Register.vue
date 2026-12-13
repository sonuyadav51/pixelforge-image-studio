<script setup lang="ts">
import { ref } from 'vue';
import { Form, Head } from '@inertiajs/vue3';
import EmailSenderNote from '@/components/EmailSenderNote.vue';
import InputError from '@/components/InputError.vue';
import LegalDialog from '@/components/LegalDialog.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import PasswordRequirements from '@/components/PasswordRequirements.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: 'Create an account',
        description: 'Enter your details below to create your account',
    },
});

const newPassword = ref('');
const termsAccepted = ref(false);
const legalDocument = ref<'terms' | 'privacy' | null>(null);
</script>

<template>
    <Head title="Register" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    placeholder="Full name"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    :tabindex="2"
                    autocomplete="email"
                    name="email"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    @input="
                        newPassword = ($event.target as HTMLInputElement).value
                    "
                    required
                    :tabindex="3"
                    autocomplete="new-password"
                    name="password"
                    placeholder="Password"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password" />
                <PasswordRequirements :value="newPassword" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    :tabindex="4"
                    autocomplete="new-password"
                    name="password_confirmation"
                    placeholder="Confirm password"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-start gap-3 text-sm">
                    <Checkbox
                        id="terms"
                        name="terms"
                        class="mt-0.5"
                        :model-value="termsAccepted"
                        :tabindex="5"
                        @update:model-value="termsAccepted = $event === true"
                    />
                    <Label
                        for="terms"
                        class="cursor-pointer leading-snug font-normal"
                    >
                        I agree to the
                        <button
                            type="button"
                            class="font-medium underline underline-offset-4"
                            @click.prevent="legalDocument = 'terms'"
                        >
                            Terms of Service
                        </button>
                        and
                        <button
                            type="button"
                            class="font-medium underline underline-offset-4"
                            @click.prevent="legalDocument = 'privacy'"
                        >
                            Privacy Policy
                        </button>
                    </Label>
                </div>
                <InputError :message="errors.terms" />
            </div>

            <p class="text-center text-xs text-muted-foreground">
                New accounts get
                <strong class="text-foreground">$2 of free credit</strong>,
                enough for dozens of test images.
            </p>

            <EmailSenderNote what="a link to confirm your email address" />

            <Button
                type="submit"
                class="mt-2 w-full"
                tabindex="6"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Create account
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            Already have an account?
            <TextLink
                :href="login()"
                class="underline underline-offset-4"
                :tabindex="6"
                >Log in</TextLink
            >
        </div>
    </Form>

    <LegalDialog
        v-if="legalDocument"
        :open="legalDocument !== null"
        :document="legalDocument"
        @update:open="(value) => !value && (legalDocument = null)"
        @accept="termsAccepted = true"
    />
</template>
