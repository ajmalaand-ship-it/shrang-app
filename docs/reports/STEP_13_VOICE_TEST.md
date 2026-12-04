# Step 13 Phase 1 voice listening test

## Current Lyria voice prompt

[PromptService.php](../../app/Services/PromptService.php#L145-L148) appends these exact lines for male:

```text
Voice: male vocal, male singer, male voice
Important: use a male singer only.
```

For female:

```text
Voice: female vocal, female singer, female voice
Important: use a female singer only.
```

[LyriaProvider.php](../../app/Services/AI/LyriaProvider.php#L117-L128) sends the assembled text in `contents[].parts[].text` and requests `AUDIO`. There is no separate voice field in Shrang's request or in the documented Lyria music controls. [Google music generation documentation](https://ai.google.dev/gemini-api/docs/music-generation).

## Listening experiment

[Open Voice test](https://shrang.com/admin/voice-test). The page, audio and vote endpoints reuse the existing lyric-test owner authorization. Each take shows its exact voice instruction, plays the original MP3, and accepts a private vote and note.

The model was `lyria-3-clip-preview`, with nominal 30-second output. Each language had 8 voice descriptions and 2 takes each. The prompt held the lyrics, gentle acoustic folk ballad style, 84 BPM direction, calm hopeful mood and acoustic guitar fixed within each language. Song 4 used the stored singing-version lines with all 93 zabar, zer and pesh marks present. English used an original neutral four-line verse. The runner verified that swapping each voice instruction back to the male baseline reproduced the same prompt byte for byte. The original audio was preserved. Actual files range from 26.07 to 30.77 seconds.

32 paid calls produced 32 playable MP3s, 16 for Pashto and 16 for English, with zero content-filter skips. The 36-call cap was never reached. At the published $0.04 per song, the estimated provider charge is **$1.28 USD**. [Gemini API pricing](https://ai.google.dev/gemini-api/docs/pricing#lyria-3).

The runner and samples are private under the account experiments directory. The voice test adds an admin-only view, private range audio and file-backed review votes. It leaves the Create page and user voice choices intact. The release adds files and links and removes no existing block. The detached Step 13 worktree starts at commit `0283a51d679d7e265688ddc0e80cd33295e08ee6` and is retained for owner review. No commit.

Eight isolated focused tests passed with 240 assertions. Live owner page HTTP 200 rendered all 32 players, and private audio returned HTTP 206 for a range request. Core smoke as `shrang` passed 66 checks and 619 PHP assertions. Full PASS list: `/home/shrang/experiments/step13-release.PAetS8/smoke.log`.
