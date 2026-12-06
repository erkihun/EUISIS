# ADR 0060: Telegram notices

- Status: accepted (2026-12-06)
- Decided by: the team, on the owner's instruction to make the Telegram integration production ready (owner decisions delegated: rule choices recorded here)
- Related: ADR 0027 (personal data, Proclamation 1321/2024), ADR 0041 (keys in settings), Communication module announcements

## Context

People in the system get notices in three ways: the bell (in-app), e-mail
and SMS. Many employees do not read e-mail, and SMS costs money for each
message, so it is kept for emergencies and verification codes. Telegram is
widely used in Ethiopia and a bot can send to it for free.

System Settings already had a Telegram page (token, chat ids, webhook URL)
and a "Send test" button, but nothing sent anything: the button only wrote an
audit row, and no code used the token.

The court module keeps its own Telegram group notice (its own settings
table); this decision does not change it.

## Decision

1. **Telegram repeats the bell; it never carries content.** Every in-app
   notice (database channel) of a linked person queues a Telegram message.
   The message says only "You have N new notices" (Amharic first, then
   English) and has one button back into the system. The title, the text,
   names and case numbers stay in the system. Hooking the database channel
   covers every module without each notification naming Telegram.
2. **One message per burst.** The job runs a minute after the first new
   notice and counts every unread notice since the last message, so a busy
   day is one message, not twenty.
3. **A person links their own account, once, with a one-time link.** The
   profile page (Profile Settings; My Portal > Notifications for employees)
   makes a `t.me/<bot>?start=<code>` link. The code is random, good for
   15 minutes, used once, and accepted from a private chat only. A newer link
   cancels an older one. One chat belongs to one account: linking it again
   moves it. Inactive accounts cannot link.
4. **The person stays in control.** They can pause notices, resume them, or
   disconnect, on the profile page or with `/stop` in Telegram. Blocking the
   bot, or Telegram answering 403 / "chat not found", ends the link at once.
5. **Two switches.** Notices go out only when System Settings > Telegram has
   a bot token **and** Notifications > "Telegram Notifications Enabled" is on.
   With either off, the profile shows nothing (unless a link exists).
6. **Polling by default, webhook when possible.** Telegram only calls HTTPS
   addresses, and the pilot server has none, so the scheduler runs
   `telegram:poll` every minute (long polling, ~50 s per run).
   `telegram:webhook set` switches to a webhook at `/api/telegram/webhook`
   (or the address in settings); Telegram then sends a secret header derived
   from APP_KEY, and any other caller gets 403. `telegram:webhook delete`
   goes back to polling.
7. **Stored data.** `telegram_links`: user, chat id (encrypted) with a
   sha256 lookup hash, Telegram username and display name, the pause switch,
   linked and last-notified times. It is deleted with the account. Linking
   and unlinking are audited (`telegram_linked`, `telegram_unlinked`).
8. **Dead settings removed.** "Default chat id" and "notifications channel"
   did nothing and are gone from the platform settings page. The webhook URL
   must be HTTPS.
9. **WhatsApp is not built.** It needs Meta business verification,
   pre-approved templates and paid conversations. The `TelegramBot` contract
   and the database-channel hook are the place a second messenger would join.

## Consequences

- A notice reaches Telegram about a minute after it is created, and only
  while a queue worker runs.
- Telegram (a foreign service) learns that a person got N notices at a given
  time, nothing more. The chat id is personal data and is encrypted.
- If Telegram is blocked in the country, notices still reach the bell, e-mail
  and SMS as before; Telegram is never the only way.

## Security impact

No new permission: each person manages only their own link (no route names
another account). The webhook needs the secret header; codes are one-time,
expire, and are refused in groups. The bot token is encrypted in settings and
kept out of logs and error messages.

## Operational impact

1. Create the bot with BotFather; put the token in System Settings > Telegram.
2. Turn on Notifications > "Telegram Notifications Enabled".
3. Press "Send test" with your own chat id (after pressing Start in the bot).
4. The scheduler (`schedule:run`) and a queue worker must be running.
5. With a public HTTPS address: `php artisan telegram:webhook set`; check with
   `php artisan telegram:webhook info`. After an APP_KEY change, set it again.
