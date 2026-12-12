# Shrang email inventory

The Laravel application sends 13 kinds of user email and 2 internal notices. No separate app-sent payment receipt, song-ready message or support-agent reply was found. A payment processor may handle its own receipts. The support inbox sends an acknowledgment and forwards the question to the owner.

## User emails

All template paths below are relative to `resources/views/emails/`. Every user email uses [the shared layout](../resources/views/emails/layouts/transactional.blade.php). For each button, [the action partial](../resources/views/emails/action.blade.php) repeats its destination after “Button not working? Copy this link”. The signature is “With warmth, The Shrang team” and the footer is “Shrang · shrang.com”. Only the four automated reminders include “Unsubscribe from reminders” and “Email preferences”. File expiry is a service notice.

The English defaults below preserve the placeholders used by the app. The language catalogs are [pages](../resources/lang/en/pages.php), [gifts](../resources/lang/en/gifts.php) and [reminders](../resources/lang/en/reminders.php). The matching folders for ar, de, es, fa, fa-ir, fr, hi, ja, ko, ps, pt and ur hold the other 12 versions. Admin → Email shows current saved reminder overrides and previews all 13 emails. Test subjects have a localized test label and use example details.

### Welcome

[welcome.blade.php](../resources/views/emails/welcome.blade.php) · RegisterController → WelcomeMail

**Subject** — Welcome to Shrang

Hi :name, welcome to Shrang.

You have :credits free credits to get started.

Confirm your email to get your :bonus free credits.

It’s good to have you here. Here are a few things you can try whenever you’re ready.

Turn your poem or lyrics into a song

Let Shrang write lyrics for you

Make background music for videos and podcasts

Create reels to share

Questions? Just reply to this email.

**Button** — Create your first song

The credit lines are alternatives. Both are omitted if no offer applies. The button opens Create.

### Email verification

[verify-email.blade.php](../resources/views/emails/verify-email.blade.php) · VerifyEmail

**Subject** — Confirm your email for Shrang

Confirm your email

We’re glad you’re here. Please confirm your email so we can keep your account safe and your songs saved.

This link expires in 1 hour. If you didn't create a Shrang account, you can ignore this email.

**Button** — Confirm email

Signed confirmation for the current address.

### Password reset

[reset-password.blade.php](../resources/views/emails/reset-password.blade.php) · ResetPassword

**Subject** — Reset your Shrang password

Reset your password

If you’d like a new password, the link below will help you choose one.

This link expires in :expireMinutes minutes. If you didn't ask for this, you can ignore this email.

**Button** — Reset password

A time-limited link opens password reset.

### Google sign-in confirmation

[confirm-google-login.blade.php](../resources/views/emails/confirm-google-login.blade.php) · ConfirmGoogleLogin

**Subject** — Your Shrang sign-in code

Here’s your code to finish Google sign-in.

{confirmationCode}

It expires in 10 minutes. A new code replaces any earlier one. If you didn't try to sign in, you can ignore this email.

The one-time code is displayed in the card.

### Account deletion

[account-deleted.blade.php](../resources/views/emails/account-deleted.blade.php) · AccountDeletionService → AccountDeletedMail

**Subject** — Your Shrang account was deleted

Thank you for the music you made with us. We’ve deleted your account and its files as you asked. You’re always welcome back.

Queued after the deletion commits.

### Support acknowledgment

[support-confirmation.blade.php](../resources/views/emails/support-confirmation.blade.php) · SupportInbox

**Subject** — We got your message

Thanks for writing, :name. Your message about “:subject” reached us. We usually reply within 1–2 days. If you’d like to add anything, just reply here.

Replies go to support.

### File expiry

[clip-expiry-reminder.blade.php](../resources/views/emails/clip-expiry-reminder.blade.php) · SendClipExpiryReminder

**Subject** — Your Shrang songs will be deleted in :reminderDays days

Hi :name, these songs will be deleted on :date:

{songTitles}

If you’d like to keep these songs, you can download them from My Clips before then.

We keep files for :keepDays days after they're created.

**Button** — Open My Clips

The button opens My Clips.

### Featuring permission

[feature-permission.blade.php](../resources/views/emails/feature-permission.blade.php) · FeaturePermissionCampaign

**Subject** — Can we keep featuring your song on Shrang?

We love sharing your music. Would you like us to keep featuring these songs on Shrang?

{songTitles}

Choose “Stop featuring” to make a song private.

**Button** — Keep featuring

**Button** — Stop featuring

Each song has its own signed choices in `feature-permission-copy.blade.php`.

### Credit gift

[credit-gift.blade.php](../resources/views/emails/credit-gift.blade.php) · CreditGifts → CreditGiftMail

**Subject** — :name has gifted you :count Shrang credits

A little music is coming your way.

:name has gifted you :count Shrang credits

{optionalGiftMessage}

Shrang credits are for making songs and reels on Shrang. They are not mobile credit.

**Button** — Open your Shrang credits gift

Gift opens through a signed link valid for 90 days from confirmation.

## Automated reminders

All four use [reminder.blade.php](../resources/views/emails/reminder.blade.php) through SendReminder and ReminderMail. A missing name uses “Hi there” and an unpersonalized subject. Purchase and return reminders include the configured postal address.

### `verify_reminder`

**Subject** — Just one small step, {name}

Hi {name}, welcome to Shrang! We're really glad you're here. Please confirm your email so we can keep your account safe and your songs saved. It takes just a second, and then your 20 free credits are ready for your first song.

**Button** — Confirm my email

This link expires in 1 hour. If you didn't create a Shrang account, you can ignore this email. The worker signs the link at send time. If the 20-credit offer cannot be promised, the message uses the greeting and “We’re glad you’re here. Please confirm your email so we can keep your account safe and your songs saved.”

### `first_song`

**Subject** — Your first song is waiting for you

Hi {name}, your 20 free credits are still here, ready whenever you are. A few lines of a poem, the name of someone you love, or a small memory is enough. Shrang turns your words into a real song in a few minutes. We can't wait to hear what you make.

**Button** — Make my first song

### `unfinished_purchase`

**Subject** — Did something go wrong?

Hi {name}, we noticed you started getting Shrang credits but didn't finish. Don't worry, nothing was charged. If something didn't work, just reply to this email and we'll gladly help. Your pack is still here whenever you're ready.

**Button** — Continue

### `we_miss_you`

**Subject** — We miss your songs, {name}

Hi {name}, it's been a while! You still have {credits} credits waiting for you. Maybe there's a poem, a message for someone you love, or a song for a special day? We'd love to help you make it.

**Button** — Make a song

## Internal notices

### Support forward

[support-owner.blade.php](../resources/views/emails/support-owner.blade.php) · SupportInbox

**Subject** — [Shrang support] {subject} — {name}

{subject}
{name} · {email}
{message}
Song link · {optionalSongLink}
User {userId} · {plan} · {credits} available credits
Open message in Admin

### Owner alert

[owner-alert.blade.php](../resources/views/emails/owner-alert.blade.php) · OwnerAlertMonitor

**Subject and heading** — Shrang needs attention

When: {occurredAt}
{sectionLabel}: {summary}
{optionalDetailLines}

Check Shrang Admin. Generation problems are listed under Jobs and AI Usage. Backup and server problems are recorded in the existing server logs.
