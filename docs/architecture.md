# Architecture

A single Laravel application, rendered on the server with Livewire. One image runs three processes (web, queue worker, scheduler) next to PostgreSQL.

## Dependency compatibility

Checked on 2026-12-24 by installing the full set; exact versions are in `composer.lock` and `package-lock.json`.

| Component | Version | Note |
|---|---|---|
| laravel/framework | 13.49 | PHP ^8.3 |
| livewire/livewire | 4.4 | supports Laravel 13 |
| pestphp/pest, pest-plugin-laravel | 5.5, 5.0 | require PHP 8.4 and PHPUnit 13 |
| laravel/pint | 1.33 | |
| tailwindcss, @tailwindcss/vite | 4.3 | supports Vite 8 |
| vite, laravel-vite-plugin | 8.4, 3.2 | Node 22.12+, build stage only |
| Images | `postgres:18-alpine`, `php:8.4-cli-alpine`, `node:22-alpine` | tags exist |

**No stack substitutions are needed.** Points to handle during setup:

- The Laravel skeleton pins `phpunit/phpunit ^12`, which conflicts with Pest 5. Remove that line and let Pest bring PHPUnit 13.
- PostgreSQL 18 images expect the volume at `/var/lib/postgresql`, not `/var/lib/postgresql/data`.
- The PHP image needs `pdo_pgsql` and `pcntl` added.
- Host ports 5432 and 8080 are in use on the development machine. Only the application port is published (`APP_PORT`, default 8000); PostgreSQL stays internal.

## Schema

All instants are `timestamptz`, and the pgsql connection sets `timezone=UTC`. Tables also have `created_at` and `updated_at`. Laravel's session, cache and queue tables are standard.

```mermaid
erDiagram
    users ||--o| businesses : owns
    users ||--o{ bookings : makes
    businesses ||--o{ working_hours : "is open during"
    businesses ||--o{ slots : offers
    slots ||--o{ bookings : holds
    bookings ||--o| webhook_deliveries : "is reported by"

    users {
        string phone UK "E.164"
    }
    businesses {
        bigint owner_id FK,UK
        string slug UK
        string timezone
        int capacity "current limit"
    }
    working_hours {
        int weekday "unique per business"
        int start_minute
        int end_minute
    }
    slots {
        timestamptz starts_at "unique per business"
        int capacity
        bool is_open
    }
    bookings {
        bigint slot_id FK
        bigint user_id FK
        string status "one confirmed per user and slot"
    }
    webhook_deliveries {
        uuid id PK "stable event ID"
        jsonb payload
        string status
        timestamptz next_attempt_at
    }
```

**users**: `id`, `first_name`, `last_name`, `phone` (E.164, unique). No password and no role column. A user is an administrator if they own a business, and anyone can be a customer.

**businesses**: `id`, `owner_id` (FK, unique), `name` (nullable), `slug` (unique), `timezone`, `capacity` (CHECK 1–100)

**working_hours**: `id`, `business_id` (FK), `weekday` (ISO 1–7), `start_minute`, `end_minute` (minutes from local midnight, 0–1440)
- UNIQUE (`business_id`, `weekday`), CHECK `end_minute >= start_minute + 60`

**slots**: `id`, `business_id` (FK), `starts_at`, `capacity` (CHECK ≥ 1), `is_open`
- UNIQUE (`business_id`, `starts_at`). The end is always `starts_at` + 60 minutes and is not stored.

**bookings**: `id`, `slot_id` (FK), `user_id` (FK), `status` (`confirmed` or `cancelled`), `cancelled_at` (nullable)
- Partial UNIQUE (`slot_id`, `user_id`) WHERE `status = 'confirmed'`. It also serves the seat count.
- Index (`user_id`)

**webhook_deliveries**: `id` (UUID, the stable event ID), `booking_id` (FK), `event`, `payload` (jsonb), `status` (`pending`, `delivered` or `failed`), `attempts`, `next_attempt_at`, `response_code`, `last_error`, `delivered_at`
- UNIQUE (`booking_id`, `event`)

## Business rules

### Identity
- Phone input is stripped to digits. An 11-digit number starting with 8 and a bare 10-digit number both become `+7…`. So does `+8 9XX XXX-XX-XX`, a common mistyping of a Russian mobile number: no country code starts with 89. Other countries need a leading `+`, and their numbers, including other `+8…` ones, are not changed.
- Registration, login and booking share one flow: submit the phone, enter the code, then act. The pending phone is held in the session.
- Nothing is written to `users` before the code is verified. After verification, the latest submitted name replaces the stored one.
- Registering with a phone that already exists adds a business to that user. If they already own one, they are signed in to it.
- A code challenge expires after 5 minutes. Code requests and attempts are rate-limited by phone and IP. The session is regenerated at login.
- Demo codes need `OTP_DEMO_ENABLED=true` and are always rejected when `APP_ENV=production`.
- A business owner can book with other businesses as an ordinary customer, using the same account.

### Schedule and slots
- Each weekday has at most one interval, starting at any minute (for example 09:30). Slots are consecutive 60-minute steps from its start; a remainder shorter than 60 minutes is unused. An end of 00:00 means midnight.
- Individual format is `capacity = 1`; group format is 2–100. Format is derived from capacity, not stored.
- Slots cover a rolling 28 days. They are synchronized when the schedule is saved, hourly by the scheduler, and at container start.
- Synchronization is idempotent. In one transaction it locks the business row, which serializes concurrent runs, then the relevant slots in `id` order. The unique index on (`business_id`, `starts_at`) is the final guard against duplicates.

**Effect of a schedule change on existing slots.** Bookings are never cancelled or moved.

| Existing future slot | Result |
|---|---|
| Matches the new schedule | Stays open with the new capacity |
| Matches, but has more bookings than the new capacity | Capacity becomes the booked number: the slot is full, and nobody loses a seat. Each cancellation shrinks it further until it reaches the new limit, so a freed seat is not resold above that limit |
| Does not match | Closed to new bookings; existing bookings stay valid |
| Does not match, has bookings, and overlaps a new time | The booked slot wins: the overlapping new time is not offered |

When the last booking in a closed slot is cancelled, the schedule is synchronized again, so the new times it was blocking become available. The closed time itself does not reopen, because it is no longer in the schedule.

### Booking
- A slot is bookable when it is open, starts in the future and has a free seat. One booking takes one seat.
- A user can hold one confirmed booking per slot and may book again after cancelling.
- A seat is not held while the customer enters the code. Availability is checked at confirmation; if the slot has filled, the customer picks another time without retyping details.

### Cancellation
- Only the customer who made the booking can cancel it, and only before it starts. Cancellation locks the slot, then the booking, in the same order as booking does. While holding the slot lock it also lowers a capacity that is still above the business limit.
- Repeating a cancellation has no effect. The seat is freed because only confirmed bookings are counted.

## Overbooking protection

`BookSlot` runs one short READ COMMITTED transaction:

1. `SELECT … FOR UPDATE` on the slot row.
2. Revalidate that it is open and in the future. `is_open` changes only under this same lock, so it is the current schedule eligibility.
3. Count confirmed bookings **in a separate statement after the lock is acquired**, so it sees rows committed while waiting.
4. Reject if the count has reached capacity; otherwise insert the booking and its `webhook_deliveries` row.
5. Commit, then dispatch the webhook job.

Two customers and the last seat:

```mermaid
sequenceDiagram
    participant A as Customer A
    participant DB as PostgreSQL
    participant B as Customer B
    A->>DB: SELECT slot FOR UPDATE
    DB-->>A: locked
    B->>DB: SELECT slot FOR UPDATE
    Note over B,DB: waits for A
    A->>DB: count confirmed bookings: 0 of 1
    A->>DB: INSERT booking and webhook delivery
    A->>DB: COMMIT
    DB-->>B: locked
    B->>DB: count confirmed bookings: 1 of 1
    B->>DB: ROLLBACK
    Note over B: "No free seats", picks another time
    A->>A: dispatch webhook job
```

Seats are counted rather than kept in a counter column, so there is no second value to drift. The partial unique index is a second guard against duplicate submissions. Schedule synchronization takes the same slot locks, so neither capacity nor eligibility can change during a booking.

### Lock order

| Operation | Locks, in order |
|---|---|
| Schedule save, synchronization | business, then its slots by `id` |
| Booking | slot |
| Cancellation | slot, then booking; synchronization runs only after commit |
| Registration | user |
| Webhook attempt | delivery |

Booking and cancellation read the business without locking it, so no cycle is possible. A schedule save updates the business row it has just locked, never a copy loaded earlier. `tests/Concurrency` contains a test that fails if any of the business, slot, user or delivery locks is removed.

## Webhook

- `booking.created` is sent as a JSON POST to one URL from `WEBHOOK_URL`. A fixed URL also avoids server-side requests to addresses supplied by users.
- The payload is saved with the booking: event, event ID, booking ID, business, customer name and phone, `starts_at` (UTC) and timezone.
- Headers: `X-Slotly-Event-Id` (UUID) and `X-Slotly-Signature` (HMAC-SHA256 of the raw body).
- The delivery row is inserted in the booking transaction; the job is dispatched after commit.

```mermaid
stateDiagram-v2
    [*] --> pending: saved with the booking
    pending --> sending: job claims the row, sets the next attempt time
    sending --> delivered: 2xx
    sending --> pending: error or worker died, attempts left
    sending --> failed: fifth attempt failed
    delivered --> [*]
    failed --> [*]
    note right of pending
        Dispatched after commit.
        Re-queued every minute when due.
    end note
    note right of sending
        Not a stored status. The row
        stays pending, so nothing is lost
        if the worker dies.
    end note
```

- **Retry and recovery are one mechanism.** Every pending row has `next_attempt_at`. The job moves it forward before sending. A command running every minute re-queues pending rows whose time has passed. This covers a failed response, a lost dispatch and a worker that died mid-request. While the worker is stopped, each run queues another job for the same delivery; the extra jobs are skipped when it returns.
- There are 5 attempts, about 1, 5, 15 and 60 minutes apart, with a 5-second timeout. Then the delivery is marked `failed`.
- **Delivery is at-least-once.** A receiver can get the same event twice, for example if its response is lost. The event ID is the same on every attempt, so receivers should deduplicate by it.
- The mock receiver is `POST /mock/webhook` in the same application, enabled by a flag. It checks the signature and appends the event to `storage/logs/mock-webhook.log`.

## Authorization

| Area | Access |
|---|---|
| `/`, `/register`, `/login`, `/b/{slug}` | public |
| `/dashboard`, `/schedule` | signed-in business owner, always their own business |
| `/my/bookings` | signed-in user, own bookings only |
| Cancel booking | `BookingPolicy`: the booking's own user |

The owner's business is resolved from the signed-in user, never from a request parameter. The public calendar shows free seats but no customer data.

## Runtime

- Compose services: `db`, `app`, `worker`, `scheduler`. Only `app` runs migrations; the other two wait for it to be healthy.
- `docker compose up --build` works on a clean checkout. Defaults come from `.env.example`, including a demo-only `APP_KEY`, and an optional `.env` overrides them.
- `php artisan serve` with several workers is enough for a demo. It is not a production server.

### Test isolation

Tests use a separate `slotly_test` database. Container environment variables can override `phpunit.xml`, which would point `RefreshDatabase` at demo data. The test config therefore forces both `<env>` and `<server>` values, and the base `TestCase` aborts unless the name is a `_test` database.

## Assumptions

| # | Assumption |
|---|---|
| A1 | One business per user, and one calendar per business |
| A2 | Default timezone is `Europe/Moscow`, chosen on the schedule page from a list of Russian zones |
| A3 | One webhook URL for the whole installation, not one per business |
| A4 | If the business name is empty, the owner's full name is displayed |
| A5 | The calendar link exists from registration but is shown after the first schedule is saved |
| A6 | A signed-in customer skips phone verification when booking |
| A7 | Administrators see upcoming bookings, although the assignment does not explicitly ask for it |
| A8 | Only booking creation sends a webhook; cancellation does not |
