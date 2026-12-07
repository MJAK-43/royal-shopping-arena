<script setup lang="ts">
import type { AnimationItem } from 'lottie-web';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { prefersReducedMotion } from '@/lib/effects';
import { loadLottie, type LottieName } from '@/lib/lottie';

/**
 * An illustrated animation drawn with Lottie (public/animations/<name>.json): an impact, fireworks, sparkles or a
 * shield that breaks. The player is loaded only when one plays, and nothing shows for reduced motion. It plays once
 * (`done` fires at the end) or loops; it never catches clicks.
 */
const props = withDefaults(defineProps<{ name: LottieName; loop?: boolean; speed?: number }>(), { loop: false, speed: 1 });
const emit = defineEmits<{ done: [] }>();

const box = ref<HTMLElement | null>(null);
let animation: AnimationItem | null = null;
let unmounted = false;

onMounted(async () => {
    if (prefersReducedMotion()) {
        emit('done');
        return;
    }
    try {
        const [{ default: lottie }, data] = await Promise.all([import('lottie-web/build/player/lottie_light'), loadLottie(props.name)]);
        if (unmounted || !box.value) return;
        animation = lottie.loadAnimation({
            container: box.value,
            renderer: 'svg',
            loop: props.loop,
            autoplay: true,
            animationData: data,
            rendererSettings: { preserveAspectRatio: 'xMidYMid meet' },
        });
        animation.setSpeed(props.speed);
        animation.addEventListener('complete', () => emit('done'));
    } catch {
        emit('done');
    }
});
onBeforeUnmount(() => {
    unmounted = true;
    animation?.destroy();
});
</script>

<template>
    <div ref="box" class="lottie-fx" aria-hidden="true" />
</template>

<style scoped>
.lottie-fx {
    pointer-events: none;
}
</style>
