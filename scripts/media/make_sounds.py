"""Synthesises the game's sound effects and writes them as small mono MP3 files.

Every sound is made from scratch (oscillators, filtered noise, a small reverb), so there is no licence to worry about.
Usage: python make_sounds.py <output dir>
"""
import math
import sys
from pathlib import Path

import lameenc
import numpy as np

SR = 44100
rng = np.random.default_rng(7)


def t(seconds):
    return np.arange(int(SR * seconds)) / SR


def env(length, attack, decay):
    """Exponential decay with a short linear attack, `decay` = time to fall by 60 dB."""
    x = t(length)
    e = np.exp(-6.9 * x / decay)
    a = int(SR * attack)
    if a:
        e[:a] *= np.linspace(0, 1, a)
    return e


def place(out, sound, at):
    start = int(SR * at)
    end = min(len(out), start + len(sound))
    out[start:end] += sound[: end - start]


def biquad(x, kind, freq, q=0.7):
    """A biquad filter; `freq` may be an array (one value per sample) for sweeps."""
    freq = np.broadcast_to(np.asarray(freq, dtype=float), x.shape)
    y = np.zeros_like(x)
    x1 = x2 = y1 = y2 = 0.0
    for n in range(len(x)):
        w = 2 * math.pi * min(freq[n], SR * 0.45) / SR
        alpha = math.sin(w) / (2 * q)
        c = math.cos(w)
        if kind == 'lp':
            b0, b1, b2 = (1 - c) / 2, 1 - c, (1 - c) / 2
        elif kind == 'hp':
            b0, b1, b2 = (1 + c) / 2, -(1 + c), (1 + c) / 2
        else:  # band-pass, constant peak gain
            b0, b1, b2 = alpha, 0.0, -alpha
        a0, a1, a2 = 1 + alpha, -2 * c, 1 - alpha
        v = (b0 * x[n] + b1 * x1 + b2 * x2 - a1 * y1 - a2 * y2) / a0
        x2, x1, y2, y1 = x1, x[n], y1, v
        y[n] = v
    return y


def onepole_lp(x, freq):
    a = math.exp(-2 * math.pi * freq / SR)
    y = np.zeros_like(x)
    acc = 0.0
    for n in range(len(x)):
        acc = (1 - a) * x[n] + a * acc
        y[n] = acc
    return y


def reverb(x, mix=0.25, size=1.0, tail=1.6):
    """A small Schroeder reverb: four combs in parallel, two all-passes in series."""
    out = np.concatenate([x, np.zeros(int(SR * tail))])
    wet = np.zeros_like(out)
    for delay_ms, gain in ((29.7, 0.80), (37.1, 0.78), (41.1, 0.76), (43.7, 0.74)):
        d = int(SR * delay_ms / 1000 * size)
        buf = out.copy()
        for n in range(d, len(buf)):
            buf[n] += gain * buf[n - d]
        wet += buf
    wet /= 4
    for delay_ms, gain in ((5.0, 0.7), (1.7, 0.7)):
        d = int(SR * delay_ms / 1000)
        y = np.zeros_like(wet)
        for n in range(len(wet)):
            xd = wet[n - d] if n >= d else 0.0
            yd = y[n - d] if n >= d else 0.0
            y[n] = -gain * wet[n] + xd + gain * yd
        wet = y
    wet = onepole_lp(wet, 6000)
    return (1 - mix) * out + mix * wet


def saw(freq, length, harmonics=18):
    x = t(length)
    y = np.zeros_like(x)
    for k in range(1, harmonics + 1):
        if freq * k > SR * 0.45:
            break
        y += np.sin(2 * math.pi * freq * k * x) / k
    return y


def noise(length):
    return rng.uniform(-1, 1, int(SR * length))


# --- The sounds ---------------------------------------------------------------------------------------------------


def gong():
    length = 4.0
    x = t(length)
    y = np.zeros_like(x)
    f0 = 98
    for ratio, level, decay in ((1, 1, 3.8), (1.52, 0.7, 3.2), (2.0, 0.5, 2.6), (2.49, 0.45, 2.2), (2.97, 0.3, 1.8), (3.6, 0.25, 1.4), (4.33, 0.18, 1.0), (5.4, 0.12, 0.7)):
        bloom = 1 + 0.012 * (1 - np.exp(-x * 3))
        y += level * np.sin(2 * math.pi * f0 * ratio * bloom * x + rng.uniform(0, 6)) * np.exp(-6.9 * x / decay)
    # The swell of a gong: the high partials grow a little after the hit.
    y *= 1 + 0.4 * np.sin(math.pi * np.clip(x / 0.6, 0, 1))
    strike = biquad(noise(0.12), 'bp', 900, 0.8) * env(0.12, 0.001, 0.1) * 0.8
    place(y, strike, 0)
    y *= np.minimum(1, x / 0.004)
    return reverb(y, 0.3, 1.2, 1.5)


def boom():
    length = 1.6
    x = t(length)
    freq = 40 + 110 * np.exp(-x * 7)
    phase = 2 * math.pi * np.cumsum(freq) / SR
    y = np.sin(phase) * np.exp(-6.9 * x / 1.3)
    rumble = onepole_lp(noise(length), 300) * 3 * np.exp(-6.9 * x / 0.9)
    crack = biquad(noise(0.08), 'hp', 2000) * env(0.08, 0.0005, 0.06) * 0.6
    y = y + rumble
    place(y, crack, 0)
    y = np.tanh(1.8 * y)
    return reverb(y, 0.18, 1.4, 0.8)


def crowd():
    length = 3.4
    x = t(length)
    y = np.zeros_like(x)
    # Claps: short band-passed noise bursts, denser in the middle.
    clap_cache = [biquad(noise(0.05), 'bp', rng.uniform(900, 2200), 1.2) * env(0.05, 0.0008, rng.uniform(0.02, 0.04)) for _ in range(40)]
    density = lambda s: 60 * min(1, s / 0.5) * (1 if s < 2.4 else max(0, 1 - (s - 2.4) / 1.0))
    s = 0.0
    while s < length - 0.06:
        d = density(s)
        if d > 0.5:
            place(y, clap_cache[rng.integers(0, len(clap_cache))] * rng.uniform(0.25, 0.7), s)
        s += rng.exponential(1 / max(d, 1))
    # The crowd's cheer under the claps.
    roar = biquad(noise(length), 'bp', 700, 0.5) * 0.9
    roar_env = np.minimum(1, x / 0.6) * np.clip(1 - (x - 2.2) / 1.2, 0, 1)
    voices = np.zeros_like(x)
    for _ in range(14):
        f = rng.uniform(220, 520)
        vib = 1 + 0.03 * np.sin(2 * math.pi * rng.uniform(4, 7) * x)
        voices += np.sin(2 * math.pi * np.cumsum(f * vib) / SR) * 0.05
    y += (roar + biquad(voices, 'lp', 1800)) * roar_env * 0.5
    return reverb(y, 0.22, 1.5, 1.0)


def bell(freq, length, decay, level=1.0):
    x = t(length)
    y = np.zeros_like(x)
    for ratio, gain, d in ((1, 1, 1), (2.0, 0.5, 0.7), (2.76, 0.35, 0.5), (5.4, 0.2, 0.3), (8.93, 0.1, 0.2)):
        y += gain * np.sin(2 * math.pi * freq * ratio * x) * np.exp(-6.9 * x / (decay * d))
    return y * level * np.minimum(1, x / 0.002)


def cash():
    length = 1.5
    y = np.zeros(int(SR * length))
    # The drawer: a mechanical clack, then a slide.
    place(y, biquad(noise(0.04), 'bp', 2500, 2) * env(0.04, 0.0005, 0.03) * 1.2, 0)
    place(y, biquad(noise(0.18), 'bp', 600, 1) * env(0.18, 0.02, 0.15) * 0.5, 0.06)
    # The bell: "ka-ching".
    place(y, bell(2093, 1.2, 1.0, 0.45), 0.12)
    place(y, bell(2637, 1.2, 1.1, 0.4), 0.135)
    # A few coins.
    for k in range(5):
        place(y, bell(rng.uniform(3500, 5200), 0.25, 0.18, 0.12), 0.25 + k * 0.06 + rng.uniform(0, 0.03))
    return reverb(y, 0.2, 0.8, 0.8)


def coins():
    length = 1.0
    y = np.zeros(int(SR * length))
    for k in range(8):
        place(y, bell(rng.uniform(3000, 5500), 0.35, 0.22, rng.uniform(0.12, 0.25)), k * 0.055 + rng.uniform(0, 0.025))
    return reverb(y, 0.18, 0.8, 0.6)


def brass(freq, length, level=1.0, vibrato=False):
    x = t(length)
    f = freq * (1 + (0.006 * np.sin(2 * math.pi * 5.5 * x) * np.clip((x - 0.3) / 0.4, 0, 1) if vibrato else 0))
    y = np.zeros_like(x)
    phase = 2 * math.pi * np.cumsum(f) / SR
    for k in range(1, 16):
        if freq * k > SR * 0.4:
            break
        y += np.sin(k * phase) / k
    # The brass "blat": the filter opens at the attack.
    cutoff = 600 + 3200 * (1 - np.exp(-x * 18)) * (0.75 + 0.25 * np.exp(-x * 3))
    y = biquad(y, 'lp', cutoff, 0.9)
    amp = np.minimum(1, x / 0.03) * np.clip((length - x) / 0.12, 0, 1)
    return y * amp * level


def timpani(freq, level=1.0):
    length = 1.2
    x = t(length)
    y = np.sin(2 * math.pi * freq * x) * np.exp(-6.9 * x / 1.0) + 0.4 * np.sin(2 * math.pi * freq * 1.5 * x) * np.exp(-6.9 * x / 0.5)
    y += biquad(noise(length), 'lp', 400) * np.exp(-6.9 * x / 0.15) * 0.8
    return y * level


def fanfare():
    length = 4.8
    y = np.zeros(int(SR * length))
    g4, c5, e5, g5, c6 = 392.0, 523.25, 659.25, 783.99, 1046.5
    beat = 0.16
    for k, f in enumerate((g4, g4, g4)):
        place(y, brass(f, beat * 0.9, 0.5) + brass(f / 2, beat * 0.9, 0.25), k * beat)
    place(y, brass(c5, 0.5, 0.55) + brass(e5, 0.5, 0.35), 3 * beat)
    place(y, brass(e5, 0.22, 0.5), 3 * beat + 0.5)
    place(y, brass(g5, 0.22, 0.5), 3 * beat + 0.74)
    start = 3 * beat + 1.0
    for f, level in ((c5, 0.4), (e5, 0.35), (g5, 0.35), (c6, 0.4), (c5 / 2, 0.3)):
        place(y, brass(f, 2.8, level, vibrato=True), start)
    for k, at in enumerate((0, 3 * beat, start, start + 0.12)):
        place(y, timpani(98 if k % 2 == 0 else 73.4, 0.9), at)
    # A cymbal on the last chord.
    cym = biquad(noise(2.5), 'hp', 5000) * env(2.5, 0.005, 2.2) * 0.35
    place(y, cym, start)
    y = np.tanh(y * 0.9)
    return reverb(y, 0.28, 1.3, 1.6)


def shatter():
    length = 1.6
    y = np.zeros(int(SR * length))
    place(y, biquad(noise(0.25), 'hp', 3000) * env(0.25, 0.0005, 0.2) * 0.9, 0)
    place(y, boom()[: int(SR * 0.4)] * 0.25, 0)
    for _ in range(45):
        at = rng.exponential(0.18)
        if at > length - 0.3:
            continue
        place(y, bell(rng.uniform(2500, 7500), 0.3, rng.uniform(0.05, 0.2), rng.uniform(0.04, 0.12)), at)
    return reverb(y, 0.25, 1.0, 0.9)


def swoosh():
    length = 0.9
    x = t(length)
    freq = 300 * (14 ** (x / length))
    y = biquad(noise(length), 'bp', freq, 1.4)
    amp = np.sin(math.pi * np.clip(x / length, 0, 1)) ** 1.5
    return reverb(y * amp * 1.6, 0.15, 0.8, 0.5)


def snare(level=1.0):
    length = 0.25
    x = t(length)
    body = np.sin(2 * math.pi * 190 * x) * np.exp(-6.9 * x / 0.08)
    wires = biquad(noise(length), 'bp', 4000, 0.6) * np.exp(-6.9 * x / 0.16)
    return (0.5 * body + wires) * level


def drumroll():
    length = 2.8
    y = np.zeros(int(SR * length))
    s = 0.0
    while s < 2.1:
        level = 0.25 + 0.6 * (s / 2.1) ** 1.5
        place(y, snare(level * rng.uniform(0.8, 1.0)), s)
        s += 0.045 + rng.uniform(-0.004, 0.004)
    # The final hit: snare, bass drum and cymbal.
    place(y, snare(1.2), 2.15)
    place(y, timpani(60, 1.0), 2.15)
    place(y, biquad(noise(0.65), 'hp', 4500) * env(0.65, 0.003, 0.6) * 0.5, 2.15)
    return reverb(y, 0.2, 1.0, 0.8)


def firework():
    length = 2.6
    y = np.zeros(int(SR * length))
    x = t(0.6)
    whistle = np.sin(2 * math.pi * np.cumsum(900 + 1800 * x / 0.6) / SR) * np.minimum(1, x / 0.1) * 0.15
    place(y, whistle, 0)
    place(y, boom()[: int(SR * 1.2)] * 0.8, 0.6)
    for _ in range(90):
        at = 0.75 + rng.exponential(0.35)
        if at > length - 0.05:
            continue
        place(y, biquad(noise(0.012), 'hp', 3000) * env(0.012, 0.0002, 0.01) * rng.uniform(0.1, 0.35), at)
    return reverb(y, 0.3, 1.4, 1.2)


SOUNDS = {
    'gong': gong,
    'boom': boom,
    'crowd': crowd,
    'cash': cash,
    'coins': coins,
    'fanfare': fanfare,
    'shatter': shatter,
    'swoosh': swoosh,
    'drumroll': drumroll,
    'firework': firework,
}


def write_mp3(path, samples):
    samples = samples - np.mean(samples)
    peak = np.max(np.abs(samples)) or 1
    samples = samples / peak * 0.89
    # Short fade at the very end, no click.
    fade = min(len(samples), int(SR * 0.05))
    samples[-fade:] *= np.linspace(1, 0, fade)
    # Trim the silent tail of the reverb.
    loud = np.where(np.abs(samples) > 0.002)[0]
    if len(loud):
        samples = samples[: loud[-1] + int(SR * 0.05)]
    pcm = (samples * 32767).astype('<i2').tobytes()
    encoder = lameenc.Encoder()
    encoder.set_bit_rate(64)
    encoder.set_in_sample_rate(SR)
    encoder.set_channels(1)
    encoder.set_quality(2)
    data = encoder.encode(pcm) + encoder.flush()
    path.write_bytes(data)
    return len(samples) / SR, len(data)


if __name__ == '__main__':
    out = Path(sys.argv[1])
    out.mkdir(parents=True, exist_ok=True)
    only = set(sys.argv[2:])
    for name, make in SOUNDS.items():
        if only and name not in only:
            continue
        seconds, size = write_mp3(out / f'{name}.mp3', make())
        print(f'{name:9s} {seconds:4.1f}s {size / 1024:5.1f} KB')
