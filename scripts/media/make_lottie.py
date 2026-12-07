"""Draws the game's Lottie animations (impact, fireworks, sparkles, shatter) as JSON, frame by frame from code.

Usage: python make_lottie.py <output dir>
"""
import json
import math
import random
import sys
from pathlib import Path

FR = 60
W = H = 600
random.seed(11)

GOLD = [1, 0.85, 0.35, 1]
AMBER = [0.98, 0.65, 0.14, 1]
WHITE = [1, 1, 1, 1]
PINK = [0.96, 0.45, 0.71, 1]
VIOLET = [0.65, 0.55, 0.98, 1]
CYAN = [0.4, 0.9, 1, 1]
GLASS = [0.75, 0.93, 1, 1]


def ease_out():
    return {'i': {'x': [0.2], 'y': [1]}, 'o': {'x': [0.3], 'y': [0]}}


def ease_in_out():
    return {'i': {'x': [0.6], 'y': [1]}, 'o': {'x': [0.4], 'y': [0]}}


def anim(frames, curve=ease_out):
    """frames: list of (time, value); value is a list."""
    keys = []
    for index, (time, value) in enumerate(frames):
        key = {'t': time, 's': value if isinstance(value, list) else [value]}
        if index < len(frames) - 1:
            key.update(curve())
        keys.append(key)
    return {'a': 1, 'k': keys}


def static(value):
    return {'a': 0, 'k': value}


def transform():
    return {
        'ty': 'tr', 'p': static([0, 0]), 'a': static([0, 0]), 's': static([100, 100]), 'r': static(0),
        'o': static(100), 'sk': static(0), 'sa': static(0), 'nm': 'Transform',
    }


def fill(color):
    return {'ty': 'fl', 'c': static(color), 'o': static(100), 'r': 1, 'bm': 0, 'nm': 'Fill'}


def stroke(color, width):
    if isinstance(width, dict):
        w = width
    else:
        w = static(width)
    return {'ty': 'st', 'c': static(color), 'o': static(100), 'w': w, 'lc': 2, 'lj': 2, 'bm': 0, 'nm': 'Stroke'}


def group(*items):
    return {'ty': 'gr', 'it': [*items, transform()], 'nm': 'Group', 'np': len(items), 'bm': 0}


def ellipse(size):
    return {'ty': 'el', 'd': 1, 's': size if isinstance(size, dict) else static([size, size]), 'p': static([0, 0]), 'nm': 'Ellipse'}


def rect(w, h, r=0):
    return {'ty': 'rc', 'd': 1, 's': static([w, h]), 'p': static([0, 0]), 'r': static(r), 'nm': 'Rect'}


def star(points, outer, inner):
    return {
        'ty': 'sr', 'sy': 1, 'd': 1, 'pt': static(points), 'p': static([0, 0]), 'r': static(0),
        'ir': static(inner), 'is': static(0), 'or': static(outer), 'os': static(0), 'nm': 'Star',
    }


def path(points, closed=True):
    zeros = [[0, 0] for _ in points]
    return {'ty': 'sh', 'd': 1, 'ks': static({'i': zeros, 'o': zeros, 'v': points, 'c': closed}), 'nm': 'Path'}


def layer(index, shapes, position, scale=None, rotation=None, opacity=None, start=0, end=None, name='layer'):
    return {
        'ddd': 0, 'ind': index, 'ty': 4, 'nm': name, 'sr': 1,
        'ks': {
            'o': opacity or static(100),
            'r': rotation or static(0),
            'p': position if isinstance(position, dict) else static([*position, 0]),
            'a': static([0, 0, 0]),
            's': scale or static([100, 100, 100]),
        },
        'ao': 0, 'shapes': shapes, 'ip': start, 'op': end if end is not None else 10_000, 'st': 0, 'bm': 0,
    }


def document(name, frames, layers):
    for index, item in enumerate(layers, start=1):
        item['ind'] = index
        item['op'] = min(item['op'], frames)
    return {'v': '5.7.4', 'fr': FR, 'ip': 0, 'op': frames, 'w': W, 'h': H, 'nm': name, 'ddd': 0, 'assets': [], 'layers': layers}


# --- The animations ---------------------------------------------------------------------------------------------------


def impact():
    """A hit: a white flash, a gold star burst, rays and a shockwave ring, in 0.9 s."""
    frames = 54
    c = [W / 2, H / 2]
    layers = []
    layers.append(layer(0, [group(ellipse(160), fill(WHITE))], c,
                        scale=anim([(0, [20, 20, 100]), (8, [180, 180, 100])]),
                        opacity=anim([(0, 100), (12, 0)]), name='flash'))
    layers.append(layer(0, [group(star(12, 150, 52), fill(GOLD))], c,
                        scale=anim([(0, [10, 10, 100]), (10, [120, 120, 100]), (30, [150, 150, 100])]),
                        rotation=anim([(0, -20), (40, 25)]),
                        opacity=anim([(0, 100), (16, 100), (34, 0)]), name='burst'))
    layers.append(layer(0, [group(ellipse(100), stroke(AMBER, anim([(0, 26), (40, 1)])))], c,
                        scale=anim([(0, [20, 20, 100]), (40, [560, 560, 100])]),
                        opacity=anim([(0, 100), (40, 0)]), name='ring'))
    for k in range(14):
        angle = k / 14 * 2 * math.pi + random.uniform(-0.1, 0.1)
        far = random.uniform(220, 290)
        rays = group(rect(random.uniform(10, 18), random.uniform(70, 110), 6), fill(WHITE if k % 2 else GOLD))
        start = [c[0] + math.cos(angle) * 40, c[1] + math.sin(angle) * 40, 0]
        end = [c[0] + math.cos(angle) * far, c[1] + math.sin(angle) * far, 0]
        layers.append(layer(0, [rays], anim([(0, start), (30, end)]),
                            rotation=static(math.degrees(angle) + 90),
                            scale=anim([(0, [100, 30, 100]), (8, [100, 100, 100]), (30, [40, 10, 100])]),
                            opacity=anim([(0, 100), (22, 100), (30, 0)]), name=f'ray {k}'))
    return document('impact', frames, layers)


def fireworks():
    """Rockets bursting in turn into big glowing sparks with a flash and a ring, in 2.4 s; it loops well."""
    frames = 144
    layers = []
    bursts = [((170, 190), 0, GOLD), ((440, 160), 28, PINK), ((300, 290), 56, CYAN), ((130, 340), 84, VIOLET), ((470, 330), 100, GOLD)]
    for (x, y), at, color in bursts:
        # The rocket's trail.
        layers.append(layer(0, [group(rect(7, 46, 4), fill(WHITE))], anim([(at, [x, H + 20, 0]), (at + 16, [x, y + 24, 0])]),
                            opacity=anim([(at, 0), (at + 2, 100), (at + 16, 100), (at + 17, 0)]), start=at, end=at + 18, name='rocket'))
        # The flash and the ring of the burst.
        layers.append(layer(0, [group(ellipse(90), fill(WHITE))], [x, y],
                            scale=anim([(at + 16, [20, 20, 100]), (at + 22, [170, 170, 100])]),
                            opacity=anim([(at + 16, 100), (at + 26, 0)]), start=at + 16, end=at + 27, name='flash'))
        layers.append(layer(0, [group(ellipse(100), stroke(color, anim([(at + 16, 14), (at + 40, 1)])))], [x, y],
                            scale=anim([(at + 16, [20, 20, 100]), (at + 40, [300, 300, 100])]),
                            opacity=anim([(at + 16, 90), (at + 40, 0)]), start=at + 16, end=at + 41, name='ring'))
        sparks = 18
        for k in range(sparks):
            angle = k / sparks * 2 * math.pi + random.uniform(-0.08, 0.08)
            r = random.uniform(150, 190)
            mid = [x + math.cos(angle) * r * 0.8, y + math.sin(angle) * r * 0.8, 0]
            end = [x + math.cos(angle) * r, y + math.sin(angle) * r + 60, 0]
            spark_color = WHITE if k % 4 == 0 else color
            # A streak pointing outwards: it reads as a moving spark.
            streak = group(rect(random.uniform(26, 34), 9, 5), fill(spark_color))
            layers.append(layer(0, [streak],
                                anim([(at + 16, [x, y, 0]), (at + 32, mid), (at + 54, end)]),
                                rotation=static(math.degrees(angle)),
                                scale=anim([(at + 16, [160, 160, 100]), (at + 54, [40, 40, 100])]),
                                opacity=anim([(at + 16, 100), (at + 42, 100), (at + 54, 0)]),
                                start=at + 16, end=at + 55, name='spark'))
    return document('fireworks', frames, layers)


def sparkles():
    """Twinkling four-point stars around the centre, 1.6 s, made to loop."""
    frames = 96
    layers = []
    for k in range(16):
        angle = random.uniform(0, 2 * math.pi)
        r = random.uniform(80, 270)
        x, y = W / 2 + math.cos(angle) * r, H / 2 + math.sin(angle) * r
        at = random.randint(0, frames - 30)
        size = random.uniform(22, 46)
        color = [WHITE, GOLD, GOLD, AMBER][k % 4]
        layers.append(layer(0, [group(star(4, size, size * 0.28), fill(color))], [x, y],
                            scale=anim([(at, [0, 0, 100]), (at + 12, [100, 100, 100]), (at + 28, [0, 0, 100])], ease_in_out),
                            rotation=anim([(at, 0), (at + 28, 90)], ease_in_out),
                            start=at, end=at + 29, name='twinkle'))
    return document('sparkles', frames, layers)


def shatter():
    """A shield breaks: its glass shards fly out, spin, fall and fade, in 1.2 s."""
    frames = 72
    c = [W / 2, H / 2]
    layers = []
    layers.append(layer(0, [group(ellipse(220), stroke(GLASS, 10))], c,
                        scale=anim([(0, [100, 100, 100]), (6, [112, 112, 100])]),
                        opacity=anim([(0, 100), (6, 0)]), name='shield'))
    layers.append(layer(0, [group(ellipse(140), fill(WHITE))], c,
                        scale=anim([(0, [40, 40, 100]), (8, [190, 190, 100])]),
                        opacity=anim([(0, 80), (12, 0)]), name='flash'))
    for k in range(26):
        angle = k / 26 * 2 * math.pi + random.uniform(-0.15, 0.15)
        size = random.uniform(18, 42)
        shard = [[0, -size], [size * random.uniform(0.4, 0.8), size * 0.3], [-size * random.uniform(0.3, 0.7), size * random.uniform(0.2, 0.6)]]
        start = [c[0] + math.cos(angle) * 100, c[1] + math.sin(angle) * 100, 0]
        dist = random.uniform(150, 260)
        mid = [c[0] + math.cos(angle) * dist, c[1] + math.sin(angle) * dist - 20, 0]
        end = [mid[0] + math.cos(angle) * 30, mid[1] + random.uniform(120, 200), 0]
        color = WHITE if k % 3 == 0 else GLASS
        layers.append(layer(0, [group(path(shard), fill(color), stroke(WHITE, 2))],
                            anim([(0, start), (24, mid), (frames, end)]),
                            rotation=anim([(0, random.uniform(0, 360)), (frames, random.uniform(-540, 540))], ease_in_out),
                            opacity=anim([(0, 100), (46, 100), (frames, 0)]), name=f'shard {k}'))
    return document('shatter', frames, layers)


def rounded(value):
    if isinstance(value, float):
        return round(value, 2) if abs(value) < 2 else round(value, 1)
    if isinstance(value, list):
        return [rounded(item) for item in value]
    if isinstance(value, dict):
        return {key: rounded(item) for key, item in value.items()}
    return value


ANIMATIONS = {'impact': impact, 'fireworks': fireworks, 'sparkles': sparkles, 'shatter': shatter}

if __name__ == '__main__':
    out = Path(sys.argv[1])
    out.mkdir(parents=True, exist_ok=True)
    for name, make in ANIMATIONS.items():
        data = json.dumps(rounded(make()), separators=(',', ':'))
        (out / f'{name}.json').write_text(data, encoding='utf-8')
        print(f'{name:10s} {len(data) / 1024:5.1f} KB')
