# Slotly

Online booking MVP for service businesses, built for a CTO test assignment in a strict 180-minute timebox.
Priorities, in order: correctness, simplicity, usability, reproducibility.

- Design, schema and business rules: `docs/architecture.md`
- Stages, acceptance criteria and cut line: `docs/implementation-plan.md`

## Stack

Laravel 13, PHP 8.4, Livewire 4, Blade, Tailwind CSS 4, PostgreSQL 18, database queue, Pest 5, Pint, Docker Compose.

Do not add an SPA, Filament, Redis, microservices, repositories, DTO layers or single-implementation interfaces.
Ask before adding any Composer or npm dependency that is not in the plan.

## Commands

The host PHP is 8.3, so run PHP and Composer in the container.

```sh
docker compose up --build                     # app on http://localhost:8000
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint --test
docker compose exec app tail -f storage/logs/mock-webhook.log   # mock webhook receiver
```

## Conventions

- UI text and validation messages in Russian. Code, comments, commits and technical docs in English.
- Livewire class components in `app/Livewire` handle input and display. Transactional operations live in `app/Actions`.
- Prefer framework features over custom code. Add a class only when it has a caller now.
- Every business rule gets a Pest test in the same stage as the code. Tests run on PostgreSQL, never SQLite.

## Invariants

1. Confirmed bookings for a slot never exceed `slots.capacity`.
2. Bookings are created only through the `BookSlot` action: lock the slot row, then count in a separate query, then insert.
3. All instants are stored in UTC. Convert to the business timezone only for display and slot generation.
4. Phones are normalized to E.164 before any lookup, validation or write.
5. Every Livewire action authorizes on the server. Never trust public properties: use `#[Locked]` for IDs, and take the verified phone from the session.
6. Webhooks are dispatched after commit. A webhook failure never affects a booking.
7. Tests must never touch the demo database (see "Test isolation" in the architecture doc).

## Demo OTP

Code `0000` is a demo stub, not authentication: anyone who knows a phone number can sign in as its owner.
It works only when `OTP_DEMO_ENABLED=true`. Never describe it as production-ready in the UI, README or code.

## Working agreement

- Work stage by stage. A stage is done when its tests and Pint pass.
- If a stage overruns, apply the cut line in the plan rather than lowering correctness.
- Record actual time and AI tool usage for the README. Do not invent figures.
