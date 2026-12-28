# Independent technical audit

Audit: 2026-12-24, commit `bb6d6b2`. Fixes: 2026-12-28, branch `audit-fixes`.

The status section below is current. The sections after it are the original audit; its line numbers and counts refer to `bb6d6b2`.

## Resolution status

| Finding | Status | What was done |
|---|---|---|
| H1 participant limit | **Fixed** | Cancellation lowers the slot's capacity under the same lock. Tested for limits below, equal to and above the booked count, and in a race |
| M1 parallel schedule saves | **Fixed** | The save updates the row it locked. Tested with two parallel saves, and with a save that starts while another is uncommitted |
| M2 total time | **Fixed** | The README gives the author's total |
| M3 untested locks | **Fixed** | Every lock in the table, and `#[Locked]`, now has a test that fails without it |
| L1 repeated queue jobs | **Deferred** | Harmless. A uniqueness lock would outlive a lost job and delay its recovery. Documented in the architecture |
| L2 `+8 9XX` numbers | **Fixed** | Resolves to `+7`. Japanese, Vietnamese and Hong Kong numbers are tested to stay unchanged |
| L3 parallel registration | **Fixed** | Moved to the `RegisterBusiness` action, which locks the user row |
| L4 history limit | **Fixed** | 20 per page, with buttons for newer and older |
| L5 receiver address | **Fixed** | Owners see only the status |
| L6 restart policy | **Fixed** | All four services restart |
| L7 code limits | **Deferred** | Irrelevant while the code is public. The misleading comment is corrected and the README lists the limitation |
| L8 leftovers | **Fixed** | Unused code removed, weak test rewritten |
| N1 hidden test crashes | **Fixed** | New, see below |
| N2 missed slot refresh | **Fixed** | New, see below |

### Found while fixing

**N1. Medium: concurrency tests could not see a crashed worker.** Laravel's exception handler ends the process with code 0, so the check for a successful exit always passed. Two mutants (no lock in schedule save, no lock in registration) survived until this was corrected. Workers now exit with code 1.

**N2. Low: the slot refresh was missed when the host was asleep.** It ran only at 00:00 UTC. The demo stack was up for four days and had received no new slots, which shortens the booking window by a day each time. It now runs hourly; repeating it is safe.

**Correction to the audit.** M3 cited "six parallel jobs made one attempt" as evidence for the delivery lock. That was weak: the attempt counter shows 1 even without the lock. The new test counts requests actually sent.

### Verification

- 110 tests passed (428 assertions) after the fixes, in the rebuilt demo container. Pint passed. Current results are in the README.
- The new regression tests fail against the original code for H1, M1 and L2. L3 is shown by the mutation below. L4 and L5 were tested only on the fixed code.
- The concurrency suite passed nine more times in a row, three copies at a time.
- Mutation results, one change at a time:

| Removed or reverted | Failing tests |
|---|---|
| Slot lock in `BookSlot` | 5 |
| Business lock in `SyncSlots` | 1 |
| Slot lock in `SyncSlots` | 2 |
| Slot and booking locks in `CancelBooking` | 1 |
| Row lock in `DeliverWebhook` | 1 |
| Business lock in `SaveSchedule` | 2 |
| Fresh row in `SaveSchedule` (original M1) | 2 |
| User lock in `RegisterBusiness` | 1 |
| `#[Locked]` in `PublicCalendar` | 2 |

## Original executive summary

**Verdict: a strong MVP. Fix one High defect before submitting.**

All functional requirements are implemented, and the design suits the size of the problem. The main risk, parallel overbooking, is handled correctly and tested with real processes. The code is small, and authorization is enforced on the server.

There is one way past the owner's participant limit. After the owner lowers the limit, a cancelled seat can be sold again above the new limit (H1). It needs no concurrency and is easy to show in a demo.

| Severity | Count | Findings |
|---|---|---|
| Critical | 0 | |
| High | 1 | H1 participant limit exceeded after it is lowered |
| Medium | 3 | M1 parallel schedule saves mix settings; M2 total time spent is not reported; M3 three important locks have no test |
| Low | 8 | L1–L8 |

Recommended before submission: H1, M1, M2 and a regression test for each code fix. H1 and M1 are small changes; both were tried in a separate copy, where the reproductions passed and all 88 existing tests stayed green. The rest can be raised in the discussion as known limits.

## How this was checked

- Read the assignment PDF, then all application code, migrations, views, configuration and tests.
- Ran the 88 tests (326 assertions), Pint, `composer audit` and `npm audit`: all clean.
- Cloned the repository and ran `docker compose up --build` as a separate project. It started, seeded and delivered webhooks with no manual steps. Docker layers were cached, so a cold build was not measured.
- Reproduced suspected defects with extra tests in that clone, using separate PHP processes for races.
- Removed locks and checks one at a time ("mutants") to see whether the existing tests notice.

Not covered: a manual browser walkthrough, load testing, and daylight saving time at runtime (reviewed by reading only).

## 1. Requirements compliance

| Assignment requirement | Status | Evidence |
|---|---|---|
| 1. Register with name, surname, phone, optional business name | Done | `app/Livewire/Register.php:43-71` |
| 1. Phone login with code 0000 | Done | `app/Livewire/Login.php:22`, `app/Services/PhoneVerification.php:45` |
| 2. Working days, hours, format | Done | `app/Livewire/Schedule.php:56-122` |
| 2. Individual and group formats with a maximum | Done | `app/Livewire/Schedule.php:62,69` |
| 2. Fixed 60 minutes | Done | `app/Models/Slot.php:21` |
| 2. Unique calendar link after setup | Done | `app/Models/Business.php:24`, `app/Livewire/Schedule.php:149` |
| 3. View schedule, choose a time, book with name and phone | Done | `app/Livewire/PublicCalendar.php` |
| 3. Never exceed the participant limit | **Partial** | Holds under parallel booking; fails after the limit is lowered (H1) |
| 4. See all own bookings across businesses | **Mostly** | Works, but history stops at 50 rows (L4) |
| 4. Cancel, and the seat becomes available | Done | `app/Actions/CancelBooking.php` |
| 5. Webhook on booking creation | Done | `app/Actions/BookSlot.php:45-91`, `app/Jobs/DeliverWebhook.php` |
| 7. Source, demo, run instructions | Done | Clean-clone start verified |
| 7. AI tools and actual time spent | **Partial** | Tools are listed; total time is not (M2) |

## 2. Findings

### H1. High: a cancelled seat can be resold above the owner's limit

**Where:** `app/Actions/CancelBooking.php:31-40`, `app/Actions/SyncSlots.php:53`

**Problem.** When the limit is lowered below the number already booked, `SyncSlots` sets the slot's capacity to the booked count so that nobody loses a seat. This is sensible. However, cancelling does not lower that capacity again, because `CancelBooking` resynchronizes only closed slots. The freed seat goes on sale although the slot is still at or over the current limit.

`docs/architecture.md` says such a slot "is full". That stops being true at the first cancellation.

**Reproduced:**
1. Group limit 5; three customers book one slot.
2. The owner switches to individual (limit 1). Slot capacity becomes 3.
3. One customer cancels, leaving two booked.
4. A new customer books. **Accepted: three people in an individual slot.**

The daily synchronization would correct the capacity if it ran between steps 3 and 4. After step 4 it keeps capacity at 3.

**Fix** (tried). In the cancellation transaction, after the status update, while the slot is still locked:

```php
if ($slot->capacity > $slot->business->capacity) {
    $slot->update(['capacity' => max($slot->business->capacity, $slot->confirmedBookings()->count())]);
}
```

With this, step 4 is rejected with "no free seats".

### M1. Medium: parallel schedule saves can combine settings from both

**Where:** `app/Actions/SaveSchedule.php:16-18`

**Problem.** The code locks the business row but discards the fresh copy and updates `$business`, which was loaded before the lock. Eloquent writes only fields that differ from that stale copy. If another save committed in between, a field that looks unchanged is silently skipped.

**Reproduced** in 3 of 8 races between real processes: one save asked for limit 1 from 09:00, the other for limit 5 from 10:00, and the result was limit 5 from 09:00. Timezone is affected in the same way. It requires two nearly simultaneous saves, such as a double submit or two devices.

**Fix** (tried; 0 of 8 races mixed): `$business = Business::lockForUpdate()->findOrFail($business->id);`

### M2. Medium: the total time spent is not reported

**Where:** `README.md`, "AI tools and time"

**Problem.** The assignment asks for the time actually spent. The README gives 17 minutes of implementation and says that planning and review "were not measured". That is honest, but it does not answer the question and invites it at the meeting.

**Fix.** The author should add their own estimate for planning and review, labelled as an estimate.

### M3. Medium: three important locks can be removed without failing a test

**Where:** `tests/Concurrency/ConcurrencyTest.php`

The tests do catch removal of the `BookSlot` lock (4 failures), the cancellation locks (1) and the cancellation authorization check (2). These mutants survived all 88 tests:

| Removed | Location | Effect |
|---|---|---|
| Slot lock during synchronization | `app/Actions/SyncSlots.php:30` | **Confirmed corruption:** 2 bookings in a slot of capacity 1, and an open time overlapping a booked one |
| Business lock in schedule save | `app/Actions/SaveSchedule.php:16` | Not tested separately |
| Row lock when claiming a delivery | `app/Jobs/DeliverWebhook.php:74` | Not tested separately; duplicate sends are possible in principle |
| Business lock in synchronization | `app/Actions/SyncSlots.php:24` | The unique index still prevents duplicate slots |
| `#[Locked]` on the calendar's IDs | `app/Livewire/PublicCalendar.php:21,27` | Limited: `BookSlot` checks availability again |

**The current code is correct** in the first case and for parallel delivery: a schedule save waited for an unfinished booking, and six parallel jobs made one attempt. The gap is protection against future changes.

**Fix.** Add one test that saves a schedule while a booking transaction is open, and one that runs the same delivery in parallel.

### L1. Low: a stopped worker makes the queue grow every minute

**Where:** `routes/console.php:15-22`

Due deliveries are queued again each minute without marking them as queued. After 10 runs with no worker, one delivery had 11 jobs. The extra jobs do nothing harmful, because the claim step skips them, but a long outage adds up to 500 rows a minute.

**Fix.** Make `DeliverWebhook` unique by delivery ID (`ShouldBeUnique`) with a short expiry.

### L2. Low: `+8 (999) 123-45-67` becomes a different account

**Where:** `app/Support/Phone.php:22-34`

This common Russian typing mistake is accepted as `+89991234567`, not `+79991234567`. The customer gets a second account and does not see earlier bookings.

**Fix.** Treat `+8` followed by 10 digits starting with 9 as `+7`, or reject it with a message.

### L3. Low: simultaneous registration for one account can return a server error

**Where:** `app/Livewire/Register.php:55-58`

Two requests can both find no business and both insert one. The unique index protects the data, but the losing request gets an unhandled `UniqueConstraintViolationException`. Reproduced by running the same statements in two processes, not through the browser.

**Fix.** Lock the user row before the check, or use `createOrFirst`.

### L4. Low: customer history silently stops at 50 rows

**Where:** `app/Livewire/MyBookings.php:15,45`

With 55 cancelled bookings, 50 were shown and nothing said there were more. The assignment says "all". Upcoming bookings are not limited.

**Fix.** Paginate, or say that the latest 50 are shown.

### L5. Low: business owners can see the internal webhook address

**Where:** `resources/views/livewire/dashboard.blade.php:27`

The raw connection error is placed in a tooltip, including the host, port and path of the installation-wide receiver. The query string was not included in the recorded error.

**Fix.** Show only the status; keep the error in the database.

### L6. Low: the application does not restart with Docker

**Where:** `compose.yaml:11,27`

`worker` and `scheduler` have `restart: unless-stopped`; `app` and `db` do not. After a Docker restart the first two come back without a database.

**Fix.** Use the same policy for all four services.

### L7. Low: code limits would not be enough for real SMS

**Where:** `app/Services/PhoneVerification.php:12-13,80-83`

Limits are per phone and IP together. In a test, 20 addresses made 100 guesses against one phone, and one address requested codes for 100 phones. This does not matter while the code is public, but the class comment says the limits "would stay the same" with a real provider.

**Fix.** Correct the comment now. Add separate per-phone and per-IP limits when real codes are introduced.

### L8. Low: small leftovers

- `app/Models/Booking.php:39`: `isCancellable()` is never called.
- `app/Http/Controllers/Controller.php`: nothing extends it.
- `lang/ru/validation.php:7,8,10,22`: unused messages.
- `tests/Concurrency/ConcurrencyTest.php:86-99`: the title says "exactly one seat", but the test accepts 1 or 2 bookings and ignores the process results.

**Fix.** Delete the unused code; rename the test or check the results.

## 3. Assessment by area

**Architecture: good.** Transactional work is in four small actions and Livewire handles input. Counting bookings instead of storing a counter, and deriving the format from capacity, both remove a source of drift. Database constraints back up the main rules. There is no unnecessary abstraction.

**Concurrency: good, except M1.** Booking and cancellation lock the slot first; synchronization locks the business, then slots in ID order. Booking never locks the business row, and cancellation synchronizes only after committing, so no lock cycle was found. Counting in a separate query after the lock is correct for READ COMMITTED. A random stress run showed no violations or deadlocks, but it also missed deliberately removed locks, so this conclusion rests on the targeted tests and code reading.

**Security: good for a demo.** Business and booking access is resolved from the signed-in user, and cancellation uses a policy. The session is regenerated at login, codes expire, the verified phone comes from the session, output is escaped, and CSRF protection is disabled only for the signed mock receiver. No IDOR, XSS or mass-assignment problem was found.

**Time and schedule rules: good.** Instants are UTC and slots are built from local dates. All offered timezones are Russian and have no clock changes. By reading, a clock change in another zone would not create duplicate or overlapping slots.

**Webhooks: good.** The event is saved with the booking, keeps one ID and body, is retried up to five times and recovers from a lost job. Delivery is at-least-once, as documented.

**Tests: good, except M3.** They use PostgreSQL and mostly check outcomes. Mocking is limited to the network, one logger and one queue failure. The race tests make processes truly compete.

**Performance: good for this size.** Query counts did not change between 2 and 20 slots: 4 for the calendar, 7 for the dashboard, 6 for customer bookings. Lists are limited by the 28-day horizon. No missing index was found.

**Operations: good for a demo.** Clean start, health checks and test isolation work.

## 4. Acceptable MVP trade-offs

These are deliberate and mostly documented; they are not defects.

- Public code 0000, debug mode, a public `APP_KEY`, and PHP's development server. Do not expose this setup to the internet.
- One webhook URL, and no event for cancellation.
- One interval per weekday, and no holidays or cancellation by the owner.
- Removed times keep their bookings and may block overlapping new times.
- Changing the timezone keeps existing bookings at the same instant, so their displayed local time changes.
- The latest verified name replaces the earlier one.

## 5. Optional production improvements

Real SMS verification, a timestamp in the webhook signature, manual resend of failed deliveries, retention rules for personal data in webhook payloads, a production web server, CI and monitoring.

## 6. Suggested order

1. H1 with a regression test.
2. M1 with a regression test.
3. M2: add the author's time estimate.
4. The two concurrency tests from M3.
5. L2, L4, L6 and L8, which are small.
6. Leave L1, L3, L5 and L7 as known limits if time is short.
