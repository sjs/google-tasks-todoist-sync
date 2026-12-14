# Google Tasks to Todoist/TickTick Sync

Dockerized PHP service that polls two Google accounts for active Google Tasks, recreates new tasks in Todoist and/or TickTick, then marks the original Google Tasks completed.

Each migrated task description/content includes:

```text
Migrated from googleaccountname
```

## How it works

1. Poll each configured Google account and all task lists.
2. Look for `needsAction` Google Tasks that have not already been processed.
3. Create the task in each enabled destination: Todoist, TickTick, or both.
4. Only after every enabled destination returns success, mark the Google Task completed.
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

### 2. Configure destinations

Copy `.env.example` to `.env`:

```bash
cp .env.example .env
```

Enable Todoist by setting:

```env
TODOIST_API_TOKEN=your_todoist_token_here
```

Get the token from Todoist Settings > Integrations > Developer.

Enable TickTick by setting:

```env
TICKTICK_API_TOKEN=your_ticktick_bearer_token_here
```

Leave either token blank or comment it out to disable that destination. At least one destination must be enabled. Leave `LIVE_MODE=0` until you test.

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

- The app intentionally completes the Google Task only after every enabled destination succeeds.
- Completed/deleted Google Tasks are ignored.
- Subtasks are migrated as regular tasks. Google Tasks parent/position metadata is added to the description because task-list hierarchy differs across apps.
- Google Tasks due dates are date-only through the API, so Todoist receives `due_date` and TickTick receives an all-day `dueDate` when available. TickTick tasks due today are instead scheduled 3 hours from sync time rounded down to the nearest hour, or at 23:59 today if 3 hours would fall on the next day.
- Keep `data/*.json`, `data/*.sqlite`, and `.env` private.
