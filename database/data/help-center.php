<?php

return [
    'topics' => [
        ['getting-started', 'Getting started', 'Create your account and your first song.'],
        ['creating-songs', 'Creating songs', 'Lyrics, Write for me, styles, voices and lengths.'],
        ['languages-and-pronunciation', 'Languages and pronunciation', 'Available languages and tips for clearer singing.'],
        ['credits-and-payments', 'Credits and payments', 'What things cost, buying credits, refunds.'],
        ['files-covers-and-reels', 'Files, covers and reels', 'Downloads, cover art, reels and how long files are kept.'],
        ['account-and-privacy', 'Account and privacy', 'Sign-in, private songs, sharing, deleting your account.'],
        ['fixing-problems', 'Fixing problems', 'Error messages and what to do.'],
    ],
    'articles' => [
        [1, 'what-is-shrang', 'What is Shrang?', false, <<<'BODY'
Shrang turns your words into songs. Choose the singing language first. Bring your own poem or let Shrang write lyrics from your idea. You can also make background music without singing.
BODY],
        [1, 'create-your-first-song', 'Create your first song', true, <<<'BODY'
1. Open **Create a song**. Choose the language you want to hear. It must match your poem.
2. Choose **Write lyrics for me**, **I have lyrics** or **Background music**. Background music has no singing.
3. Write a short idea or paste your poem. After **Continue**, if the text looks like the other option, you can switch without losing it or choose **No, continue as it is**.
4. For a song, choose a style and a voice, then the length.
5. Choose **Public** or **Private**. Public songs can appear in search. Only you can listen to a private song.
6. Review your choices and select **Create a song**.
BODY],
        [1, 'free-credits', 'Free credits when you sign up', false, <<<'BODY'
Your first full song is free. Eligible new accounts can get {{signup_bonus}} free credits. If Shrang asks you to confirm your email, do that first. Free credits are available once per person. An inbox that already got them or a network that has reached its free-credit limit may be ineligible. Do not create extra accounts to collect more. Free credits have no cash value.
BODY],
        [2, 'writing-lyrics', 'Writing lyrics that sing well', false, <<<'BODY'
- Keep it short: short songs sound clearer. See the word guide under the lyrics box.
- Put each line on its own row, and leave an empty line between verses. Shrang uses these breaks to give the singer room to breathe.
- Use normal spelling. Decorative stretch marks and symbols are removed automatically.
- Use words you wrote or have permission to use.
BODY],
        [2, 'write-for-me', 'Let Shrang write the lyrics', true, <<<'BODY'
Choose the singing language, then **Write lyrics for me**. Describe who the song is for and what you want to say. Select **Continue**. You can edit the lyrics before creating the song.
BODY],
        [2, 'paste-your-poem', 'How to paste your poem correctly', false, <<<'BODY'
Choose **I have lyrics**. Paste only the words you want sung. Put each line of the poem on its own line. Use the letters of the poem’s language. For Pashto, use Pashto letters rather than Latin letters. Check the spelling and remove notes and instructions.
BODY],
        [2, 'birthday-song', 'Make a birthday song', false, <<<'BODY'
Choose **Write lyrics for me**. Name the occasion, the person and your relationship. Try “a birthday song for my sister Sara.” For a wedding or another celebration, change the occasion. Keep the suggested occasion if it fits. Review the lyrics and check the name.
BODY],
        [2, 'style-and-voice', 'Choosing a style and a voice', false, <<<'BODY'
Each language has its own styles, such as Ghazal or Attan for Pashto and Pop or Ballad for English. "Let Shrang choose" picks the best match for your words. You can also describe the sound, for example "soft rubab, slow and emotional".

Voices: Let Shrang choose, Male, Female, Duet or Choir.
BODY],
        [2, 'song-lengths', 'Song lengths: 30 seconds, 60 seconds or 3 minutes', false, <<<'BODY'
- 30 seconds: short and clear, great for social media. About {{words_30}} words fit.
- 60 seconds: a complete short song. About {{words_60}} words fit.
- 3 minutes: a full song with verses and chorus. About {{words_180}} words fit.

If your lyrics are long for the length you pick, Shrang shows a note. You can still create the song, but some words may be rushed or skipped.
BODY],
        [2, 'background-music', 'Background music (Bed Music)', false, <<<'BODY'
Choose **Background music** in the menu or in Create. Pick a purpose and mood, describe the sound, then create your track. There is no singing. It costs {{bed_music}} credits.
BODY],
        [3, 'song-languages', 'Which languages can I sing in?', false, <<<'BODY'
Choose the language of your poem first. For an idea, choose the language you want Shrang to write and sing in. You can change it above the text box without losing your words.
BODY],
        [3, 'pronunciation-tips', 'Why does the singer pronounce some words wrong?', true, <<<'BODY'
We work hard to get pronunciation right. AI can still mispronounce some words when singing or reading aloud.

- Check the spelling.
- Put each line of your poem on its own row.
- Make sure words haven’t run together.
- To try again, select “Make another song” in Studio.
BODY],
        [4, 'credit-costs', 'How many credits does each thing cost?', true, <<<'BODY'
- Song, 30 seconds: {{song_30}} credits
- Song, 60 seconds: {{song_60}} credits
- Song, 3 minutes: {{song_180}} credits
- Every song includes a cover.
- Background music: {{bed_music}} credits
- New cover for a song: {{new_cover}} credits
- Reel: {{reel_price}}, up to {{reels_per_day}} a day
- **Write lyrics for me**: free

Shrang shows the price before you confirm.
BODY],
        [4, 'buying-credits', 'Buying credits', false, <<<'BODY'
Open Credits from the menu and choose a package:

{{packages}}

Payment is handled securely by Stripe; we never see your card details. Credits are added right after payment and do not expire while your account is active. No subscription. If you’ve bought credits, we keep your songs until you delete them.
BODY],
        [4, 'song-failed-credits', 'My song failed — did I lose my credits?', true, <<<'BODY'
No. If a song, cover or reel fails, the credits go back to your account automatically. You don't need to contact us.

1. Open the song and read the message under it.
2. Press Try again — most problems are temporary.
3. If it fails again, follow the "How to fix this" link in the message.
BODY],
        [4, 'finished-song-refunds', 'Why credits for a finished song are not refunded', false, <<<'BODY'
Every song is created by AI, and each result is different. When a song is completed, the work is done and the credits are used — even if you don't like the pronunciation, music or voice. If you're not happy, try a shorter length, a different style or voice, or create it again.

If you were charged by mistake, write to support@shrang.com within 14 days.
BODY],
        [5, 'downloading-your-song', 'Downloading your song', true, <<<'BODY'
Open the song in My Clips and press Download. Songs download as MP3 files; reels as MP4 videos. Download what you want to keep — files are not kept forever (see the next article).
BODY],
        [5, 'file-retention', 'How long are my files kept?', true, <<<'BODY'
Public songs stay on Shrang until you delete them or make them private. Private songs — If you’ve bought credits, we keep your songs until you delete them. On free accounts, we delete song files, covers and reels after 90 days, starting from creation or the date the song became private, whichever is later. Titles and lyrics stay in your account. Download the ones you want to keep.
BODY],
        [5, 'cover-art', 'Cover art', false, <<<'BODY'
A cover is included when you create a song. If the included cover could not be made, the song stays available. Open it in **Studio** and choose **New cover** to try the included cover again for free. If you already have a cover and want a different one, **New cover** costs {{new_cover}} credits. Choose **Use new cover** or **Keep old cover**.
BODY],
        [5, 'making-a-reel', 'Making a reel', false, <<<'BODY'
Reels are short vertical videos of your song, ready for Instagram, TikTok and YouTube Shorts. Open the song in Studio, choose Make a reel, and pick a template such as Lyric Wave, Vinyl Spin, Now Playing, Cinematic Poster or Bold Words. Reels are free, up to {{reels_per_day}} a day. The photo styles use your song’s cover, including a photo you uploaded as the cover. Add up to 2 optional opening lines, 60 characters each.

Free accounts show a small shrang.com mark and a short end card after the music. After any purchase you can choose a clean reel or show your own name instead. For a public song, choose **Copy link** in Studio. Anyone can open it without signing in. Private songs have no link.
BODY],
        [6, 'signing-in', 'Signing in and passwords', false, <<<'BODY'
You can sign in with email and password, or with Google. Forgot your password? Press "Forgot password" on the login page and follow the email. If you don't see our email, check your spam folder.
BODY],
        [6, 'song-privacy', 'Who can see my songs?', true, <<<'BODY'
Choose Public to let anyone listen or Private for just you. You can change this in Studio or My Clips. Public sharing requires a verified email. Public songs stay on Shrang until you delete them or make them private. On free accounts, private songs are kept for 90 days. If you’ve bought credits, we keep them until you delete them. For a public song, choose **Copy link** in Studio. Anyone can open it without signing in. Private songs have no link.
BODY],
        [6, 'deleting-your-account', 'Deleting your account', false, <<<'BODY'
If you’ve bought credits, we keep your songs until you delete them. Account deletion removes files even within the first 90 days.

Open **Account** and choose **Delete My Account**. Follow the verification steps shown for your account and confirm. Your account and files are deleted. Download the files you want to keep first, because deletion cannot be undone.

We may keep basic records, such as payments, where the law requires. We also retain coded records to prevent repeated free-credit claims. See the [Privacy Policy](/privacy) for details.
BODY],
        [6, 'your-data-and-privacy', 'Your data and privacy', false, <<<'BODY'
We do not sell your data. To get a copy of your data, or to correct or delete it, write to support@shrang.com. Read the full [Privacy Policy](/privacy) for details. You choose who can listen.
BODY],
        [7, 'song-taking-a-long-time', 'The song is taking a long time', false, <<<'BODY'
Songs usually take 1–2 minutes, covers 20–40 seconds and reels 30–60 seconds. When the music service is busy it can take longer. You can leave the page — Shrang keeps working, and the song will appear in My Clips. Credits are used only when the song is ready.
BODY],
        [7, 'lyrics-not-accepted', 'Your lyrics were not accepted', false, <<<'BODY'
The music AI sometimes refuses lyrics that look like an existing song or contain words it doesn't allow. Your credits are returned. Try changing a few lines, removing names of real artists or songs, and create again.

30-second songs work best with short lyrics. For longer lyrics, choose 60 seconds.
BODY],
        [7, 'error-message', 'I see an error message', false, <<<'BODY'
Every error message says what happened, whether your credits are safe, and what to do. Most problems are temporary: press Try again. Failed songs always return your credits. If it keeps failing, contact us and include the song link — it helps us fix it faster.
BODY],
    ],
    'error_articles' => [
        'provider_rejected' => 'lyrics-not-accepted',
        'provider_blocked_other' => 'error-message',
        'provider_rate_limited' => 'error-message',
        'timeout' => 'song-taking-a-long-time',
        'provider_network' => 'error-message',
        'provider_500' => 'error-message',
        'provider_unavailable' => 'error-message',
        'provider_credentials_unavailable' => 'error-message',
        'no_audio' => 'error-message',
        'no_image' => 'cover-art',
        'invalid_lyrics' => 'error-message',
        'lyrics_disabled' => 'error-message',
        'lyrics_busy' => 'error-message',
        'storage_error' => 'error-message',
        'missing_media' => 'error-message',
        'invalid_input' => 'error-message',
        'render_failed' => 'error-message',
        'alignment_failed' => 'error-message',
        'queue_failed' => 'error-message',
        'billing_insufficient_credits' => 'error-message',
        'billing_reservation_error' => 'error-message',
        'unexpected_error' => 'error-message',
    ],
    'related' => [
        'create-your-first-song' => ['paste-your-poem', 'birthday-song', 'write-for-me', 'song-lengths', 'credit-costs'],
        'writing-lyrics' => ['song-lengths', 'pronunciation-tips'],
        'write-for-me' => ['writing-lyrics', 'style-and-voice'],
        'song-languages' => ['pronunciation-tips'],
        'pronunciation-tips' => ['writing-lyrics'],
        'credit-costs' => ['buying-credits', 'song-failed-credits'],
        'song-failed-credits' => ['error-message', 'finished-song-refunds'],
        'downloading-your-song' => ['file-retention', 'making-a-reel'],
        'file-retention' => ['downloading-your-song', 'deleting-your-account'],
        'song-privacy' => ['your-data-and-privacy', 'deleting-your-account'],
        'error-message' => ['song-failed-credits', 'song-taking-a-long-time', 'lyrics-not-accepted'],
    ],
];
