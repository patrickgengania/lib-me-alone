<script setup>
import { computed, onUnmounted, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AppShell from '../Components/AppShell.vue';
import AvatarCropDialog from '../Components/AvatarCropDialog.vue';
import FormErrors from '../Components/FormErrors.vue';
import FormField from '../Components/FormField.vue';
import Icon from '../Components/Icon.vue';
import LibraryCardBarcode from '../Components/LibraryCardBarcode.vue';
import PageTitle from '../Components/PageTitle.vue';
import PasswordFields from '../Components/PasswordFields.vue';
import SubmitButton from '../Components/SubmitButton.vue';

const props = defineProps({ profile: Object, googleConnected: Boolean, setupRequired: Boolean, libraryCard: Object });
const page = usePage();
const user = computed(() => page.props.auth.user);
const title = computed(() => props.setupRequired ? 'Complete your profile' : 'Account settings');
const initials = computed(() => user.value.name.trim().split(/\s+/).slice(0, 2).map((word) => word[0]).join('').toUpperCase());
const profile = useForm({
    name: user.value.name,
    email: user.value.email,
    display_name: props.profile.display_name || '',
    phone: props.profile.phone || '',
    bio: props.profile.bio || '',
    favorite_genre: props.profile.favorite_genre || '',
    current_password: '',
    avatar: null,
});
const emailChanged = computed(() => profile.email.trim().toLowerCase() !== user.value.email);
const credentials = useForm({ current_password: '', password: '', password_confirmation: '' });
const googleLink = useForm({});
const deferSetup = useForm({});
const preview = ref('');
const cropSource = ref('');
const fileInput = ref(null);
const dragging = ref(false);

function clearPreview() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = '';
    if (fileInput.value) fileInput.value.value = '';
    profile.avatar = null;
}

function selectAvatar(file) {
    if (!file) return;
    if (fileInput.value) fileInput.value.value = '';
    profile.clearErrors('avatar');
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
        profile.setError('avatar', 'Choose a JPG, PNG, or WEBP image up to 2 MB.');
        return;
    }

    closeCrop();
    cropSource.value = URL.createObjectURL(file);
}

function closeCrop() {
    if (cropSource.value) URL.revokeObjectURL(cropSource.value);
    cropSource.value = '';
}

function useCroppedAvatar(file) {
    clearPreview();
    profile.avatar = file;
    preview.value = URL.createObjectURL(file);
    closeCrop();
}

function dropAvatar(event) {
    dragging.value = false;
    selectAvatar(event.dataTransfer.files[0]);
}

onUnmounted(() => {
    clearPreview();
    closeCrop();
});

function saveProfile() {
    if (profile.errors.avatar && !profile.avatar) return;

    profile.transform((data) => ({ ...data, _method: 'patch' })).post('/profile', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            clearPreview();
            profile.reset('current_password');
            profile.defaults();
        },
        onError: () => profile.reset('current_password'),
    });
}

function changePassword() {
    credentials.patch('/profile/password', {
        preserveScroll: true,
        onSuccess: () => credentials.reset(),
        onError: () => credentials.reset('current_password'),
    });
}
</script>

<template>
    <AppShell :title="title">
        <PageTitle :title="title" :description="setupRequired ? 'Add a display name and phone number. You can also finish later from Account settings.' : undefined" />
        <section v-if="libraryCard" class="mb-6 max-w-lg" aria-labelledby="library-card-title">
            <div class="overflow-hidden rounded-2xl border border-brass/70 bg-linear-to-br from-accent-panel via-surface to-forest shadow-lg">
                <div class="flex items-center gap-3 border-b border-brass/40 px-5 py-4 sm:px-6">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg border border-brass/60 bg-surface text-gold">
                        <Icon name="library" :size="21" />
                    </span>
                    <div>
                        <p class="font-semibold text-ink">Lib Me Alone</p>
                        <h2 id="library-card-title" class="text-xs font-semibold tracking-widest text-gold uppercase">Library card</h2>
                    </div>
                </div>
                <div class="flex items-start gap-4 px-5 py-5 sm:px-6">
                    <img v-if="user.avatar_url" :src="user.avatar_url" alt="" width="56" height="56" class="size-14 shrink-0 rounded-lg border border-brass/50 object-cover">
                    <span v-else aria-hidden="true" class="grid size-14 shrink-0 place-items-center rounded-lg border border-brass/50 bg-accent-panel text-lg font-bold text-gold">{{ initials }}</span>
                    <dl class="min-w-0">
                        <dt class="text-xs text-muted">Cardholder</dt>
                        <dd class="mb-2 font-semibold wrap-anywhere text-ink">{{ user.name }}</dd>
                        <dt class="text-xs text-muted">Library card number</dt>
                        <dd data-testid="library-card-number" class="font-mono text-xl font-semibold tracking-wider wrap-anywhere text-gold select-all sm:text-2xl">{{ libraryCard.number }}</dd>
                    </dl>
                </div>
                <div class="border-t border-brass/40 bg-workspace/45 px-5 py-3 sm:px-6">
                    <LibraryCardBarcode :number="libraryCard.number" />
                    <p v-if="libraryCard.issued" class="mt-2 text-xs text-muted">Issued {{ libraryCard.issued }}</p>
                </div>
            </div>
            <p class="mt-2 text-sm text-muted">Show this card when borrowing or returning books.</p>
            <button v-if="setupRequired" type="button" class="button button-secondary mt-3" :disabled="profile.processing || deferSetup.processing"
                @click="deferSetup.post('/profile/defer-setup')">Fill out later</button>
        </section>
        <div class="grid max-w-5xl items-start gap-5 xl:grid-cols-2">
            <form class="panel space-y-4 p-5 sm:p-6" @submit.prevent="saveProfile">
                <h2 class="section-title">Profile</h2>
                <FormErrors :errors="profile.errors" />
                <div class="rounded-lg border border-dashed border-line bg-workspace p-4" :class="{ 'border-brass': dragging }"
                    @dragover.prevent="dragging = true" @dragleave="dragging = false" @drop.prevent="dropAvatar">
                    <div class="flex flex-wrap items-center gap-4">
                        <img v-if="preview || user.avatar_url" :src="preview || user.avatar_url" alt="Profile picture preview" width="72" height="72" class="size-18 rounded-full object-cover">
                        <span v-else class="flex size-18 items-center justify-center rounded-full bg-accent-panel text-xl font-bold text-gold" aria-hidden="true">{{ initials }}</span>
                        <div class="min-w-0">
                            <label for="profile-avatar" class="button button-secondary cursor-pointer focus-within:outline focus-within:outline-offset-2">Choose profile picture
                                <input id="profile-avatar" ref="fileInput" class="sr-only" type="file" accept="image/jpeg,image/png,image/webp"
                                    :aria-invalid="Boolean(profile.errors.avatar)" aria-describedby="avatar-hint"
                                    @change="selectAvatar($event.target.files[0])">
                            </label>
                            <p id="avatar-hint" class="mt-1 text-xs text-muted">Or drop a JPG, PNG, or WEBP image up to 2 MB.</p>
                            <button v-if="preview || profile.errors.avatar" type="button" class="record-link" @click="clearPreview(); profile.clearErrors('avatar')">Clear selection</button>
                        </div>
                    </div>
                </div>
                <FormField id="name" v-model="profile.name" label="Full name" autocomplete="name" maxlength="120" :error="profile.errors.name" required />
                <FormField id="display_name" v-model="profile.display_name" label="Display name / username" maxlength="80" :error="profile.errors.display_name" :required="setupRequired" />
                <FormField id="email" v-model="profile.email" type="email" label="Email address" autocomplete="email" maxlength="254" :error="profile.errors.email" required />
                <FormField v-if="emailChanged" id="profile_current_password" v-model="profile.current_password" label="Current password for email change" type="password"
                    autocomplete="current-password" :error="profile.errors.current_password" required />
                <FormField id="phone" v-model="profile.phone" label="Phone" type="tel" autocomplete="tel" maxlength="32"
                    :error="profile.errors.phone" :required="setupRequired" />
                <FormField id="bio" v-model="profile.bio" label="Bio" type="textarea" maxlength="1000" :error="profile.errors.bio" />
                <FormField id="favorite_genre" v-model="profile.favorite_genre" label="Favorite genre" maxlength="100" :error="profile.errors.favorite_genre" />
                <p class="text-sm text-muted">{{ user.role === 'admin' ? 'Administrator' : 'Library member' }}</p>
                <SubmitButton :busy="profile.processing" :disabled="deferSetup.processing">{{ setupRequired ? 'Save and continue' : 'Save profile' }}</SubmitButton>
            </form>
            <div v-if="!setupRequired" class="space-y-5">
                <form class="panel space-y-4 p-5 sm:p-6" novalidate @submit.prevent="changePassword">
                    <h2 class="section-title">Change password</h2>
                    <FormErrors :errors="credentials.errors" />
                    <FormField id="current_password" v-model="credentials.current_password" label="Current password" type="password" autocomplete="current-password" :error="credentials.errors.current_password" required />
                    <PasswordFields v-model:password="credentials.password" v-model:confirmation="credentials.password_confirmation"
                        label="New password" confirmation-label="Confirm new password" :errors="credentials.errors"
                        @update:password="credentials.clearErrors('password', 'password_confirmation')" @update:confirmation="credentials.clearErrors('password_confirmation')" />
                    <SubmitButton :busy="credentials.processing">Update password</SubmitButton>
                </form>
                <section v-if="$page.props.googleSignIn || googleConnected" class="panel space-y-3 p-5 sm:p-6">
                    <h2 class="section-title">Google sign-in</h2>
                    <p v-if="googleConnected" class="text-sm text-muted">Google account connected.</p>
                    <template v-else>
                        <p class="text-sm text-muted">Connect the Google account that uses your library email address.</p>
                        <button type="button" class="button button-secondary" :disabled="googleLink.processing" @click="googleLink.post('/profile/google')">Connect Google account</button>
                    </template>
                </section>
            </div>
        </div>
        <AvatarCropDialog :source="cropSource" @close="closeCrop" @apply="useCroppedAvatar" />
    </AppShell>
</template>
