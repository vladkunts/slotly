# Slotly

Online booking for service businesses. An owner sets weekly hours and shares a link; customers pick a time, confirm their phone and get a 60-minute individual or group session. The interface is in Russian.

![Public calendar](docs/screenshots/calendar.png)

| Owner's dashboard | Weekly schedule |
|---|---|
| ![Dashboard](docs/screenshots/dashboard.png) | ![Schedule](docs/screenshots/schedule.png) |
| **Customer's bookings** | **Booking form** |
| ![My bookings](docs/screenshots/my-bookings.png) | ![Booking](docs/screenshots/booking.png) |

<details>
<summary>Home page and mobile</summary>

![Home](docs/screenshots/home.png)

<img src="docs/screenshots/mobile-calendar.png" width="300" alt="Mobile calendar"> <img src="docs/screenshots/mobile-dashboard.png" width="300" alt="Mobile dashboard">

</details>

## Quick start

You need Docker with Compose. Nothing else has to be installed or configured.

```sh
docker compose up --build
```

Open <http://localhost:8000>. If that port is busy, use `APP_PORT=8080 docker compose up --build`.

Defaults are in `.env.example`; to change them, put the values you want to override in `.env`. To stop, run `docker compose down`. Adding `-v` also deletes all data.

## Demo

The confirmation code is always **0000**. An empty database is filled with this data on startup:

| Phone | Who | What to look at |
|---|---|---|
| +7 999 000-00-01 | Анна, owner of a yoga studio (groups of 6) | Group bookings, schedule; she is also a customer of the barbershop |
| +7 999 000-00-02 | Иван, owner of a barbershop (individual) | Bookings in another timezone |
| +7 999 000-00-03 | Мария, customer | Bookings with both businesses, a cancelled one and a past one |

Public calendars: [/b/demo-yoga](http://localhost:8000/b/demo-yoga) and [/b/demo-barber](http://localhost:8000/b/demo-barber).

1. Register a business at `/register`, choose the group format, save the schedule and copy the link.
2. Open the link in a private window and book a time as a new customer.
3. See the booking and its webhook status on the owner's dashboard.
4. Cancel it under «Мои записи»: the time is offered again.
5. Book one time with several customers, lower the limit below that number, then cancel one booking. Nobody loses a seat, and the freed one is not resold while the group is at or above the new limit.

To watch the external system receive bookings:

```sh
docker compose exec app tail -f storage/logs/mock-webhook.log
```

To use another receiver, set `WEBHOOK_URL` in `.env`.

## Stack

| Choice | Why |
|---|---|
| Laravel 13, PHP 8.4 | Validation, queue, scheduler and sessions are built in, which leaves the time for booking rules |
| Livewire 4, Blade, Tailwind CSS 4 | Interactive pages without a separate frontend and API |
| PostgreSQL 18 | Row locks and partial unique indexes enforce the main rules. It also holds the queue, so there is no Redis |
| Pest 5, Pint | Tests run on PostgreSQL, because SQLite cannot show locking errors |
| Docker Compose | One command starts the web app, worker, scheduler and database |

## Architecture

One server-rendered application. Livewire components handle input and display; everything transactional is in five classes in `app/Actions`. The booking and its webhook event are saved together, and a worker delivers the event.

[docs/architecture.md](docs/architecture.md) has the business rules, lock order and diagrams of the [data model](docs/architecture.md#schema), [booking transaction](docs/architecture.md#overbooking-protection) and [webhook lifecycle](docs/architecture.md#webhook).

## Decisions and trade-offs

- **No overbooking.** Booking locks the slot row, rechecks availability, counts bookings and only then inserts. Requests for the same slot wait for each other; other slots are not affected.
- **Slots are stored, not calculated on the fly.** This gives booking a row to lock. The cost is synchronization, which runs on every schedule save and hourly.
- **Schedule changes never cancel bookings.** Removed times are closed, and new times that would overlap an existing booking are not offered.
- **Webhooks survive failures.** An event is retried with the same ID. Delivery is at-least-once, so receivers should deduplicate by `X-Slotly-Event-Id`.
- **One account per phone.** The same person can own a business and be a customer of others.

## Tests

```sh
docker compose exec app php artisan test          # in a separate database
docker compose exec app vendor/bin/pint --test    # code style
```

Result on 2026-12-28: **112 tests passed** (439 assertions), Pint passed.

Concurrency tests run separate PHP processes that compete for real PostgreSQL locks. Removing each protective lock in turn makes at least one test fail; the results are in the [audit](docs/independent-audit.md#verification). The main flows were also checked in Chrome at desktop and mobile sizes.

## Limitations

- **The demo code is not authentication.** Anyone who knows a phone number can sign in as its owner. It works only with `OTP_DEMO_ENABLED=true` and never when `APP_ENV=production`. Real use needs an SMS provider and separate limits per phone and per IP.
- The setup is for demonstration: PHP's built-in server, debug mode, and public demo secrets in `.env.example`.
- The mock receiver logs customer names and phones in plain text.
- There is one webhook URL for the installation, and cancellations are not sent.

Everything the assignment requires is implemented. Natural next steps: real SMS codes, cancellation by the owner, holidays and breaks, rescheduling, reminders, and CI.

## AI tools and time

Claude Code (Claude Opus 5.6) wrote the code, tests and documentation. The author directed the work:

1. **Plan.** The author reviewed, corrected and approved the [plan](docs/implementation-plan.md) and architecture before any code.
2. **Implementation** in stages, each finished with passing tests.
3. **Independent audit** in a new session that treated the code and its documentation as unverified. It found a way past the participant limit and several untested locks. See the [report](docs/independent-audit.md).
4. **Fixes and final check,** with a regression test for each defect in the booking logic.

| Measured session | Time |
|---|---|
| Implementation, 2026-12-24 | 13:48–14:05 |
| Audit fixes, 2026-12-28 | 17:09–17:17 |
| Browser check, interface and documentation, 2026-12-28 | 17:46–18:08 |

**Total time spent:** 1.5 hours, as reported by the author. The table shows the sessions that were measured.
