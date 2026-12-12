# Ibid, the HPS Chatbot

Ibid is a reading partner for the Philosophy of Science 2 readings
(https://notes.vjbe.net/4v5bf/). You pick a text and a part (Terms or
Arguments), and Ibid quizzes you on it with set answers, one question at a
time. Every answer comes with a page-cited explanation of why it is or
isn't the author's view. In Terms and Arguments it only asks; in Free discussion you ask and it answers. The original brief (written when it was called Bas) is in [docs/spec.md](docs/spec.md).

Laravel 13, SQLite, magic-link login, deployed at https://ibid.vjbe.net
(https://bas.vjbe.net, its old name, redirects there).
Same shape as Reps. New addresses ask to join: the admins
(`BAS_ADMIN_EMAILS`) get an email with a signed link to approve or decline,
and pending requests are listed at /signups. Approving sends the reader a
login link. At most 50 readers can be approved (`BAS_MAX_USERS`); admins
always get in.

## How a discussion works

- The homepage lists the readings by course (for now only POS II), then by
  week (`courses` and each reading's `course` in `readings.json`). "Start
  chat" on a reading opens its setup page (`/readings/{slug}`), where you
  pick a part, a level and how to answer, then start the chat.
- You pick a level (Easy, the default: what the text says; Hard: how the
  pieces connect and what follows) and a part. Medium was dropped; older
  chats at that level keep it. The level goes to Ibid in the first
  message and is described in the prompt (`Tutor::LEVELS`).
- You also pick Free answer (the default) or Multiple choice (`Tutor::MODES`). With free
  answers you type your own; one call then assesses it against the text
  (right, partly or wrong, with block quotations) and asks the next
  question (`Tutor::freeSchema()`). Answering is free; the assessment is
  the wait.
- Each reading has two parts, each its own discussion of five questions
  (`Tutor::QUESTIONS`): **Terms** (what the author means by their key terms
  and distinctions) and **Arguments** (the argumentative moves, in order).
- **Free discussion** is a third option, the other way round: you ask Ibid
  questions about the text and it answers from it alone, with block
  quotations, saying so when the text doesn't settle it
  (`Tutor::answerSchema()`). No level, no answer type, no count, no score;
  it ends when you end it.
- Starting a part opens the chat at once; the page then asks for each
  question in the background (`POST /discussions/{id}/next`, guarded by a
  cache lock so a reload or second tab never asks twice). Right after an
  answer, the next question is already being written while you read the
  explanation, at the cost of one unused question if you stop early.
- Each question has four answers, one right. One API call writes the
  question, the answers and, for every answer, the feedback shown when it
  is picked, with page citations. Clicking an answer costs nothing; the
  next question is a new call with the earlier choices in the
  conversation. At the end you get a score and the pages to reread (the
  cited pages of the questions you missed). You can end a part early.
- Every request sends the whole page-tagged transcription plus the
  discussion so far. The text sits in the system prompt with a 1-hour
  prompt cache, so after the first question each turn re-reads it cheaply.
- Ibid replies as JSON (`question`, `options[{text, correct, feedback,
  citations[{page, quote, highlight}]}]`). Each answer's explanation comes
  with at least one block quotation of three lines or more, the key words
  highlighted. Every quotation is then checked against the transcription
  (`app/Readings/CitationChecker.php`); one that can't be found is shown in
  red as "not found in text", and one found on a different page is shown
  with the corrected page.
- Settings → Your data: download all chats (Markdown or JSON, `AccountController`) and delete the account. Deleting keeps only the free credit already spent, under an HMAC of the email (`spent_credits`), so signing up again doesn't reset it. `/privacy` says what is stored and where it goes.
- /about explains how Ibid works (public, linked from the menu and the login page); Settings shows the model and "Coming soon: more models".
- Chats are saved and listed under Chats (`/chats`; old `/discussions`
  links redirect). In the code a chat is still a `Discussion`.
- Every reader gets $1 of use on the server's key (`ANTHROPIC_API_KEY`,
  `BAS_FREE_CREDIT_USD`), metered from each response's actual token usage,
  cache writes and reads included (`app/Ibid/Pricing.php`, prices in
  `config/bas.php`). After that Ibid asks for their own Anthropic API key
  (Settings). Each turn records which key paid and what it cost
  (`turns.key_source`, `turns.cost_usd`); `users.server_spend_usd` is the
  running total. Admins use the server key without a limit.

Code: `app/Ibid/Tutor.php` (prompt, schema, API call),
`app/Http/Controllers/DiscussionController.php`, `app/Readings/`.

## The readings

`resources/readings/readings.json` lists the courses, then all readings in syllabus order
with an APA 7 reference, and points to a transcription in
`resources/readings/texts/<slug>.txt` where there is one. Transcriptions are plain
text split by page markers carrying the printed page number:

```
=== p. 685 ===
```

Manuscripts with no printed pagination use `=== ms. p. 3 ===`. A reading
replaced by a newer version is kept with `"hidden": true`: it is no longer
listed, but old chats of it still open.

They were made once from the PDFs in Zotero by `tools/transcribe.py`:
scans are OCR'd with Tesseract at 300 dpi (two-page spreads are split at
the fold), born-digital PDFs use their own text layer. To add a reading:

1. Add the PDF to Zotero.
2. Add an entry to `SOURCES` in `tools/transcribe.py` (Zotero attachment
   key, `ocr` or `text`, whether pages are spreads, the printed number of
   the first page, pages to skip).
3. `python3 tools/transcribe.py ~/Zotero/storage <slug>` (needs poppler,
   tesseract and Pillow).
4. Set `"file": "<slug>.txt"` in `readings.json`, and commit the new text
   in the texts repository.

### Where the texts live

The transcriptions are copyrighted, so they are not in this repository.
They live in a separate private repository (veazmanov/ibid-readings), cloned into
`resources/readings/texts/` (ignored by git here), or anywhere else with
`BAS_TEXTS_PATH` pointing at it. Without them the app still runs: every
reading shows "No transcription yet". To use Ibid with your own readings,
edit `readings.json` and put your own page-marked transcriptions in that
folder.

`./dev-transcriptions` pulls the latest texts and opens them in a local-only
reader and editor (http://127.0.0.1:8765); `./dev-transcriptions folder` opens
the folder, `./dev-transcriptions github` the private repository.

The texts repository also holds `quotes.json`: short, witty lines from the
readings, one of which greets you on the home page with an APA in-text
citation. Check them word for word against the transcriptions with
`php artisan ibid:check-quotes` after adding any.

The tests use small placeholder texts in `tests/Fixtures/texts/`.

### Texts from Stacks

Stacks (stacks.vjbe.net, Victor's reference manager) keeps page-keyed
transcriptions in the same format. `App\Readings\StacksSync` copies them in
as private texts (`user_texts` with `stacks_id`) of one reader, the one whose
email is `BAS_STACKS_OWNER`, and of no one else: like any reader's own
upload, they can only be seen, attached or chatted about by that reader, not
by admins (`tests/Feature/StacksTest.php`). Set `BAS_STACKS_TOKEN` to Stacks'
read-only `STACKS_READ_TOKEN`. In `.env`:

```
BAS_STACKS_URL=https://stacks.vjbe.net
BAS_STACKS_TOKEN=...
BAS_STACKS_OWNER=you@example.com   # the owner's Ibid login email
```

Edit it with `./deploy.sh env`, which reloads the cached config. The sync runs in the background when the owner opens the
home page or their texts (at most every 10 minutes), or by hand with
`php artisan ibid:sync-stacks`, or at once with the Send to Ibid button in
Stacks, which calls `POST /api/stacks/sync` with the same token. Texts deleted in Stacks go here too; fix
typos in Stacks, as the next sync overwrites changes made here.

## Local setup

```sh
composer run setup        # composer install, .env, key, sqlite, migrate, npm build
```

Readers' own keys (Settings) are checked
with Anthropic (a free model lookup) before saving, stored encrypted with
`APP_KEY` (so never rotate `APP_KEY` without asking users to re-enter keys),
shown only masked, and used only for that reader's discussions. Model and effort
are `BAS_MODEL` (default `claude-opus-5-5`) and `BAS_EFFORT` (default
`high`). With `MAIL_MAILER=log`, the login link is written to
`storage/logs/laravel.log`.

```sh
php artisan serve
composer test
```

The tests never call the API (`tests/Support/FakeTutor.php`).

## Deploy

Same Hetzner VPS as the other apps, own SQLite database. The server has no
Node, so `public/build` is committed: run `npm run build` and commit before
pushing CSS/JS changes. Then, from the repo root on your laptop:

```sh
./deploy.sh        # tests, git push, then updates the server over ssh
./deploy.sh env    # edit the server .env in vim; the config reloads when you quit
```

It stops if you're not on main or have uncommitted changes. Run on the
server itself, `./deploy.sh` does just the server half. On the server it pulls this public repository over HTTPS and the private texts
repository (cloned in `resources/readings/texts`) over SSH with a deploy
key (`github.com-ibid` in `~/.ssh/config`). Code identifiers still say
`bas` (`App\Bas`, `config/bas.php`, `BAS_*` settings, CSS classes). Caddy config is in `deploy/Caddyfile.ibid.vjbe.net` and in
`~/dev/caddy-config`.
