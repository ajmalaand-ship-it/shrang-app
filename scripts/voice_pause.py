import numpy as np
import subprocess

def shorten(track, rate):
    frame = rate // 50
    blocks = track[:, :track.shape[1]//frame*frame].reshape(2,-1,frame)
    quiet = np.max(np.abs(blocks),axis=(0,2)) < .0015
    # Keep 0.9 seconds ahead of sustained singing, including any breath.
    rms = np.sqrt(np.mean(blocks**2,axis=(0,2)))
    onset = np.flatnonzero(rms >= .006)
    if onset.size and onset[0] > 45:
        quiet[:onset[0]-45] = rms[:onset[0]-45] < .001
        quiet[onset[0]-45:onset[0]] = False
    edges = np.flatnonzero(np.diff(np.r_[False,quiet,False])).reshape(-1,2)
    start = 0
    pieces, cuts = [], []
    for a,b in edges:
        if a == 0 and onset.size and onset[0] > 45:
            left,right = 0,min(b,int(onset[0])-45)
        elif b-a > 200:
            left,right = a+50,b-50
        else:
            continue
        x,y = left*frame,right*frame
        fade = np.linspace(0,1,frame*2)
        if x:
            track[:,x-len(fade):x] *= fade[::-1]
        track[:,y:y+len(fade)] *= fade
        pieces.append(track[:,start:x])
        start = y
        cuts.append([a/50,b/50,left/50,right/50])
    return np.concatenate([*pieces,track[:,start:]],axis=1),cuts

def encode(track,path):
    subprocess.run(['ffmpeg','-nostdin','-v','error','-y','-f','f32le','-ar','44100','-ac','2','-i','pipe:0','-b:a','192k',path],
                   input=track.T.astype('<f4').tobytes(),check=True)
