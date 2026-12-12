# Shrang email inventory

The Laravel application sends 13 kinds of user email and 2 internal notices. No separate app-sent payment receipt, song-ready message or support-agent reply was found. A payment processor may handle its own receipts. The support inbox sends an acknowledgment and forwards the question to the owner.

## User emails

All template paths below are relative to `resources/views/emails/`. Every user email uses [the shared layout](../resources/views/emails/layouts/transactional.blade.php). For each button, [the action partial](../resources/views/emails/action.blade.php) repeats its destination after “Button not working? Copy this link”. The signature is “With warmth, The Shrang team” and the footer is “Shrang · shrang.com”. All user emails show the left-to-right mailing address from Admin → Email. Only the four automated reminders include “Unsubscribe” and “Email preferences”. File expiry is a service notice.

Admin previews disable all links before the frame loads. In owner test emails, verification, reset, gift and featuring actions have no live target. Reminder preferences use the signed message language and test unsubscribes leave subscriptions unchanged.

The English defaults below preserve the placeholders used by the app. The language catalogs are [pages](../resources/lang/en/pages.php), [gifts](../resources/lang/en/gifts.php) and [reminders](../resources/lang/en/reminders.php). The matching folders for ar, de, es, fa, fa-ir, fr, hi, ja, ko, ps, pt and ur hold the other 12 versions. Admin → Email shows current saved reminder overrides and previews all 13 emails. Test subjects have a localized test label and use example details.

### Welcome

[welcome.blade.php](../resources/views/emails/welcome.blade.php) · RegisterController → WelcomeMail

**Subject** — Welcome to Shrang

Hi :name, welcome to Shrang.

You have :credits free credits to get started.

Confirm your email to get your :bonus free credits.

Here are a few ideas to get you started.

Turn your poem or lyrics into a song

Let Shrang write lyrics for you

Make background music for videos and podcasts

Create reels to share

Questions? Just reply to this email.

**Button** — Make my first song

The credit lines are alternatives. Both are omitted if no offer applies. The button opens Create.

### Email verification

[verify-email.blade.php](../resources/views/emails/verify-email.blade.php) · VerifyEmail

**Subject** — Confirm your email for Shrang

Confirm your email

Please confirm your email so we know this account belongs to you.

This link expires in 1 hour. If you didn't create a Shrang account, you can ignore this email.

**Button** — Confirm my email

Signed confirmation for the current address.

### Password reset

[reset-password.blade.php](../resources/views/emails/reset-password.blade.php) · ResetPassword

**Subject** — Reset your Shrang password

Reset your password

Use the link below to choose a new password.

This link expires in :expireMinutes minutes. If you didn't ask for this, you can ignore this email.

**Button** — Choose a new password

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

**Button** — Open my gift

Gift opens through a signed link valid for 90 days from confirmation.

## Automated reminders

All four use [reminder.blade.php](../resources/views/emails/reminder.blade.php) through SendReminder and ReminderMail. A missing name uses “Hi there” and an unpersonalized subject. The signed Unsubscribe button works without sign-in. Email preferences opens a separate signed page. List-Unsubscribe supports one-click POST. Owner previews never unsubscribe a user.

### `verify_reminder`

**Subject** — Confirm your email for Shrang

Hi {name},

Welcome to Shrang. Confirm your email to get 20 free credits for your first song.

**Button** — Confirm my email

This link expires in 1 hour. If you didn't create a Shrang account, you can ignore this email. The worker signs the link at send time. If the 20-credit offer cannot be promised, the message uses the greeting and “Please confirm your email so we know this account belongs to you.”

### `first_song`

**Subject** — What will your first song be about?

Hi {name},

You still have 20 free credits. Start with a few lines of a poem or a favorite memory.

**Button** — Make my first song

### `unfinished_purchase`

**Subject** — Need help buying credits?

Hi {name},

Your purchase isn’t complete. If you got stuck, reply to this email and we’ll help.

**Button** — View credit packs

### `we_miss_you`

**Subject** — Ready for another song?

Hi {name},

You have {credits} credits left. Is there someone you’d like to make a song for?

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
