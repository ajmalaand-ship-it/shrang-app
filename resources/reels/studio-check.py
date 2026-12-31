"""Compare an edit with its exact parent in decoded stereo, without generating audio."""
from pathlib import Path
import json, runpy, sys
import numpy as np

audio = runpy.run_path(str(Path(__file__).with_name('line-join.py')))
read = audio['read']
rate = audio['RATE']
a, b = map(read, sys.argv[1:3])
action, start, end = sys.argv[3:6]
mode = sys.argv[6] if len(sys.argv)>6 else ""
old, new = len(a)/rate, len(b)/rate
delta = len(b) - len(a)
offset = delta if action == 'prepend' else 0
extension = action in ('lines','omitted','extend_ending','prepend')
part = action in ('passage','beginning','ending','break','chorus')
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
detail = {}
if part and problem is None:
    lo = max(0, round(float(start)*rate))
    hi = len(a) if action == 'ending' else min(len(a), round(float(end)*rate))
    def power(x):
        return max(1.e-12, float(np.mean(x*x))) if x.size else 1.e-12
    db = 10*np.log10(power(b[lo:hi])/power(a[lo:hi]))
    spans = audio['changes'](a,b)
    inside = sum(max(0,min(hi/rate,y)-max(lo/rate,x)) for x,y in spans)
    outside = sum(y-x for x,y in spans)-inside
    detail.update(level_db=round(float(db),3), changed=round(inside,3), spill=round(outside,3))
    if not same_timing or hi <= lo or outside > .8*max(.25,old-(hi-lo)/rate):
        problem = 'whole_change'
    elif not preserved:
        # Both crossfades stay inside the requested section. Never move a neighbour.
        edge, fade = audio['edge'], audio['FADE']
        x = 0 if lo == 0 else edge(a,b,lo/rate,min(hi/rate,lo/rate+1),lo/rate)
        z = min(len(a),len(b)) if hi == len(a) else edge(a,b,max(lo/rate,hi/rate-1),hi/rate,hi/rate)
        y = None if z is None else z if hi == len(a) else z+fade
        if x is None or y is None or y-x < 2*fade or inside == 0:
            problem = 'unsafe_part'
        else:
            import subprocess
            mixed = a.copy()
            piece = audio['apply'](a,b,x,y)
            if x == 0:
                piece[:fade] = b[:fade]
            if hi == len(a):
                piece[-fade:] = b[y-fade:y]
            mixed[x:y] = piece
            if not np.array_equal(mixed[:lo],a[:lo]) or not np.array_equal(mixed[hi:],a[hi:]):
                raise ValueError('outside section')
            target = sys.argv[2]+'.part.mp3'
            subprocess.run(['/usr/bin/ffmpeg','-v','error','-nostdin','-f','f32le','-ar',str(rate),
                            '-ac','2','-i','pipe:0','-codec:a','libmp3lame','-q:a','0',target],
                           input=mixed.tobytes(),check=True)
            detail['join']=[x/rate,y/rate]
            preserved=True
    if not problem:
        detail['small'] = bool(inside == 0 or (mode=='strong' and db<1) or (mode=='soft' and db>-1))
print(json.dumps(dict(shift=offset/rate, preserved=preserved, same_timing=same_timing,
                      original=old, returned=new, peak=peak if np.isfinite(peak) else None, problem=problem, **detail)))
