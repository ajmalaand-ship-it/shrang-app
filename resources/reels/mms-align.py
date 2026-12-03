"""Align known lyric lines and their original words using the local MMS checkpoint."""
import json
import os
import re
import subprocess
import sys
import wave
from pathlib import Path

runtime, audio, payload, output = map(Path, sys.argv[1:])
checkpoints = runtime / "model-cache/hub/checkpoints"
if not (checkpoints / "model.pt").is_file():
    raise SystemExit("MMS checkpoint unavailable")
os.environ.update(CUDA_VISIBLE_DEVICES="", OMP_NUM_THREADS="4")
import numpy as np
import torch
from torchaudio.pipelines import MMS_FA

torch.set_num_threads(4)
torch.set_num_interop_threads(1)
model = MMS_FA.get_model(dl_kwargs={"model_dir": str(checkpoints)}).eval()
data = json.loads(payload.read_text())
language = re.split("[-_]", data["language"].lower())[0]
roman_codes = {"ps": "pus", "fa": "fas", "prs": "fas", "ur": "urd", "ar": "ara"}
words, owners = ["*"], [None]
args = ["perl", str(runtime / "uroman/uroman/uroman.pl")]
if language in roman_codes:
    args += ["-l", roman_codes[language]]

original = {line["id"]: line["text"].split() for line in data["lines"]}
flat = [(line_id, index, word) for line_id, line in original.items() for index, word in enumerate(line)]
roman = subprocess.run(args, input="\n".join(word for _, _, word in flat) + "\n",
                       text=True, capture_output=True, check=True).stdout.lower().splitlines()
if len(roman) != len(flat):
    raise RuntimeError("MMS romanization did not preserve word boundaries")
by_line = {}
for (line_id, index, _), value in zip(flat, roman):
    tokens = re.sub("[^a-z' ]", " ", value).split()
    by_line.setdefault(line_id, []).extend((token, index) for token in tokens)
for line in data["lines"]:
    line_id = line["id"]
    tokens = by_line.get(line_id, [])
    if tokens:
        words += [token for token, _ in tokens] + ["*"]
        owners += [(line_id, index) for _, index in tokens] + [None]

with wave.open(str(audio)) as source:
    assert (source.getframerate(), source.getnchannels(), source.getsampwidth()) == (16000, 1, 2)
    samples = np.frombuffer(source.readframes(source.getnframes()), dtype="<i2").astype(np.float32) / 32768

emissions, edges = [], []
with torch.inference_mode():
    for offset in range(0, len(samples), 320000):
        chunk = samples[offset:offset + 320000]
        if len(chunk) < 800:
            continue
        emission, _ = model(torch.from_numpy(chunk).unsqueeze(0))
        emissions.append(emission[0])
        edges.extend(np.linspace(offset / 16000, (offset + len(chunk)) / 16000, emission.shape[1], endpoint=False))
edges.append(len(samples) / 16000)
spans = MMS_FA.get_aligner()(torch.cat(emissions), MMS_FA.get_tokenizer()(words))
by_line = {}
for owner, word_spans in zip(owners, spans):
    if owner is not None and word_spans:
        line_id, index = owner
        by_line.setdefault(line_id, {}).setdefault(index, []).extend(word_spans)
result = []
for line_id, found in by_line.items():
    timed_words = [{"index": index, "text": original[line_id][index],
                    "start": float(edges[min(span.start for span in pieces)]),
                    "end": float(edges[max(span.end for span in pieces)])}
                   for index, pieces in sorted(found.items())]
    result.append({"line_id": line_id, "start": timed_words[0]["start"],
                   "end": timed_words[-1]["end"], "words": timed_words})
output.write_text(json.dumps(result))
