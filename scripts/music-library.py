"""Offline, CPU-only separation. Audio has already passed the server decoder."""
import fractions
import hashlib
import json
import subprocess
import sys
from pathlib import Path

import numpy as np
import torch
from demucs.apply import apply_model
from demucs.htdemucs import HTDemucs
from demucs.pretrained import get_model

torch.set_num_threads(1)
torch.set_num_interop_threads(1)
repo = Path(sys.prefix) / 'models'
checkpoint = repo / '955717e8-8726e21a.th'
if hashlib.sha256(checkpoint.read_bytes()).hexdigest() != '8726e21a993978c7ba086d3872e7608d7d5bfca646ca4aca459ffda844faa8b4':
    raise ValueError('Unexpected checkpoint')
with torch.serialization.safe_globals([HTDemucs, np.core.multiarray.scalar, np.dtype,
        type(np.dtype(np.float64)), type(np.dtype(np.float32)), fractions.Fraction]):
    model = get_model('955717e8', repo=repo).eval()

rate = 44100
source, destination, mode = sys.argv[1:4]
ghazal = sys.argv[4:] == ["ghazal"]
raw = subprocess.check_output(['ffmpeg','-nostdin','-v','error','-threads','1',
    '-protocol_whitelist','file,pipe','-f',Path(source).suffix[1:],'-i',source,
    '-t','600','-map','0:a:0','-ac','2','-ar',str(rate),'-f','f32le','-'])
audio = torch.from_numpy(np.frombuffer(raw, dtype='<f4').copy()).view(-1,2).T
del raw

@torch.inference_mode()
def separate(track, assess=False):
    mono = track.mean(0)
    std = mono.std().clamp_min(1e-7)
    stems = apply_model(model, ((track - mono.mean()) / std)[None],
                        shifts=0, overlap=0.25, num_workers=0)[0]
    if assess:
        # Demucs order: drums, bass, other, vocals.
        return stems[3]*std, stems[0]*std, stems[2]*std
    return stems[-1] * std, stems[:-1].sum(0) * std + mono.mean()

if mode == 'voice':
    from voice_pause import encode, shorten
    voice, backing = separate(audio)
    if voice.square().mean() < 1e-8:
        raise ValueError('No singing detected')
    clean = backing.square().mean() < audio.square().mean()*0.0001
    output, cuts = shorten((audio if clean else voice).numpy(), rate)
    if clean and not cuts:
        import shutil
        shutil.copyfile(source, destination)
    else:
        encode(output, destination)
    print(json.dumps({'skipped': bool(clean), 'cuts': cuts}))
    sys.exit()
if mode == 'separate':
    _, audio = separate(audio)
    del _
# Estimate residual vocals on the actual output, including pre-separated uploads.
if ghazal:
    voice, drums, melody = separate(audio, assess=True)
else:
    voice, other = separate(audio)
    del other
def rms(samples):
    return samples[:,:samples.shape[1]//rate*rate].reshape(2,-1,rate).square().mean((0,2)).sqrt()
def steady_beat(pulse):
    if min(np.max(block) for block in np.array_split(pulse, 30)) < .06 * max(np.max(pulse), 1e-8):
        return False
    # Check each part separately so a strong ending cannot mask a free intro.
    for part in np.array_split(pulse, 3):
        attacks = np.maximum(np.diff(part), 0)
        attacks -= attacks.mean()
        corr = np.correlate(attacks, attacks, mode='full')[len(attacks)-1:]
        if corr[35:151].max() < .12 * max(corr[0], 1e-8):
            return False
    return True

def ghazal_start(level, quiet, leak, drum, melody, pulses):
    # HTDemucs separates drums and bass. The remaining accompaniment is a
    # proxy for melody, not instrument identification.
    n = min(30, len(level))
    if n < 30:
        return None
    best = None
    for start in range(len(level) - n + 1):
        t = slice(start, start+n)
        if quiet[t].any() or leak[t].max() > .15:
            continue
        if np.min(drum[t]/np.maximum(level[t], 1e-6)) < .055:
            continue
        ratio = drum[t] / np.maximum(melody[t], 1e-6)
        # Require melody to lead for most of the excerpt and by ~2.2 dB overall.
        if np.median(ratio) >= 1 or np.sum(drum[t]**2) > .60*np.sum(melody[t]**2):
            continue
        pulse = pulses[start*100:(start+n)*100]
        if not steady_beat(pulse):
            continue
        attacks = np.maximum(np.diff(pulse), 0)
        attacks -= attacks.mean()
        corr = np.correlate(attacks, attacks, mode='full')[len(attacks)-1:]
        regularity = corr[35:151].max() / max(corr[0], 1e-8)
        dynamics = np.std(level[t]) / np.mean(level[t])
        score = (np.mean(ratio.clip(0,2)) + 1.6*np.std(ratio.clip(0,2)) + dynamics + 3*leak[t].mean()
                 - .65*regularity - .35*np.mean(melody[t]/level[t]))
        best = min(best or (score,start), (score,start))
    return None if best is None else best[1]

level = rms(audio)
if not torch.isfinite(level).all() or level.max() < 0.0005:
    raise ValueError('No audible music')
quiet = level < max(0.0005, level.median().item()*0.12)
leak = rms(voice) / level.clamp_min(0.0001)
loss = quiet.float()*10 + leak.clamp_max(1) - 0.02*level/level.max()
length = min(len(loss),30)
start = loss.unfold(0,length,1).sum(1).argmin().item()
report = {'start':start, 'review':bool((leak[start:start+length] > 0.15).any() or quiet[start:start+length].any())}
if ghazal:
    pulses = drums[:,:len(level)*rate].reshape(2,-1,441).square().mean((0,2)).sqrt()
    report['ghazal_start'] = ghazal_start(level.numpy(),quiet.numpy(),leak.numpy(),
                                          rms(drums).numpy(),rms(melody).numpy(),pulses.numpy())
    report['review'] = report['ghazal_start'] is None
    del drums, melody
del voice
audio = audio / max(1, audio.abs().max().item()*1.01)
subprocess.run(['ffmpeg','-nostdin','-v','error','-y','-f','f32le','-ar',str(rate),
    '-ac','2','-i','-','-map_metadata','-1','-c:a','libmp3lame','-threads','1',
    '-b:a','192k','-id3v2_version','0','-f','mp3',destination],
    input=audio.T.contiguous().numpy().tobytes(), check=True)
print(json.dumps(report))
