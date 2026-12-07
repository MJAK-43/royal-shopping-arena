import { ref } from 'vue';
import { playAmbience, stopAmbience } from '@/lib/ambience';
import type { LandscapeKey } from '@/lib/landscapes';
import { type MusicTheme, playFanfare, playMusic, stopMusic } from '@/lib/music';
import { playSfx, type Sfx } from '@/lib/sfx';
import { playSample, preloadSamples, type Sample, SAMPLES, stopSamples } from '@/lib/sounds';

type Cue = 'phase' | 'success' | 'warning' | 'mystery' | 'victory';
type AudioWindow = Window & typeof globalThis & { webkitAudioContext?: typeof AudioContext };

const readSoundPreference = () => {
    if (typeof window === 'undefined') return true;

    try {
        return window.localStorage.getItem('rsa-sound') !== 'off';
    } catch {
        return true;
    }
};

const storedSound = readSoundPreference();
const soundEnabled = ref(storedSound);
let audioContext: AudioContext | null = null;
let unlockListenersInstalled = false;
/** The music the page asked for, started as soon as sound is allowed. */
let wantedMusic: { theme: MusicTheme | null; level: number } = { theme: null, level: 0.06 };
/** The ambient sound of the landscape, started with the music. */
let wantedAmbience: { key: LandscapeKey | null; level: number } = { key: null, level: 0.5 };
/** Phones play effects lower than the main screen. */
let effectsLevel = 1;

const frequencies: Record<Cue, number[]> = {
    phase: [392, 523],
    success: [523, 659, 784],
    warning: [220, 165],
    mystery: [330, 392, 494, 659],
    victory: [392, 523, 659, 784],
};

/** The effects that have a recorded version in public/sounds. */
const SAMPLE_OF: Partial<Record<Sfx, Sample>> = {
    whoosh: 'swoosh',
    drumroll: 'drumroll',
    coins: 'coins',
    gong: 'gong',
    boom: 'boom',
    crowd: 'crowd',
    cash: 'cash',
    shatter: 'shatter',
    firework: 'firework',
};
/** The phones load only the few recorded sounds they play. */
const PHONE_SAMPLES: Sample[] = ['coins', 'boom', 'cash', 'shatter', 'fanfare'];

const getAudioContext = () => {
    if (typeof window === 'undefined') return null;

    const AudioContextConstructor = window.AudioContext ?? (window as AudioWindow).webkitAudioContext;
    if (!AudioContextConstructor) return null;

    if (!audioContext || audioContext.state === 'closed') {
        audioContext = new AudioContextConstructor();
    }

    return audioContext;
};

const unlockAudio = async () => {
    if (!soundEnabled.value) return false;

    const context = getAudioContext();
    if (!context) return false;

    try {
        if (context.state !== 'running') {
            // Starting a silent buffer inside the user gesture also unlocks audio on iOS Safari.
            const source = context.createBufferSource();
            source.buffer = context.createBuffer(1, 1, 22050);
            source.connect(context.destination);
            source.start(0);
            await context.resume();
        }

        if (context.state === 'running' && wantedMusic.theme) playMusic(context, wantedMusic.theme, wantedMusic.level);
        if (context.state === 'running' && wantedAmbience.key) playAmbience(context, wantedAmbience.key, wantedAmbience.level);
        return context.state === 'running';
    } catch {
        return false;
    }
};

const installUnlockListeners = () => {
    if (typeof window === 'undefined' || unlockListenersInstalled) return;

    const resume = () => void unlockAudio();
    window.addEventListener('pointerdown', resume, { passive: true });
    window.addEventListener('keydown', resume);
    unlockListenersInstalled = true;
};

const playTone = (context: AudioContext, frequency: number, offset: number, duration: number) => {
    const oscillator = context.createOscillator();
    const gain = context.createGain();
    oscillator.type = 'sine';
    oscillator.frequency.value = frequency;
    gain.gain.setValueAtTime(0.0001, context.currentTime + offset);
    gain.gain.exponentialRampToValueAtTime(0.1, context.currentTime + offset + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, context.currentTime + offset + duration);
    oscillator.connect(gain).connect(context.destination);
    oscillator.start(context.currentTime + offset);
    oscillator.stop(context.currentTime + offset + duration + 0.02);
};

export function useGameExperience() {
    installUnlockListeners();

    const unlock = unlockAudio;

    const cue = async (name: Cue) => {
        if (!soundEnabled.value) return;
        if (!(await unlock())) return;

        const context = getAudioContext();
        if (!context) return;

        frequencies[name].forEach((frequency, index) => playTone(context, frequency, index * 0.09, name === 'victory' ? 0.36 : 0.2));
        if (typeof navigator !== 'undefined' && 'vibrate' in navigator && ['warning', 'mystery', 'victory'].includes(name)) {
            navigator.vibrate(name === 'victory' ? [40, 60, 80] : 35);
        }
    };

    const toggleSound = async () => {
        soundEnabled.value = !soundEnabled.value;

        try {
            window.localStorage.setItem('rsa-sound', soundEnabled.value ? 'on' : 'off');
        } catch {
            // Audio remains usable when storage is unavailable (private browsing, blocked cookies).
        }

        if (soundEnabled.value) {
            await cue('success');
            if (wantedMusic.theme) playMusic(getAudioContext(), wantedMusic.theme, wantedMusic.level);
            if (wantedAmbience.key) playAmbience(getAudioContext(), wantedAmbience.key, wantedAmbience.level);
        } else {
            stopMusic();
            stopAmbience();
            stopSamples();
            if (audioContext?.state === 'running') await audioContext.suspend();
        }
    };

    /** Background music for the current moment of the game (null for silence); quieter on players' phones. */
    const music = (theme: MusicTheme | null, level = 0.06) => {
        wantedMusic = { theme, level };
        if (!soundEnabled.value || !theme) {
            stopMusic();
            return;
        }
        playMusic(getAudioContext(), theme, level);
    };

    const fanfare = async () => {
        if (!soundEnabled.value || !(await unlock())) return;
        if (!playSample('fanfare', effectsLevel)) playFanfare(getAudioContext());
    };

    /** The ambient sound of the landscape (null for none), under the music. */
    const ambience = (key: LandscapeKey | null, level = 0.5) => {
        wantedAmbience = { key, level };
        if (!soundEnabled.value || !key) {
            stopAmbience();
            return;
        }
        const context = getAudioContext();
        if (context?.state === 'running') playAmbience(context, key, level);
    };

    /** A sound effect of an animation; `level` sets the effects' volume for this device (lower on phones). */
    const sfx = async (name: Sfx) => {
        if (!soundEnabled.value || !(await unlock())) return;
        const sample = SAMPLE_OF[name];
        if (sample && playSample(sample, effectsLevel)) return;
        const context = getAudioContext();
        if (context) playSfx(context, name, effectsLevel);
    };
    /** The effects' volume for this device (lower on phones); it also loads the recorded sounds this device plays. */
    const setEffectsLevel = (level: number) => {
        effectsLevel = level;
        preloadSamples(level < 1 ? PHONE_SAMPLES : SAMPLES);
    };

    /** A short vibration on phones that support it (not iPhones). */
    const vibrate = (pattern: number | number[]) => {
        if (typeof navigator !== 'undefined' && 'vibrate' in navigator) navigator.vibrate(pattern);
    };

    return { soundEnabled, toggleSound, cue, unlock, music, fanfare, ambience, sfx, setEffectsLevel, vibrate };
}
