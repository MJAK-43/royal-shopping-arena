import { ref } from 'vue';

type Cue = 'phase' | 'success' | 'warning' | 'mystery' | 'victory';

const storedSound = typeof window === 'undefined' ? true : window.localStorage.getItem('rsa-sound') !== 'off';
const soundEnabled = ref(storedSound);
let audioContext: AudioContext | null = null;

const frequencies: Record<Cue, number[]> = {
    phase: [392, 523],
    success: [523, 659, 784],
    warning: [220, 165],
    mystery: [330, 392, 494, 659],
    victory: [392, 523, 659, 784],
};

const playTone = (frequency: number, offset: number, duration: number) => {
    if (!audioContext) return;
    const oscillator = audioContext.createOscillator();
    const gain = audioContext.createGain();
    oscillator.type = 'sine';
    oscillator.frequency.value = frequency;
    gain.gain.setValueAtTime(0.0001, audioContext.currentTime + offset);
    gain.gain.exponentialRampToValueAtTime(0.07, audioContext.currentTime + offset + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, audioContext.currentTime + offset + duration);
    oscillator.connect(gain).connect(audioContext.destination);
    oscillator.start(audioContext.currentTime + offset);
    oscillator.stop(audioContext.currentTime + offset + duration + 0.02);
};

export function useGameExperience() {
    const unlock = async () => {
        if (!soundEnabled.value || typeof window === 'undefined') return;
        audioContext ??= new AudioContext();
        if (audioContext.state === 'suspended') await audioContext.resume();
    };

    const cue = async (name: Cue) => {
        if (!soundEnabled.value) return;
        await unlock();
        frequencies[name].forEach((frequency, index) => playTone(frequency, index * 0.09, name === 'victory' ? 0.36 : 0.2));
        if ('vibrate' in navigator && ['warning', 'mystery', 'victory'].includes(name)) {
            navigator.vibrate(name === 'victory' ? [40, 60, 80] : 35);
        }
    };

    const toggleSound = async () => {
        soundEnabled.value = !soundEnabled.value;
        window.localStorage.setItem('rsa-sound', soundEnabled.value ? 'on' : 'off');
        if (soundEnabled.value) {
            await cue('success');
        }
    };

    return { soundEnabled, toggleSound, cue, unlock };
}
