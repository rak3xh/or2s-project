# Or2S database

All railway times, fares and seats here are **fictional demonstration data**.

The original export is not in this repository, because it contains personal details.
`001_baseline.sql` holds the same structure and railway records, with the seeded user and
admin replaced by fictional ones. The tests compare fingerprints of those records with the
original. Set `PRIVATE_DUMP` to a private copy to also check that nothing personal slipped in.

## Migrations

| File | What it does |
| --- | --- |
| `001_baseline.sql` | Original tables and railway records, with fictional accounts |
| `002_accounts.sql` | Correct column types, unique emails, admin roles, demo visitor expiry, sessions, login limits, password resets, contact messages. Refuses Aadhaar and PAN values |
| `003_trains_timetable.sql` | Links trains to stations by ID, clear departure and arrival columns, class codes, seats per train |
| `004_bookings_seats.sql` | Booking ID, PNR, journey and status, passengers, and a rule that a seat is sold once per date |
| `005_demo_data.sql` | Fictional times, fares, seats and 36 invented trains numbered from 99001 |
| `006_payments_references.sql` | Simulated payment records, and a random reference and fare details on each booking |
| `007_admin_portal.sql` | Train and station names kept on each ticket, withdrawn seats, stops along the way, and a log of admin changes |

Nothing is dropped, renamed or emptied. Replaced columns stay and are marked "Retired" in the database.

## Rules

- `php bin/migrate.php` applies pending files in order and records each in `schema_migrations`.
- Never edit a file after it has been applied. Add the next number instead; the runner refuses edited files.
- MySQL cannot undo table changes automatically. If a migration stops part-way, the runner
  refuses to continue until the backup is restored.
- `MIGRATE_TO=1` stops after the baseline so a backup can be taken before the remaining files.

## Tests

`php tests/run.php` creates its own temporary databases and removes only those.
Add names, such as `php tests/run.php booking http`, to run only those files.
GitHub runs it on every push against MySQL 8.4 and 9, inside the production Docker image.
