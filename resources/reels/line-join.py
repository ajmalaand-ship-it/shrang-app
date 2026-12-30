"""Compare 60 ms joins on decoded stereo audio. Never time stretch or move words."""
import json, sys, subprocess
from pathlib import Path
import numpy as np

RATE = 48000
FADE = 2880
def sample(t):
    return round(t * RATE)

def read(path):
    raw = subprocess.check_output(['/usr/bin/ffmpeg','-v','error','-nostdin','-i',path,
        '-vn','-ar',str(RATE),'-ac','2','-f','f32le','-'])
    return np.frombuffer(raw, '<f4').reshape(-1, 2)

def similarity(a,b):
    # Energy of the difference detects both phase and gain discontinuities.
    energy = float(np.sum(a*a)+np.sum(b*b))
    if energy < .0001:
        return 0.
    return 1. - float(np.sum((a-b)**2))/energy

def changes(a,b):
    # Scan stereo in quarter seconds once per returned take, with bounded scratch space.
    step=RATE//4
    scores=[]
    for i in range(0,min(len(a),len(b))-step+1,step):
        x,y=a[i:i+step],b[i:i+step]
        energy=float(np.sum(x*x)+np.sum(y*y))
        scores.append(1.-float(np.sum((x-y)**2))/max(.0001,energy))
    scores=np.asarray(scores)
    mask=scores<.945
    spans=[]
    for i,j in np.flatnonzero(np.diff(np.r_[False,mask,False])).reshape(-1,2):
        if j-i>=2 or scores[i]<.80:
            # A single matching bin between differences can straddle a
            # word onset. Treat that brief dip as part of the same change.
            if spans and i/4-spans[-1][1]==.25:
                spans[-1]=(spans[-1][0],j/4)
            else:
                spans.append((i/4,j/4))
    return spans

def edge(a,b,lo,hi,preferred,words=(),inner=False):
    choices=[]
    for x in range(max(0,sample(lo)),min(len(a),len(b),sample(hi))-FADE+1,96 if inner else 480):
        if any(x<end and start<x+FADE for start,end in words):
            continue
        left,right=a[x:x+FADE],b[x:x+FADE]
        score=similarity(left,right)
        if score >= (.93 if inner else .95) and min(similarity(l,r) for l,r in zip(np.split(left,3),np.split(right,3))) >= .90:
            choices.append((score-.02*abs(x/RATE-preferred),x))
    return max(choices)[1] if choices else None

def locate(a,b,row,spans):
    if abs(len(a)-len(b)) > sample(.12):
        return 'timing'
    l,r=row['bounds']
    if row.get('manual'):
        start,end=row['manual']
        if not l <= start < end <= r or end-start < .18:
            return 'timing'
        if not any(x<end and y>start for x,y in spans):
            return 'unchanged'
        i=edge(a,b,start,start+.06,start)
        j=edge(a,b,end-.06,end,end-.06)
    else:
        words=[(sample(x),sample(y)) for x,y in row['words']]
        start,end=row['sing']
        hits=[k for k,(x,y) in enumerate(spans) if x<end and start<y]
        if not hits:
            return 'unchanged'
        u,v=row['common']
        if row['uncertain'] or not any(spans[k][0]<v and u<spans[k][1] for k in hits):
            return 'place'
        first,last=hits[0],hits[-1]
        x,y=spans[first][0],spans[last][1]
        # Never cross a separate change or either recording's adjacent words.
        if first:
            l=max(l,spans[first-1][1])
        if last+1<len(spans):
            r=min(r,spans[last+1][0])
        i=edge(a,b,max(l,x-1.5),x,x-.15,words)
        j=edge(a,b,y,min(r,y+1.5),y+.09,words)
        # A broader rewrite may run into another line. Search the shared
        # word-free margin at finer resolution, still checking all three 20 ms slices.
        if i is None:
            i=edge(a,b,max(l,start-1.5),start,start-.15,words,True)
        if j is None:
            j=edge(a,b,end,min(r,end+1.5),end+.09,words,True)
    if i is None or j is None or j <= i+FADE:
        return 'join'
    return [i,j+FADE]

def apply(a,b,x,y):
    part=b[x:y].copy()
    ramp=np.linspace(0,1,FADE,dtype=np.float32)[:,None]
    part[:FADE]=a[x:x+FADE]*(1-ramp)+part[:FADE]*ramp
    part[-FADE:]=a[y-FADE:y]*ramp+part[-FADE:]*(1-ramp)
    return part

def main(spec):
    base=read(spec['base'])
    mix=base.copy()
    patches={}
    if spec.get('prior'):
        prior=np.fromfile(spec['prior'],dtype='<f4').reshape(-1,2)
        pos=0
        for key,(x,y) in spec['kept'].items():
            if not 0<=x<y<=len(base): raise ValueError('old range')
            patches[key]=(x,y,prior[pos:pos+y-x])
            pos+=y-x
        if pos != len(prior): raise ValueError('archive length')
    failed={}
    added={}
    for donor in spec['donors']:
        try:
            b=read(donor['path'])
        except (ValueError,subprocess.CalledProcessError):
            failed.update(dict.fromkeys(donor['rows'],'timing'))
            continue
        spans=changes(base,b)
        for key,row in donor['rows'].items():
            result=locate(base,b,row,spans)
            if isinstance(result,str):
                failed[key]=result
                continue
            x,y=result
            if any(x<j and i<y for k,(i,j,_) in patches.items() if k!=key):
                failed[key]='overlap'
                continue
            patches[key]=(x,y,apply(base,b,x,y))
            added[key]=[x/RATE,y/RATE]
        del b
    if spec.get("carry"):
        # No timing assumption on another Studio edit. Check the new bed against
        # both sides of each previously accepted interval before copying it.
        old=read(spec["carry"])
        for key,(x,y,part) in patches.items():
            if x<FADE or y+FADE>min(len(old),len(base)):
                return dict(carried=False)
            for i in [x-FADE,x,y-FADE,y]:
                if similarity(old[i:i+FADE],base[i:i+FADE]) < .95:
                    return dict(carried=False)
        added={k:[x/RATE,y/RATE] for k,(x,y,_) in patches.items()}
    if added:
        # Store only the accepted PCM intervals. Re-using MP3 previews would add a
        # lossy generation to every previously accepted correction.
        with open('lines.pcm','wb') as f:
            for x,y,part in patches.values():
                mix[x:y]=part
                f.write(part.tobytes())
        pos=0
        for x,y,_ in sorted(patches.values(),key=lambda p:p[0]):
            if x<pos or mix[pos:x].tobytes()!=base[pos:x].tobytes(): raise ValueError('outside')
            pos=y
        if mix[pos:].tobytes()!=base[pos:].tobytes(): raise ValueError('tail')
        subprocess.run(['/usr/bin/ffmpeg','-y','-v','error','-f','f32le','-ar',str(RATE),'-ac','2',
            '-i','-','-c:a','libmp3lame','-q:a','1','take.mp3'],input=memoryview(mix),check=True)
    return dict(carried=bool(spec.get('carry')),added=added,failed=failed,kept={k:[x,y] for k,(x,y,_) in patches.items()},outside_equal=bool(added))

if __name__=='__main__':
    print(json.dumps(main(json.load(sys.stdin))))
