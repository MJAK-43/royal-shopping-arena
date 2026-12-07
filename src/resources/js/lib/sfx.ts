/**
 * Short sound effects for the animations, generated in the browser: a clock tick, a whoosh between phases, a
 * drum roll before a reveal, coins, a hit, a shield, a pop. No audio file.
 */
export type Sfx =
    | 'tick'
    | 'whoosh'
    | 'drumroll'
    | 'reveal'
    | 'coins'
    | 'hit'
    | 'shield'
    | 'pop'
    | 'flip'
    | 'fall'
    // Recorded sounds (public/sounds), with a synthesised fallback below.
    | 'gong'
    | 'boom'
    | 'crowd'
    | 'cash'
    | 'shatter'
    | 'firework';

let noise: AudioBuffer | null = null;
const noiseBuffer = (audio: AudioContext) => {
    if (noise && noise.sampleRate === audio.sampleRate) return noise;
    noise = audio.createBuffer(1, audio.sampleRate, audio.sampleRate);
    const data = noise.getChannelData(0);
    for (let index = 0; index < data.length; index++) data[index] = Math.random() * 2 - 1;
    return noise;
};

const tone = (
    audio: AudioContext,
    out: AudioNode,
    frequency: number,
    at: number,
    length: number,
    level: number,
    wave: OscillatorType = 'sine',
    slideTo?: number,
) => {
    const oscillator = audio.createOscillator();
    const gain = audio.createGain();
    oscillator.type = wave;
    oscillator.frequency.setValueAtTime(frequency, at);
    if (slideTo) oscillator.frequency.exponentialRampToValueAtTime(slideTo, at + length);
    gain.gain.setValueAtTime(0.0001, at);
    gain.gain.exponentialRampToValueAtTime(level, at + 0.008);
    gain.gain.exponentialRampToValueAtTime(0.0001, at + length);
    oscillator.connect(gain).connect(out);
    oscillator.start(at);
    oscillator.stop(at + length + 0.05);
};

const hiss = (audio: AudioContext, out: AudioNode, at: number, length: number, level: number, type: BiquadFilterType, from: number, to = from) => {
    const source = audio.createBufferSource();
    const filter = audio.createBiquadFilter();
    const gain = audio.createGain();
    source.buffer = noiseBuffer(audio);
    filter.type = type;
    filter.frequency.setValueAtTime(from, at);
    filter.frequency.exponentialRampToValueAtTime(to, at + length);
    gain.gain.setValueAtTime(0.0001, at);
    gain.gain.exponentialRampToValueAtTime(level, at + length * 0.3);
    gain.gain.exponentialRampToValueAtTime(0.0001, at + length);
    source.connect(filter).connect(gain).connect(out);
    source.start(at);
    source.stop(at + length + 0.02);
};

/** Plays an effect; the level follows the device (lower on the players' phones). */
export const playSfx = (audio: AudioContext, name: Sfx, level = 1) => {
    const out = audio.createGain();
    out.gain.value = level;
    out.connect(audio.destination);
    const now = audio.currentTime + 0.01;
    switch (name) {
        case 'tick':
            tone(audio, out, 1800, now, 0.05, 0.12, 'square');
            break;
        case 'whoosh':
            hiss(audio, out, now, 0.55, 0.25, 'bandpass', 400, 3200);
            break;
        case 'drumroll':
            for (let index = 0; index < 22; index++) hiss(audio, out, now + index * 0.07, 0.08, 0.12 + index * 0.008, 'bandpass', 900);
            break;
        case 'reveal':
            [523, 659, 784, 1046].forEach((frequency, index) => tone(audio, out, frequency, now + index * 0.07, 0.5, 0.12, 'triangle'));
            hiss(audio, out, now, 0.4, 0.1, 'highpass', 6000);
            break;
        case 'coins':
            for (let index = 0; index < 5; index++) tone(audio, out, 2000 + Math.random() * 1200, now + index * 0.08, 0.12, 0.08, 'square');
            break;
        case 'hit':
            tone(audio, out, 180, now, 0.25, 0.4, 'sine', 50);
            hiss(audio, out, now, 0.15, 0.3, 'lowpass', 1200, 300);
            break;
        case 'shield':
            tone(audio, out, 880, now, 0.5, 0.12, 'sine', 1320);
            tone(audio, out, 1320, now + 0.08, 0.6, 0.08, 'triangle');
            break;
        case 'pop':
            tone(audio, out, 600, now, 0.12, 0.2, 'sine', 1200);
            break;
        case 'flip':
            hiss(audio, out, now, 0.18, 0.18, 'bandpass', 2500, 900);
            tone(audio, out, 700, now + 0.12, 0.1, 0.1, 'triangle');
            break;
        case 'fall':
            tone(audio, out, 700, now, 0.7, 0.15, 'triangle', 120);
            break;
        // Fallbacks of the recorded sounds, while their file loads.
        case 'gong':
            [98, 149, 196, 244].forEach((frequency, index) => tone(audio, out, frequency, now, 2.2 - index * 0.4, 0.18 - index * 0.03));
            break;
        case 'boom':
            tone(audio, out, 150, now, 0.9, 0.5, 'sine', 40);
            hiss(audio, out, now, 0.5, 0.35, 'lowpass', 600, 120);
            break;
        case 'crowd':
            for (let index = 0; index < 30; index++) hiss(audio, out, now + Math.random() * 1.6, 0.05, 0.1, 'bandpass', 1200 + Math.random() * 900);
            break;
        case 'cash':
            hiss(audio, out, now, 0.05, 0.2, 'bandpass', 2500);
            tone(audio, out, 2093, now + 0.1, 0.8, 0.12, 'sine');
            tone(audio, out, 2637, now + 0.12, 0.8, 0.1, 'sine');
            break;
        case 'shatter':
            hiss(audio, out, now, 0.3, 0.3, 'highpass', 3000);
            for (let index = 0; index < 8; index++) tone(audio, out, 2500 + Math.random() * 4000, now + Math.random() * 0.4, 0.2, 0.05, 'sine');
            break;
        case 'firework':
            tone(audio, out, 900, now, 0.5, 0.06, 'sine', 2600);
            hiss(audio, out, now + 0.5, 0.6, 0.35, 'lowpass', 900, 200);
            break;
    }
    setTimeout(() => out.disconnect(), 3000);
};
