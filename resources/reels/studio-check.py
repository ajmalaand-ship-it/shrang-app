"""Compare an edit with its exact parent in decoded stereo, without generating audio."""
from pathlib import Path
import json, runpy, sys
import numpy as np

audio = runpy.run_path(str(Path(__file__).with_name('line-join.py')))
read = audio['read']
rate = audio['RATE']
a, b = map(read, sys.argv[1:3])
action, start, end = sys.argv[3:]
delta = len(b) - len(a)
offset = delta if action == 'prepend' else 0
if action in ('lines', 'omitted', 'extend_ending', 'prepend'):
    if delta <= 0:
        raise ValueError('missing extension')
    b = b[offset:offset+len(a)]
    intervals = [(0, len(a))]
elif abs(delta) > rate * .12:
    raise ValueError('different timeline')
else:
    intervals = [(0, int(float(start)*rate)), (int(float(end)*rate), min(len(a), len(b)))]

def same(lo, hi):
    for i in range(lo, hi, rate//4):
        x = a[i:min(i+rate//4,hi)]
        y = b[i:min(i+rate//4,hi)]
        energy = float(np.sum(x*x)+np.sum(y*y))
        if len(x)!=len(y) or float(np.sum((x-y)**2)) > .03*max(.0001,energy):
            return False
    return True

print(json.dumps(dict(shift=offset/rate, preserved=all(same(*pair) for pair in intervals))))
