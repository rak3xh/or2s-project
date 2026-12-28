# Or2S: Online Railway Reservation System

A complete demonstration of railway booking: search trains, choose exact seats, simulate a payment, get a ticket, and cancel it. An admin portal manages everything behind it.

> **Everything here is fictional.** Station names are real places, but times, fares, seats, bookings and payments are invented. Or2S is not connected to Indian Railways, and its tickets are not valid for travel.

![Home page with the journey search](docs/screenshots/home.webp)

## Features

**For passengers**

- Search by station and date, with times, fares and free seats for each class
- Connecting journeys with the fewest changes when no direct train has seats
- Up to six passengers, six quotas, and a seat map with berth preferences
- Simulated payments that succeed or fail, with retry
- Tickets with a PNR and a QR code made locally, printable or saved as PDF from the browser
- Ticket history, PNR lookup and cancellation
- English, Hindi and Bengali, plus voice search in browsers that support it
- A one-click demo that gives each visitor a private, temporary account

**For administrators**

- Dashboard with totals, bookings per day, popular routes and busiest trains
- Trains, classes, fares, stations and timetables with stops along the way
- Bookings by PNR, reference, date or status, with payment and cancellation history
- Users, one-time password reset links, contact messages and a log of every change
- A view-only demonstration of the whole portal for visitors

## Screenshots

| Search results | Connecting journey |
| --- | --- |
| ![Trains with fares and free seats](docs/screenshots/results.webp) | ![A journey with three changes](docs/screenshots/connection.webp) |

| Seat selection | Simulated payment |
| --- | --- |
| ![Seat map of a sleeper coach](docs/screenshots/seats.webp) | ![Payment page with success and failure choices](docs/screenshots/payment.webp) |

| Ticket | My tickets |
| --- | --- |
| ![Ticket with PNR and QR code](docs/screenshots/ticket.webp) | ![List of upcoming tickets](docs/screenshots/tickets.webp) |

| Admin dashboard | Train management |
| --- | --- |
| ![Dashboard with totals and a chart](docs/screenshots/admin-dashboard.webp) | ![List of trains with filters](docs/screenshots/admin-trains.webp) |

| Timetable | Editing times and stops |
| --- | --- |
| ![Timetable list](docs/screenshots/admin-timetable.webp) | ![Timetable form for one train](docs/screenshots/admin-timetable-edit.webp) |

**On a phone**

| Home | Search | Results | Seats | Payment |
| --- | --- | --- | --- | --- |
| ![Home](docs/screenshots/home-phone.webp) | ![Search](docs/screenshots/search-phone.webp) | ![Results](docs/screenshots/results-phone.webp) | ![Seats](docs/screenshots/seats-phone.webp) | ![Payment](docs/screenshots/payment-phone.webp) |

| Ticket | My tickets | Dashboard | Trains | Timetable |
| --- | --- | --- | --- | --- |
| ![Ticket](docs/screenshots/ticket-phone.webp) | ![My tickets](docs/screenshots/tickets-phone.webp) | ![Dashboard](docs/screenshots/admin-dashboard-phone.webp) | ![Trains](docs/screenshots/admin-trains-phone.webp) | ![Timetable](docs/screenshots/admin-timetable-phone.webp) |

## Technology

PHP 8.4 with mysqli, MySQL 8.4 or 9, Apache, HTML, CSS and one plain JavaScript file, in one Docker image. There is no framework, build step, third-party library or outside service. Pages work without JavaScript, apart from voice search, printing from a button and other small aids.

## How it is organised

| Folder | Contents |
| --- | --- |
| `public/` | The pages visitors can open, and `public/admin/` for the portal. The only folder the web server serves |
| `app/` | Shared code: accounts, sessions, trains and route search, bookings, admin changes, layout |
| `app/lang/` | Hindi and Bengali dictionaries |
| `database/migrations/` | Numbered SQL files that build the database. See [database/README.md](database/README.md) |
| `bin/` | Commands to migrate the database and create the admin |
| `docker/`, `railway.json` | Web server, PHP and hosting settings |
| `tests/` | The test suite |

**Route search.** A breadth-first search over the timetable explores journeys with one change before those with two, so the first possible answer has the fewest. Each one is checked for running days, free seats and 30 minutes to 18 hours between trains.

**One seat, one passenger.** A reservation's key is its seat and date, so MySQL refuses a second sale even when two people pay at the same moment. Payment, booking, passengers and seats are saved together or not at all.

**Tickets don't change.** A booking keeps the train name, stations, times and fare it was sold with, whatever an admin edits later.

## Simulated payments

No payment company is involved. The payment page asks you to choose success or failure, and never asks for card, bank or UPI details. Refunds are simulated too, and the admin portal labels every amount as simulated.

## Security

- bcrypt passwords, limited login attempts, and new session IDs at login
- Prepared statements for all input, escaped output, and a token in every form
- A content policy that allows only this site's own scripts and styles
- Tickets found only through their owner, so a guessed PNR opens nothing
- Visitors to the admin demo are stopped in PHP and by a read-only MySQL session
- No Aadhaar, PAN, phone or card numbers are asked for, and MySQL refuses to store Aadhaar or PAN
- Secrets come from environment variables, never from the repository

## Running it locally

You need Docker. These commands create a private network, a database and the website:

```sh
docker build -t or2s .
docker network create or2s
docker run -d --name or2s-db --network or2s -e MYSQL_ROOT_PASSWORD=choose-one -e MYSQL_DATABASE=or2s mysql:8.4
```

Copy `.env.example` to `.env`, which Git ignores, and fill it in. For this setup use `APP_ENV=development`, `DB_HOST=or2s-db`, `DB_NAME=or2s`, `DB_USER=root` and the password you chose. `ADMIN_EMAIL` and `ADMIN_PASSWORD` become your own admin login. Once the database has started:

```sh
docker run --rm --network or2s --env-file .env or2s sh docker/predeploy.sh
docker run -d --name or2s-web --network or2s --env-file .env -p 8080:8080 or2s
```

Open <http://localhost:8080> and choose **Try the demo**, or open `/admin/login.php` for the admin portal.

## Tests

```sh
docker run --rm --network or2s --env-file .env -e HTTP_BASE=http://or2s-web:8080 -v "$PWD:/repo:ro" -w /repo or2s php tests/run.php
```

The suite covers migrations, booking rules, simultaneous payments, access control, the admin portal, translations and the running website. It creates its own temporary databases. GitHub Actions builds the Docker image and runs it on MySQL 8.4 and 9 for each push, with 512 MB of memory for each container, and also checks recovery from a database outage.

## Deployment

The repository is prepared for [Railway](https://railway.com): `railway.json` builds the Docker image, applies migrations before each release and checks `/health.php`. The website needs a MySQL service and the variables named in `.env.example`. Enter `ADMIN_EMAIL` and `ADMIN_PASSWORD` in Railway's own Variables page, and remove the password after the first deployment.

## Limits

- Tickets cover a train's whole route. Stops along the way are shown but cannot be booked separately.
- There is no waiting list, and each train of a connecting journey is its own ticket.
- Or2S sends no email. An admin issues password reset links.
- Demo accounts and their bookings are deleted after a day.
- The admin portal, the technical part of the About page, and station and train names are in English.
- Voice search understands station names spoken in English. Some browsers send speech to their own service.

## Credits

Or2S began as a student project by [rak3xh](https://github.com/rak3xh). The Anek typefaces are used under the SIL Open Font License, included in `public/assets/fonts`.
