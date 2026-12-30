"""Align known lyric lines and their original words using the local MMS checkpoint."""
import json
import os
import re
import subprocess
import sys
import unicodedata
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

def listen(chunk_size):
    emissions, edges = [], []
    with torch.inference_mode():
        for offset in range(0, len(samples), chunk_size):
            chunk = samples[offset:offset + chunk_size]
            if len(chunk) < 800:
                continue
            emission, _ = model(torch.from_numpy(chunk).unsqueeze(0))
            emissions.append(emission[0])
            edges.extend(np.linspace(offset / 16000, (offset + len(chunk)) / 16000, emission.shape[1], endpoint=False))
    edges.append(len(samples) / 16000)
    return torch.cat(emissions), edges


def align(emission, edges, words, owners, order=None):
    spans = MMS_FA.get_aligner()(emission, MMS_FA.get_tokenizer()(words))
    found_lines = {}
    for owner, word_spans in zip(owners, spans):
        if owner is not None and word_spans:
            line_id, index = owner
            found_lines.setdefault(line_id, {}).setdefault(index, []).extend(word_spans)
    result = []
    for line_id, found in found_lines.items():
        occurrence = line_id
        if order is not None:
            line_id = order[occurrence]
        timed_words = [{"index": index, "text": original[line_id][index],
                        "start": float(edges[min(span.start for span in pieces)]),
                        "end": float(edges[max(span.end for span in pieces)])}
                       for index, pieces in sorted(found.items())]
        result.append({"line_id": line_id, "start": timed_words[0]["start"],
                       "end": timed_words[-1]["end"], "words": timed_words})
        if order is not None:
            pieces = [piece for group in found.values() for piece in group]
            scores = np.array([piece.score for piece in pieces])
            # Forced alignment always returns a placement, even for skipped lyrics.
            # Reject compressed guesses, stretched words and weak phonetic matches.
            length = result[-1]["end"] - result[-1]["start"]
            if (len(scores) < 2 or length < max(.22, len(scores)*.036)
                    or any(b.start-a.end > 150 for a,b in zip(pieces,pieces[1:]))
                    or np.mean(np.log(scores+1e-8)) < -3.25 or np.mean(scores > .025) < .55):
                result.pop()
            else:
                result[-1]["score"] = float(scores.mean())
    return result


def occurrences(emission, edges, order):
    sequence, refs = ["*"], [None]
    for occurrence, line_id in enumerate(order):
        for token, index in by_line.get(line_id, []):
            sequence.append(token)
            refs.append((occurrence, index))
        sequence.append("*")
        refs.append(None)
    if len(sequence) == 1 or sum(map(len, sequence)) >= len(emission):
        return []
    return align(emission, edges, sequence, refs, order)


def lyric_key(line):
    return " ".join("".join(c for c in line if c != "ـ" and
                            unicodedata.category(c)[0] not in "PM").split())


def check_performance(order):
    # Compare two possible orders against the same audio. Keep duplicates as
    # separate occurrences. A numeric source ID is never a time or an offset.
    candidates = []
    written = list(original)
    keys = {line["id"]: lyric_key(line["text"]) for line in data["lines"]}
    for chunk_size in (176000, 320000):
        emission, edges = listen(chunk_size)
        heard = occurrences(emission, edges, order)
        if written != order:
            for cue in occurrences(emission, edges, written):
                cue["written"] = True
                candidates.append(cue)
        candidates.extend(heard)
        # Retry once with different acoustic context on missing lines, an
        # uncovered interval (including either end), or a disputed position.
        bounds = [0.] + [r["end"] for r in heard]
        starts = [r["start"] for r in heard] + [edges[-1]]
        if (len(heard) == len(order) and set(order) == set(written)
                and all(b-a < 8 for a,b in zip(bounds,starts))
                and all(abs(r["start"]-t) < 1 for r,t in zip(heard,data["onsets"]))):
            break

    # Prefer acoustic support over poem order. Suppress conflicting lyrics
    # when different hypotheses fit the same passage equally well.
    result = []
    occupied = []
    for cue in sorted(candidates, key=lambda r: -r["score"]):
        overlap = [r for r in occupied if r["start"] < cue["end"] and cue["start"] < r["end"]]
        if overlap:
            for other in overlap:
                if other not in result or other["score"]-cue["score"] >= .06:
                    continue
                if keys[cue["line_id"]] == keys[other["line_id"]]:
                    # For equivalent repeats use the spelling at this position.
                    if cue.get("written") and abs(cue["start"]-other["start"]) < .4:
                        other["line_id"] = cue["line_id"]
                        for word in other["words"]:
                            if word["index"] < len(original[cue["line_id"]]):
                                word["text"] = original[cue["line_id"]][word["index"]]
                elif min(other["end"],cue["end"])-max(other["start"],cue["start"]) > .5:
                    result.remove(other)
            continue
        occupied.append(cue)
        result.append(cue)
    for cue in result:
        cue.pop("written", None)
        cue.pop("score")
    return sorted(result, key=lambda r: r["start"])


if "occurrences" in data:
    result = check_performance(data["occurrences"])
else:
    emission, edges = listen(320000)
    result = align(emission, edges, words, owners)
output.write_text(json.dumps(result))
