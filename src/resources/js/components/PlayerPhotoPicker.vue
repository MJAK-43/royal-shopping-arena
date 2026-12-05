<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Camera, Image as ImageIcon } from 'lucide-vue-next';
import { ref } from 'vue';
import PlayerAvatar from '@/components/PlayerAvatar.vue';

/**
 * A player puts a photo in place of their avatar, in the lobby or during the game: from the camera or the gallery.
 * The picture is cropped to a centred square and reduced on the phone before it is sent.
 */
const props = defineProps<{ gameCode: string; avatar: string | null; isCaptain: boolean }>();

const photoError = ref('');
const photoBusy = ref(false);
const hasPhoto = (avatar: string | null | undefined) => (avatar ?? '').startsWith('photo:');

const reducePhoto = (file: File): Promise<Blob> =>
    new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            const side = Math.min(image.naturalWidth, image.naturalHeight);
            const canvas = document.createElement('canvas');
            canvas.width = 512;
            canvas.height = 512;
            canvas.getContext('2d')?.drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 2, side, side, 0, 0, 512, 512);
            URL.revokeObjectURL(url);
            canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('photo'))), 'image/jpeg', 0.86);
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('photo'));
        };
        image.src = url;
    });

const uploadPhoto = async (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    photoError.value = '';
    photoBusy.value = true;
    try {
        const blob = await reducePhoto(file);
        router.post(
            route('games.photo.store', { game: props.gameCode }),
            { photo: new File([blob], 'photo.jpg', { type: 'image/jpeg' }) },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (errors) => (photoError.value = errors.photo ?? Object.values(errors)[0] ?? "La photo n'a pas pu être envoyée."),
                onFinish: () => (photoBusy.value = false),
            },
        );
    } catch {
        photoError.value = "Cette image n'a pas pu être lue sur ce téléphone. Essayez « Prendre une photo » ou une image JPEG.";
        photoBusy.value = false;
    }
};

const removePhoto = () => {
    photoBusy.value = true;
    router.post(route('games.photo.destroy', { game: props.gameCode }), {}, { preserveScroll: true, onFinish: () => (photoBusy.value = false) });
};
</script>

<template>
    <div>
        <p class="flex items-center gap-2 text-sm font-black text-amber-200"><Camera class="h-4 w-4" /> Votre photo</p>
        <p class="mt-1 text-sm text-violet-100/55">Elle remplace votre avatar partout{{ isCaptain ? ' et devient l’image de votre équipe' : '' }}.</p>
        <div class="mt-3 flex items-center gap-3">
            <PlayerAvatar :avatar="avatar" size="lg" />
            <div class="flex flex-1 flex-col gap-2">
                <label class="royal-button royal-button--gold cursor-pointer" :class="{ 'pointer-events-none opacity-50': photoBusy }">
                    <Camera class="h-4 w-4" /> Prendre une photo
                    <input type="file" accept="image/*" capture="user" class="sr-only" :disabled="photoBusy" @change="uploadPhoto" />
                </label>
                <!-- Without "capture", the phone offers its gallery and files as well as the camera. -->
                <label class="royal-button royal-button--ghost cursor-pointer" :class="{ 'pointer-events-none opacity-50': photoBusy }">
                    <ImageIcon class="h-4 w-4" /> Choisir dans la galerie
                    <input type="file" accept="image/*" class="sr-only" :disabled="photoBusy" @change="uploadPhoto" />
                </label>
                <button
                    v-if="hasPhoto(avatar)"
                    type="button"
                    class="text-sm font-bold text-violet-100/60 hover:text-white"
                    :disabled="photoBusy"
                    @click="removePhoto"
                >
                    Retirer ma photo
                </button>
            </div>
        </div>
        <p v-if="photoBusy" class="mt-2 text-sm text-violet-100/60">Envoi de la photo…</p>
        <p v-if="photoError" class="mt-2 text-sm font-bold text-rose-300">{{ photoError }}</p>
    </div>
</template>
