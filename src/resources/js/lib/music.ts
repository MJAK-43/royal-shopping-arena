/**
 * Original background music, generated in the browser (no audio file, no rights to clear): each moment of the game
 * has its own loop — tempo, scale, chords, bass, arpeggio and drums — and the loops cross-fade when the moment changes.
 */

export type MusicTheme = 'lobby' | 'auction' | 'game' | 'calm' | 'shop' | 'liquidation' | 'final';

type Theme = {
    bpm: number;
    /** MIDI note of the key. */
    root: number;
    /** Chord roots in semitones from the key, one per bar, and whether each chord is minor. */
    chords: [number, boolean][];
    bass: (number | null)[];
    /** Arpeggio steps as chord degrees (0 root, 1 third, 2 fifth, 3 octave), null for a rest. */
    arpeggio: (number | null)[];
    kick: number[];
    hat: number[];
    arpWave: OscillatorType;
    padWave: OscillatorType;
};

const THEMES: Record<MusicTheme, Theme> = {
    lobby: {
        bpm: 92,
        root: 57,
        chords: [
            [0, false],
            [7, false],
            [9, true],
            [5, false],
        ],
        bass: [0, null, null, null, 0, null, null, null, 0, null, null, null, 7, null, null, null],
        arpeggio: [0, null, 2, null, 1, null, 3, null, 2, null, 1, null, 3, null, 2, null],
        kick: [0, 8],
        hat: [4, 12],
        arpWave: 'triangle',
        padWave: 'sine',
    },
    auction: {
        bpm: 118,
        root: 52,
        chords: [
            [0, true],
            [8, false],
            [3, false],
            [10, false],
        ],
        bass: [0, null, 0, null, 12, null, 0, null, 0, null, 0, null, 10, null, 7, null],
        arpeggio: [0, 2, 3, 2, 1, 2, 3, 2, 0, 2, 3, 2, 1, 2, 3, 2],
        kick: [0, 4, 8, 12],
        hat: [2, 6, 10, 14],
        arpWave: 'square',
        padWave: 'triangle',
    },
    game: {
        bpm: 128,
        root: 55,
        chords: [
            [0, false],
            [9, true],
            [5, false],
            [7, false],
        ],
        bass: [0, null, 12, null, 0, 0, 12, null, 0, null, 12, null, 0, 7, 12, null],
        arpeggio: [0, 1, 2, 3, 2, 1, 0, 1, 2, 3, 2, 1, 3, 2, 1, 0],
        kick: [0, 4, 8, 12],
        hat: [2, 6, 10, 14],
        arpWave: 'square',
        padWave: 'sawtooth',
    },
    calm: {
        bpm: 84,
        root: 60,
        chords: [
            [0, false],
            [5, false],
            [9, true],
            [7, false],
        ],
        bass: [0, null, null, null, null, null, null, null, 7, null, null, null, null, null, null, null],
        arpeggio: [0, null, null, 2, null, null, 3, null, null, 1, null, null, 2, null, null, null],
        kick: [0],
        hat: [8],
        arpWave: 'sine',
        padWave: 'sine',
    },
    shop: {
        bpm: 104,
        root: 62,
        chords: [
            [0, false],
            [4, true],
            [5, false],
            [7, false],
        ],
        bass: [0, null, null, 7, null, null, 0, null, 5, null, null, 7, null, null, 5, null],
        arpeggio: [3, null, 2, null, 1, 2, null, 0, 3, null, 2, null, 1, 2, null, 0],
        kick: [0, 6, 8],
        hat: [4, 12, 14],
        arpWave: 'triangle',
        padWave: 'triangle',
    },
    liquidation: {
        bpm: 136,
        root: 50,
        chords: [
            [0, true],
            [1, false],
            [0, true],
            [10, false],
        ],
        bass: [0, 0, null, 0, 0, null, 0, 0, 0, 0, null, 0, 1, null, 1, null],
        arpeggio: [0, null, 1, null, 2, null, 1, null, 0, null, 1, null, 3, null, 2, null],
        kick: [0, 3, 8, 11],
        hat: [2, 6, 10, 14],
        arpWave: 'sawtooth',
        padWave: 'sawtooth',
    },
    final: {
        bpm: 140,
        root: 53,
        chords: [
            [0, true],
            [8, false],
            [10, false],
            [7, false],
        ],
        bass: [0, null, 0, 12, 0, null, 0, 12, 0, null, 0, 12, 7, null, 10, null],
        arpeggio: [0, 1, 2, 3, 0, 1, 2, 3, 3, 2, 1, 0, 3, 2, 1, 0],
        kick: [0, 4, 8, 10, 12],
        hat: [2, 6, 10, 14],
        arpWave: 'sawtooth',
        padWave: 'square',
    },
};

const STEPS_PER_BAR = 16;
const LOOKAHEAD_SECONDS = 0.15;

let context: AudioContext | null = null;
let master: GainNode | null = null;
let current: { theme: MusicTheme; bus: GainNode; step: number; nextTime: number } | null = null;
let timer: ReturnType<typeof setInterval> | null = null;
let volume = 0.06;
let noise: AudioBuffer | null = null;

const frequency = (midi: number) => 440 * 2 ** ((midi - 69) / 12);

const noiseBuffer = (audio: AudioContext) => {
    if (!noise) {
        noise = audio.createBuffer(1, audio.sampleRate * 0.2, audio.sampleRate);
        const data = noise.getChannelData(0);
        for (let index = 0; index < data.length; index += 1) data[index] = Math.random() * 2 - 1;
    }
    return noise;
};

const note = (audio: AudioContext, bus: GainNode, wave: OscillatorType, midi: number, time: number, length: number, level: number) => {
    const oscillator = audio.createOscillator();
    const gain = audio.createGain();
    oscillator.type = wave;
    oscillator.frequency.value = frequency(midi);
    gain.gain.setValueAtTime(0.0001, time);
    gain.gain.exponentialRampToValueAtTime(level, time + 0.015);
    gain.gain.exponentialRampToValueAtTime(0.0001, time + length);
    oscillator.connect(gain).connect(bus);
    oscillator.start(time);
    oscillator.stop(time + length + 0.05);
};

const kick = (audio: AudioContext, bus: GainNode, time: number) => {
    const oscillator = audio.createOscillator();
    const gain = audio.createGain();
    oscillator.frequency.setValueAtTime(130, time);
    oscillator.frequency.exponentialRampToValueAtTime(42, time + 0.18);
    gain.gain.setValueAtTime(0.9, time);
    gain.gain.exponentialRampToValueAtTime(0.0001, time + 0.22);
    oscillator.connect(gain).connect(bus);
    oscillator.start(time);
    oscillator.stop(time + 0.25);
};

const hat = (audio: AudioContext, bus: GainNode, time: number) => {
    const source = audio.createBufferSource();
    const filter = audio.createBiquadFilter();
    const gain = audio.createGain();
    source.buffer = noiseBuffer(audio);
    filter.type = 'highpass';
    filter.frequency.value = 7000;
    gain.gain.setValueAtTime(0.18, time);
    gain.gain.exponentialRampToValueAtTime(0.0001, time + 0.05);
    source.connect(filter).connect(gain).connect(bus);
    source.start(time);
    source.stop(time + 0.06);
};

/** Plays one 16th step of the current loop. */
const playStep = (audio: AudioContext, theme: Theme, bus: GainNode, step: number, time: number) => {
    const stepSeconds = 60 / theme.bpm / 4;
    const position = step % STEPS_PER_BAR;
    const [chordRoot, minor] = theme.chords[Math.floor(step / STEPS_PER_BAR) % theme.chords.length];
    const chord = [0, minor ? 3 : 4, 7, 12].map((interval) => theme.root + chordRoot + interval);
    if (position === 0) {
        chord.slice(0, 3).forEach((midi) => note(audio, bus, theme.padWave, midi, time, stepSeconds * STEPS_PER_BAR * 0.95, 0.05));
    }
    const bass = theme.bass[position];
    if (bass !== null) note(audio, bus, 'triangle', theme.root + chordRoot - 24 + bass, time, stepSeconds * 1.8, 0.32);
    const degree = theme.arpeggio[position];
    if (degree !== null) note(audio, bus, theme.arpWave, chord[degree] + 12, time, stepSeconds * 0.9, 0.07);
    if (theme.kick.includes(position)) kick(audio, bus, time);
    if (theme.hat.includes(position)) hat(audio, bus, time);
};

const schedule = () => {
    if (!context || !current || context.state !== 'running') return;
    const theme = THEMES[current.theme];
    const stepSeconds = 60 / theme.bpm / 4;
    if (current.nextTime < context.currentTime) current.nextTime = context.currentTime + 0.05;
    while (current.nextTime < context.currentTime + LOOKAHEAD_SECONDS) {
        playStep(context, theme, current.bus, current.step, current.nextTime);
        current.nextTime += stepSeconds;
        current.step += 1;
    }
};

const fadeOut = (bus: GainNode) => {
    if (!context) return;
    bus.gain.cancelScheduledValues(context.currentTime);
    bus.gain.setValueAtTime(bus.gain.value, context.currentTime);
    bus.gain.linearRampToValueAtTime(0, context.currentTime + 0.8);
    setTimeout(() => bus.disconnect(), 1000);
};

/** Starts (or switches to) a theme on the given audio context; null stops the music. */
export const playMusic = (audio: AudioContext | null, theme: MusicTheme | null, level = volume) => {
    volume = level;
    if (!audio) return;
    context = audio;
    if (!master) {
        master = audio.createGain();
        master.connect(audio.destination);
    }
    master.gain.setValueAtTime(volume, audio.currentTime);
    if (current?.theme === theme) return;
    if (current) fadeOut(current.bus);
    current = null;
    if (!theme) return;
    const bus = audio.createGain();
    bus.gain.setValueAtTime(0, audio.currentTime);
    bus.gain.linearRampToValueAtTime(1, audio.currentTime + 1.2);
    bus.connect(master);
    current = { theme, bus, step: 0, nextTime: audio.currentTime + 0.1 };
    if (!timer) timer = setInterval(schedule, 40);
};

export const stopMusic = () => {
    if (current) fadeOut(current.bus);
    current = null;
};

/** A short victory fanfare, played once over everything. */
export const playFanfare = (audio: AudioContext | null) => {
    if (!audio || audio.state !== 'running') return;
    const bus = audio.createGain();
    bus.gain.value = Math.max(volume * 2, 0.12);
    bus.connect(audio.destination);
    const start = audio.currentTime + 0.05;
    [
        [60, 0, 0.18],
        [64, 0.18, 0.18],
        [67, 0.36, 0.18],
        [72, 0.54, 0.5],
        [67, 1.1, 0.16],
        [72, 1.26, 0.9],
    ].forEach(([midi, offset, length]) => {
        note(audio, bus, 'square', midi, start + offset, length, 0.18);
        note(audio, bus, 'triangle', midi - 12, start + offset, length, 0.25);
    });
    [0, 0.54, 1.26].forEach((offset) => kick(audio, bus, start + offset));
};
