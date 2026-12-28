# Implementation plan

Timebox: 180 minutes in total, including planning, review and the demo check.

The estimates below are for Claude Code doing the work, including image builds and test runs: about 45 minutes in all. They were made before implementation. The rest of the timebox is for technical review, manual testing and fixes.

## Checklist

Implementation ran on 2026-12-24 from 13:48 to 14:05 (local time).

- [x] 0. Bootstrap
- [x] 1. Domain model
- [x] 2. Registration and login
- [x] 3. Schedule and slots
- [x] 4. Public calendar and booking
- [x] 5. Customer account and dashboard
- [x] 6. Webhook
- [x] 7. Hardening and delivery
- [x] 8. Fixes after the [independent audit](independent-audit.md) (2026-12-28)
- [x] 9. Browser walkthrough, interface polish and submission (2026-12-28)

## Stages

Priorities: **P0** is required by the assignment, **P1** makes the submission solid, **P2** is a stretch item.

### 0. Bootstrap (P0, ~10 min)
- Laravel skeleton, Livewire, Tailwind, Pest and Pint; Dockerfile, Compose file and test database.
- `git init`, with one commit per stage.
- **Done when:** a clean `docker compose up --build` serves a page on port 8000, and one Pest test passes against `slotly_test`.

### 1. Domain model (P0, ~3 min)
- Migrations with all constraints, models, factories and phone normalization.
- **Done when:** tests cover phone formats, unique phones, and the duplicate-booking index.

### 2. Registration and login (P0, ~4 min)
- Phone and code flow, registration, login, logout, rate limiting, demo notice.
- **Done when:** criteria 1–3 pass.

### 3. Schedule and slots (P0, ~5 min)
- Schedule page, slot synchronization, scheduled command, calendar link with a copy button.
- **Done when:** criteria 4–7 pass.

### 4. Public calendar and booking (P0, ~6 min)
- Date and time picker, customer form, code step, `BookSlot`, confirmation.
- **Done when:** criteria 8–12 pass, including the parallel-process test.

### 5. Customer account and dashboard (P0, ~3 min)
- Bookings across businesses, cancellation, and the administrator's list of upcoming bookings.
- **Done when:** criteria 13–16 pass.

### 6. Webhook (P0, ~4 min)
- Delivery record, queued job with retries, recovery of pending deliveries, signature, mock receiver, delivery status on the dashboard.
- **Done when:** criteria 17–19 pass and a real booking appears in the mock receiver's log.

### 7. Hardening and delivery (P1, ~10 min)
- Demo seeder (P0, never cut), mobile layout check, full walkthrough in a browser, clean-checkout run.
- `README.md`: how to run, demo script, decisions, limitations, remaining work, AI tools and actual time spent.
- **Done when:** criteria 20–21 pass.

### Stretch (P2)
Only after stage 7: a CI workflow.

## Cut line

- **If stage 4 is not finished by minute 110,** drop all P2 work and visual polish.
- **At minute 150,** stop adding features. Use the remaining time for the clean run and README.
- **Never cut:** slot locking, its concurrency test, server-side authorization, seed data, or run instructions.
- Anything unfinished is listed in the README, as the assignment asks.

## Acceptance criteria

**Registration and login**
1. An administrator registers with first name, last name, phone and an optional business name, using code `0000`.
2. `8 (999) 123-45-67` and `+79991234567` sign in to the same account.
3. A wrong code does not sign in or create a user, and repeated attempts are limited. With `OTP_DEMO_ENABLED=false`, `0000` is rejected.

**Schedule**
4. The administrator sets working days, hours, timezone and individual or group format with a maximum size.
5. Working hours 09:30–12:30 produce exactly three slots, at the correct UTC instants for the timezone.
6. Saving the same schedule twice creates no duplicates.
7. Changing the schedule or reducing capacity preserves existing bookings, and removed times can no longer be booked. A seat freed by a cancellation is not offered while bookings are at or above the reduced capacity.

**Booking**
8. A visitor opens the unique link and sees only future times with free seats, in the business timezone.
9. The visitor books with a name, phone and code `0000`, and sees a confirmation.
10. An individual slot accepts one booking, and a group slot of N accepts exactly N.
11. When more parallel processes than seats book the same slot, exactly `capacity` of them succeed.
12. The same user cannot hold two confirmed bookings for one slot. Past and closed slots are rejected on the server.

**Customer account**
13. A customer sees their bookings with different businesses in one list.
14. Cancelling frees the seat immediately, and another customer can book it.
15. A user cannot cancel someone else's booking, even with a crafted request.
16. An administrator sees only their own business's schedule and bookings.

**Webhook**
17. Each booking creates one delivery with the documented payload and a valid signature.
18. A failing receiver does not affect the booking; it is retried with the same event ID and finally marked `failed`. A delivery whose dispatch was lost is recovered.
19. A rejected booking creates no delivery.

**Delivery**
20. On a clean checkout, `docker compose up --build` is the only command needed.
21. All tests and Pint pass inside the container.

## Non-goals

- Real SMS delivery or production-grade authentication
- Several businesses, employees, services or locations per user
- Breaks within a day, holidays, one-off exceptions, or variable duration
- Rescheduling, waiting lists, payments, reminders, or cancellation by the administrator
- Webhook settings in the UI, or events other than `booking.created`
- Localization beyond Russian, production deployment, monitoring

## Confirmed decisions

1. One business per owner. Owners can also be customers of other businesses.
2. One webhook URL for the installation, set by environment variable.
3. One interval per weekday, with any start time.
