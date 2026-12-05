/**
 * The ambient sound of each landscape, generated in the browser under the music: wind, snow bells, birds, neon
 * hum, crackling embers… A soft bed of filtered noise plus small events at random moments. No audio file.
 */
import type { LandscapeKey } from '@/lib/landscapes';

type Recipe = {
    /** Filtered noise: its filter, centre frequency, level, and how much and how fast the wind moves it. */
    bed: { type: BiquadFilterType; frequency: number; level: number; sweep: number; speed: number } | null;
    /** A hum under the noise (neon, forge). */
    hum: { frequency: number; wave: OscillatorType; level: number } | null;
    /** Small events and how many per second on average. */
    events: { kind: 'chime' | 'bells' | 'bird' | 'blip' | 'crackle' | 'crystal'; rate: number }[];
};

const RECIPES: Record<LandscapeKey, Recipe> = {
    palace: { bed: { type: 'lowpass', frequency: 420, level: 0.035, sweep: 120, speed: 0.05 }, hum: null, events: [{ kind: 'chime', rate: 0.12 }] },
    christmas: { bed: { type: 'lowpass', frequency: 700, level: 0.03, sweep: 200, speed: 0.08 }, hum: null, events: [{ kind: 'bells', rate: 0.1 }] },
    garden: { bed: { type: 'bandpass', frequency: 1800, level: 0.02, sweep: 300, speed: 0.1 }, hum: null, events: [{ kind: 'bird', rate: 0.35 }] },
    neon: {
        bed: { type: 'highpass', frequency: 5000, level: 0.008, sweep: 0, speed: 0 },
        hum: { frequency: 55, wave: 'sawtooth', level: 0.012 },
        events: [{ kind: 'blip', rate: 0.25 }],
    },
    desert: { bed: { type: 'bandpass', frequency: 600, level: 0.06, sweep: 380, speed: 0.07 }, hum: null, events: [] },
    ice: { bed: { type: 'bandpass', frequency: 1400, level: 0.04, sweep: 600, speed: 0.06 }, hum: null, events: [{ kind: 'crystal', rate: 0.15 }] },
    volcano: {
        bed: { type: 'lowpass', frequency: 160, level: 0.09, sweep: 40, speed: 0.04 },
        hum: { frequency: 41, wave: 'sine', level: 0.03 },
        events: [{ kind: 'crackle', rate: 1.2 }],
    },
};

let current: { key: LandscapeKey; bus: GainNode; stop: () => void } | null = null;
let noise: AudioBuffer | null = null;

const noiseBuffer = (audio: AudioContext) => {
    if (noise && noise.sampleRate === audio.sampleRate) return noise;
    noise = audio.createBuffer(1, audio.sampleRate * 2, audio.sampleRate);
    const data = noise.getChannelData(0);
    for (let index = 0; index < data.length; index++) data[index] = Math.random() * 2 - 1;
    return noise;
};

const tone = (
    audio: AudioContext,
    bus: AudioNode,
    frequency: number,
    start: number,
    length: number,
    level: number,
    wave: OscillatorType = 'sine',
    slideTo?: number,
) => {
    const oscillator = audio.createOscillator();
    const gain = audio.createGain();
    oscillator.type = wave;
    oscillator.frequency.setValueAtTime(frequency, start);
    if (slideTo) oscillator.frequency.exponentialRampToValueAtTime(slideTo, start + length);
    gain.gain.setValueAtTime(0.0001, start);
    gain.gain.exponentialRampToValueAtTime(level, start + 0.01);
    gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
    oscillator.connect(gain).connect(bus);
    oscillator.start(start);
    oscillator.stop(start + length + 0.05);
};

const burst = (audio: AudioContext, bus: AudioNode, start: number, length: number, level: number, frequency: number) => {
    const source = audio.createBufferSource();
    const filter = audio.createBiquadFilter();
    const gain = audio.createGain();
    source.buffer = noiseBuffer(audio);
    filter.type = 'bandpass';
    filter.frequency.value = frequency;
    gain.gain.setValueAtTime(level, start);
    gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
    source.connect(filter).connect(gain).connect(bus);
    source.start(start, Math.random());
    source.stop(start + length + 0.02);
};

const PENTATONIC = [72, 74, 76, 79, 81, 84, 86, 88];
const midi = (note: number) => 440 * 2 ** ((note - 69) / 12);
const pick = <T>(items: T[]) => items[Math.floor(Math.random() * items.length)];

const playEvent = (audio: AudioContext, bus: AudioNode, kind: Recipe['events'][number]['kind']) => {
    const now = audio.currentTime + 0.02;
    switch (kind) {
        case 'chime':
            tone(audio, bus, midi(pick(PENTATONIC)), now, 1.6, 0.03, 'triangle');
            break;
        case 'bells':
            for (let index = 0; index < 6; index++) burst(audio, bus, now + index * 0.07, 0.12, 0.05, 6500 + Math.random() * 2500);
            tone(audio, bus, midi(pick([84, 88, 91])), now, 0.9, 0.02, 'sine');
            break;
        case 'bird': {
            const base = 2200 + Math.random() * 1600;
            for (let index = 0; index < 2 + Math.floor(Math.random() * 3); index++) {
                tone(audio, bus, base, now + index * 0.13, 0.1, 0.025, 'sine', base * (1.2 + Math.random() * 0.4));
            }
            break;
        }
        case 'blip':
            tone(audio, bus, midi(pick([60, 67, 72, 79])), now, 0.12, 0.02, 'square');
            break;
        case 'crackle':
            burst(audio, bus, now, 0.03 + Math.random() * 0.04, 0.08, 1500 + Math.random() * 3000);
            break;
        case 'crystal':
            tone(audio, bus, midi(pick([88, 91, 93, 96])), now, 2.2, 0.02, 'sine');
            tone(audio, bus, midi(pick([88, 91, 93, 96])) * 1.005, now + 0.05, 2, 0.012, 'sine');
            break;
    }
};

const start = (audio: AudioContext, key: LandscapeKey, level: number) => {
    const recipe = RECIPES[key];
    const bus = audio.createGain();
    bus.gain.setValueAtTime(0, audio.currentTime);
    bus.gain.linearRampToValueAtTime(level, audio.currentTime + 2);
    bus.connect(audio.destination);
    const stops: (() => void)[] = [];

    if (recipe.bed) {
        const source = audio.createBufferSource();
        const filter = audio.createBiquadFilter();
        const gain = audio.createGain();
        source.buffer = noiseBuffer(audio);
        source.loop = true;
        filter.type = recipe.bed.type;
        filter.frequency.value = recipe.bed.frequency;
        gain.gain.value = recipe.bed.level;
        source.connect(filter).connect(gain).connect(bus);
        if (recipe.bed.sweep > 0) {
            // The wind: a slow wave moves the filter.
            const wind = audio.createOscillator();
            const depth = audio.createGain();
            wind.frequency.value = recipe.bed.speed;
            depth.gain.value = recipe.bed.sweep;
            wind.connect(depth).connect(filter.frequency);
            wind.start();
            stops.push(() => wind.stop());
        }
        source.start();
        stops.push(() => source.stop());
    }
    if (recipe.hum) {
        const oscillator = audio.createOscillator();
        const filter = audio.createBiquadFilter();
        const gain = audio.createGain();
        oscillator.type = recipe.hum.wave;
        oscillator.frequency.value = recipe.hum.frequency;
        filter.type = 'lowpass';
        filter.frequency.value = 220;
        gain.gain.value = recipe.hum.level;
        oscillator.connect(filter).connect(gain).connect(bus);
        oscillator.start();
        stops.push(() => oscillator.stop());
    }
    const timer = setInterval(() => {
        if (audio.state !== 'running') return;
        recipe.events.forEach((event) => {
            if (Math.random() < event.rate * 0.25) playEvent(audio, bus, event.kind);
        });
    }, 250);
    stops.push(() => clearInterval(timer));

    return {
        bus,
        stop: () => {
            bus.gain.cancelScheduledValues(audio.currentTime);
            bus.gain.setValueAtTime(bus.gain.value, audio.currentTime);
            bus.gain.linearRampToValueAtTime(0, audio.currentTime + 1.5);
            setTimeout(() => {
                stops.forEach((stop) => {
                    try {
                        stop();
                    } catch {
                        // Already stopped.
                    }
                });
                bus.disconnect();
            }, 1700);
        },
    };
};

/** Plays (or cross-fades to) the ambient sound of a landscape; null stops it. */
export const playAmbience = (audio: AudioContext | null, key: LandscapeKey | null, level = 0.5) => {
    if (!audio) return;
    if (current?.key === key) {
        current.bus.gain.setTargetAtTime(level, audio.currentTime, 0.5);
        return;
    }
    current?.stop();
    current = null;
    if (!key || !RECIPES[key]) return;
    current = { key, ...start(audio, key, level) };
};

export const stopAmbience = () => {
    current?.stop();
    current = null;
};
