# Google Tasks to Todoist Sync

Dockerized PHP service that polls two Google accounts for active Google Tasks, recreates new tasks in Todoist, then marks the original Google Tasks completed.

The Todoist task description includes:

```text
Migrated from googleaccountname
```

## How it works

1. Poll each configured Google account and all task lists.
2. Look for `needsAction` Google Tasks that have not already been processed.
3. Create the task in Todoist.
4. Only after Todoist returns success, mark the Google Task completed.
5. Store processed Google task IDs in SQLite so restarts do not duplicate tasks.

Google Tasks does not provide a simple personal-task webhook trigger, so this uses safe polling.

## Setup

### 1. Create a Google OAuth app

In Google Cloud Console:

1. Create/select a project.
2. Enable **Google Tasks API**.
3. Configure OAuth consent screen.
4. Create OAuth Client ID.
5. Choose **Web application** and add this authorized redirect URI:

```text
http://localhost:8085/oauth2callback
```
6. Download the client secret JSON.
7. Save it here:

```bash
config/google-client-secret.json
```

### 2. Configure Todoist

Copy `.env.example` to `.env`:

```bash
cp .env.example .env
```

Set:

```env
TODOIST_API_TOKEN=your_token_here
```

Get the token from Todoist Settings > Integrations > Developer.

Leave `LIVE_MODE=0` until you test.

### 3. Build

```bash
docker compose build
```

### 4. Authorize each Google account

Run these one at a time. The script prints a Google auth URL. Open it in your browser, sign into the correct Google account, then paste the returned code.

```bash
docker compose run --rm --service-ports sync php bin/google-auth.php "Personal Google" /app/data/google-personal-token.json

docker compose run --rm --service-ports sync php bin/google-auth.php "Work Google" /app/data/google-work-token.json
```

The account names must match the `GOOGLE_ACCOUNTS_JSON` names in `.env`.

### 5. Baseline existing Google tasks

Recommended. This records currently-open Google tasks as already seen, so the service only migrates tasks created after setup.

```bash
docker compose run --rm sync php bin/baseline.php
```

### 6. Test in dry-run mode

Keep this in `.env`:

```env
LIVE_MODE=0
```

Run once:

```bash
docker compose run --rm sync php bin/run-once.php
```

### 7. Go live

Change `.env`:

```env
LIVE_MODE=1
```

Start the daemon:

```bash
docker compose up -d
```

View logs:

```bash
docker compose logs -f sync
```

## Common commands

Run one polling pass:

```bash
docker compose run --rm sync php bin/run-once.php
```

Start continuous worker:

```bash
docker compose up -d
```

Stop continuous worker:

```bash
docker compose down
```

Reset local sync state only:

```bash
rm -f data/state.sqlite
```

Reauthorize one account:

```bash
rm data/google-personal-token.json
docker compose run --rm --service-ports sync php bin/google-auth.php "Personal Google" /app/data/google-personal-token.json
```

## Notes

- The app intentionally completes the Google Task only after Todoist creation succeeds.
- Completed/deleted Google Tasks are ignored.
- Subtasks are migrated as regular Todoist tasks. Google Tasks parent/position metadata is added to the description because task-list hierarchy differs between Google Tasks and Todoist.
- Google Tasks due dates are date-only in most clients, so the migration uses Todoist `due_date` when available.
- Keep `data/*.json`, `data/*.sqlite`, and `.env` private.
