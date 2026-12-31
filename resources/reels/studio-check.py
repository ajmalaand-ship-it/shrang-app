"""Compare an edit with its exact parent in decoded stereo, without generating audio."""
from pathlib import Path
import json, runpy, sys
import numpy as np

audio = runpy.run_path(str(Path(__file__).with_name('line-join.py')))
read = audio['read']
rate = audio['RATE']
a, b = map(read, sys.argv[1:3])
action, start, end = sys.argv[3:]
old, new = len(a)/rate, len(b)/rate
delta = len(b) - len(a)
offset = delta if action == 'prepend' else 0
extension = action in ('lines','omitted','extend_ending','prepend')
part = action in ('beginning','ending','break','chorus')
peak = float(np.max(np.abs(b))) if len(b) else 0
problem = None
if not np.isfinite(peak) or not len(b):
    problem = 'broken'
elif peak <= 0.00001:
    problem = 'silent'
elif new > 307.1 or new < old*.8 or (extension and delta <= 0) or (not extension and new > old*1.2):
    problem = 'length'
intervals = []
if extension and delta > 0:
    b = b[offset:offset+len(a)]
    intervals = [(0, len(a))]
elif part:
    intervals = [(0, int(float(start)*rate)), (int(float(end)*rate), min(len(a), len(b)))]

def same(lo, hi):
    for i in range(lo, hi, rate//4):
        x = a[i:min(i+rate//4,hi)]
        y = b[i:min(i+rate//4,hi)]
        energy = float(np.sum(x*x)+np.sum(y*y))
        if len(x)!=len(y) or float(np.sum((x-y)**2)) > .03*max(.0001,energy):
            return False
    return True

same_timing = abs(delta) <= rate*.12
preserved = (not part or same_timing) and all(same(*pair) for pair in intervals)
print(json.dumps(dict(shift=offset/rate, preserved=preserved, same_timing=same_timing,
                      original=old, returned=new, peak=peak if np.isfinite(peak) else None, problem=problem)))
