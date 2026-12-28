# Slotly

Online booking MVP for service businesses: an owner sets weekly hours and shares a link, and customers book 60-minute individual or group sessions.

Built with Laravel 13, Livewire 4, Tailwind CSS 4 and PostgreSQL 18. The interface is in Russian.

## Run

You need Docker with Compose. Nothing else has to be installed or configured.

```sh
docker compose up --build
```

Open <http://localhost:8000>. If that port is busy, use `APP_PORT=8080 docker compose up --build`.

Settings and their defaults are in `.env.example`. To change them, create a `.env` file with the values you want to override.

```sh
docker compose exec app php artisan test          # tests, in a separate database
docker compose exec app vendor/bin/pint --test    # code style
docker compose down                               # stop, keep data
docker compose down -v                            # stop and delete all data
```

## Demo

The confirmation code is always **0000**. An empty database is filled with this data on startup:

| Phone | Who | What to look at |
|---|---|---|
| +7 999 000-00-01 | Анна, owner of a yoga studio (groups of 6) | Group bookings, schedule; she is also a customer of the barbershop |
| +7 999 000-00-02 | Иван, owner of a barbershop (individual) | Bookings in another timezone |
| +7 999 000-00-03 | Мария, customer | Bookings with both businesses, a cancelled one and a past one |

Public calendars: [/b/demo-yoga](http://localhost:8000/b/demo-yoga) and [/b/demo-barber](http://localhost:8000/b/demo-barber).

Suggested walkthrough:

1. Register a business at `/register`, save the schedule and copy the calendar link.
2. Open the link in a private window and book a time as a new customer.
3. See the booking on the owner's dashboard, with its webhook status.
4. Cancel it under «Мои записи»; the time becomes available again.

To watch the external system receive bookings:

```sh
docker compose exec app tail -f storage/logs/mock-webhook.log
```

To use another receiver, set `WEBHOOK_URL` in `.env`.

## Main decisions

- **No overbooking.** Booking locks the slot row in PostgreSQL, rechecks availability, counts bookings and only then inserts. Tests prove this with separate PHP processes competing for the same lock.
- **Schedule changes never cancel bookings.** Removed times are closed, and new times that would overlap an existing booking are not offered.
- **Webhooks survive failures.** The event is saved in the same transaction as the booking and retried with the same event ID. Delivery is at-least-once, so receivers should deduplicate by `X-Slotly-Event-Id`.
- **One account per phone.** The same person can own a business and be a customer of others.

Details are in [docs/architecture.md](docs/architecture.md). Stages and acceptance criteria are in [docs/implementation-plan.md](docs/implementation-plan.md). A later review and its fixes are in [docs/independent-audit.md](docs/independent-audit.md).

## Limitations

- **The demo code is not authentication.** Anyone who knows a phone number can sign in as its owner. It works only with `OTP_DEMO_ENABLED=true` and never when `APP_ENV=production`. Real use needs an SMS provider.
- The setup is for demonstration: PHP's built-in server, debug mode, and public demo secrets in `.env.example`.
- Code requests are limited per phone and IP pair. Real SMS codes would also need separate limits per phone and per IP.
- The mock receiver logs customer names and phones in plain text.

## Not included

Everything the assignment requires is implemented. Natural next steps: real SMS codes, cancellation by the owner, holidays and breaks, webhook settings per business, a `booking.cancelled` event, rescheduling, reminders, and CI.

## AI tools and time

The code, tests and documentation were written by Claude Code (Claude Opus 5.6), working from a plan the author reviewed, corrected and approved.

Implementation ran on 2026-12-24 from 13:48 to 14:05, including builds, tests and a browser walkthrough. The commit history shows the stages. Fixes after the independent audit, also by Claude Code, ran on 2026-12-28 from 17:09 to 17:17. Planning, the audit itself, and the author's own review time, were not measured and are not included.
