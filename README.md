<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/assets/images/or2s-white.png">
    <img src="docs/or2s-logo-black.png" width="420" alt="OR2S, Online Railway Reservation System">
  </picture>
</p>

<p align="center">
  A complete railway reservation demonstration: search trains, choose exact seats, simulate a payment, get a ticket, and manage it all from an admin portal.
</p>

<p align="center">
  <a href="https://or2s-project-production.up.railway.app"><strong>Open the live demo</strong></a>
  &nbsp;|&nbsp; <a href="https://github.com/rak3xh/or2s-project">GitHub repository</a>
  &nbsp;|&nbsp; <a href="#screenshots">Screenshots</a>
  &nbsp;|&nbsp; <a href="#architecture">Architecture</a>
  &nbsp;|&nbsp; <a href="#running-it-locally">Run it locally</a>
</p>

> **Everything here is fictional.** Station names are real places, but timetables, fares, seats, bookings and payments are invented for demonstration. OR2S is not connected to Indian Railways or any real booking service, and its tickets are not valid for travel.

## About the project

Booking a train looks simple until two people want the same seat, a payment fails half-way, or no direct train exists. OR2S was built to handle those moments properly and to show how.

It began as a student project and was rebuilt in plain PHP and MySQL, without a framework, around correct bookings, security and automated tests. This repository holds the whole application: the passenger site, the admin portal, the database migrations, the tests and the Docker image.

## Try it

No account is needed.

| To explore | Do this |
| --- | --- |
| The passenger site | Open the [home page](https://or2s-project-production.up.railway.app) and choose **Try the demo**. You get a private, temporary account that is deleted after a day |
| The admin portal | Open the [admin login](https://or2s-project-production.up.railway.app/admin/login.php) and choose **Explore the admin portal**. You can see every page but change nothing, and personal details are hidden |

If the site has been idle, the first page may take a few seconds while the hosting wakes up.

## Screenshots

All 21 pictures were taken from the live website on 28 December 2026. Payment and ticket pages are not pictured, because reaching them would have created records on the live site. The demo shows both.

### Finding a train

| Home | Search form |
| --- | --- |
| ![Home page with the journey search](docs/screenshots/live/desktop-home.webp) | ![Search form with two stations filled in](docs/screenshots/live/desktop-train-search.webp) |
| **Search results** | **Connecting journey** |
| ![Direct trains with times, fares and free seats](docs/screenshots/live/desktop-search-results.webp) | ![A journey with three changes of train](docs/screenshots/live/desktop-connecting-journey.webp) |
| **Train schedules** | **A train's route** |
| ![Timetable of all trains](docs/screenshots/live/desktop-train-schedules.webp) | ![Route page of one train with its stops](docs/screenshots/live/desktop-train-route.webp) |

### Booking

| Passenger details | Seat selection |
| --- | --- |
| ![Form for two fictional passengers](docs/screenshots/live/desktop-passenger-details.webp) | ![Seat map of a sleeper coach with two seats chosen](docs/screenshots/live/desktop-seat-selection.webp) |
| **Create an account** | **Log in** |
| ![Registration form](docs/screenshots/live/desktop-register.webp) | ![Login form](docs/screenshots/live/desktop-login.webp) |

### Admin portal

These show the view-only demonstration.

| Admin login | Trains |
| --- | --- |
| ![Admin login with the demonstration button](docs/screenshots/live/desktop-admin-login.webp) | ![List of trains with filters](docs/screenshots/live/desktop-admin-trains.webp) |
| **Timetable and stops** | |
| ![Times, running days and stops of one train](docs/screenshots/live/desktop-admin-timetable.webp) | |

### About the site

| How it works | About | Contact |
| --- | --- | --- |
| ![Home page sections from search to ticket](docs/screenshots/live/desktop-home-sections.webp) | ![About page](docs/screenshots/live/desktop-about.webp) | ![Contact form](docs/screenshots/live/desktop-contact.webp) |

### On a phone

| Home | Results | Seats | Hindi | Admin dashboard |
| --- | --- | --- | --- | --- |
| ![Home page on a phone](docs/screenshots/live/mobile-home.webp) | ![Search results on a phone](docs/screenshots/live/mobile-search-results.webp) | ![Seat map on a phone](docs/screenshots/live/mobile-seat-selection.webp) | ![Menu and timetable in Hindi on a phone](docs/screenshots/live/mobile-navigation-hindi.webp) | ![Admin dashboard on a phone](docs/screenshots/live/mobile-admin-dashboard.webp) |

## Features

**Passengers**

- **Accounts:** registration, login, and a one-click demo account
- **Search:** trains by station and date, with times, fares and free seats in each class, and public schedules with each train's stops
- **Connecting journeys:** the route with the fewest changes when no direct train has seats
- **Booking:** up to six passengers, six quotas, berth preferences and a seat map
- **Simulated payment:** choose success or failure, and retry after a failure
- **Tickets:** a PNR, a QR code made on the server, and a layout for printing or saving as PDF
- **My tickets:** booking history, PNR lookup and cancellation with a simulated refund
- **Languages:** English, Hindi and Bengali
- **Voice search:** in browsers that support it, with typing always available

**Administrators**

- **Dashboard:** totals, bookings per day, popular routes and busiest trains
- **Management:** trains, classes, fares, stations, timetables and stops
- **Bookings:** search by PNR, reference, date or status
- **Users and messages:** disabling accounts, one-time password reset links, and messages from the contact page
- **Audit log:** a record of each change made in the portal

## Technology

| Part | Used |
| --- | --- |
| Server | PHP 8.4 with mysqli, on Apache |
| Database | MySQL 8.4 or 9, InnoDB |
| Pages | HTML, CSS and one plain JavaScript file |
| Packaging | Docker, one image |
| Hosting | Railway |
| Tests | PHP test suite and GitHub Actions |

There is no framework, build step or outside service. Forms work without JavaScript.

## Architecture

```mermaid
flowchart LR
    Browser -->|HTTPS| Apache
    subgraph Image [Docker image]
        Apache --> Pages["public/ pages"]
        Pages --> Shared["app/ shared code"]
    end
    Shared -->|prepared statements| MySQL[(MySQL)]
    Migrate["bin/migrate.php, before each release"] --> MySQL
```

- **One seat, one passenger.** A reservation's key is its seat and date, so MySQL refuses a second sale even when two people pay at the same moment. Payment, booking, passengers and seats are saved together or not at all.
- **Fewest changes first.** A breadth-first search explores journeys with one change before those with two. Each is checked for running days, free seats, and 30 minutes to 18 hours between trains.
- **Tickets don't change.** A booking keeps the train name, stations, times and fare it was sold with, whatever an admin edits later.
- **View-only means view-only.** Changes from the admin demonstration are refused by PHP and by a read-only MySQL session.

### Project structure

| Path | Contents |
| --- | --- |
| `public/` | Pages, styles, script and images. The only folder the web server serves |
| `public/admin/` | The admin portal |
| `app/` | Shared code: accounts, sessions, route search, bookings, admin changes, layout |
| `app/lang/` | Hindi and Bengali dictionaries |
| `database/migrations/` | Numbered SQL files that build the database |
| `bin/` | Commands that migrate the database and create the admin |
| `docker/` | Apache, PHP and release settings |
| `tests/` | The test suite |
| `docs/` | Pictures for this page |

## Database and migrations

Seven numbered SQL files build the database and add the fictional data. `php bin/migrate.php` applies the pending ones in order and records each with a checksum. A file is never edited after it has been applied, and the runner refuses to continue if one was. See [database/README.md](database/README.md) for what each file does.

## Running it locally

### Settings

Copy `.env.example` to `.env`, which Git ignores, and fill it in. Use your own values, and never commit them.

| Variable | Purpose | Example |
| --- | --- | --- |
| `APP_ENV` | `development` or `production` | `development` |
| `APP_URL` | Public address, used in password reset links | `http://localhost:8080` |
| `APP_TIMEZONE` | Time zone | `Asia/Kolkata` |
| `DB_HOST` | Database host | `127.0.0.1` |
| `DB_PORT` | Database port | `3306` |
| `DB_NAME` | Database name | `or2s` |
| `DB_USER` | Database user | `your-database-user` |
| `DB_PASSWORD` | Database password | `your-database-password` |
| `ADMIN_EMAIL` | Your admin login | `you@example.com` |
| `ADMIN_PASSWORD` | Your admin password, 12 to 72 characters | `choose-a-long-password` |

### With Docker

```sh
docker build -t or2s .
docker network create or2s
docker run -d --name or2s-db --network or2s -e MYSQL_ROOT_PASSWORD=choose-one -e MYSQL_DATABASE=or2s mysql:8.4
```

In `.env`, use `DB_HOST=or2s-db`, `DB_USER=root` and the password you chose. Once the database has started:

```sh
docker run --rm --network or2s --env-file .env or2s sh docker/predeploy.sh
docker run -d --name or2s-web --network or2s --env-file .env -p 8080:8080 or2s
```

### Without Docker

You need PHP 8.4 with the mysqli extension, and MySQL 8.4 or 9 with an empty database.

```sh
php bin/migrate.php
php bin/create-admin.php
php -S localhost:8080 -t public
```

Either way, open <http://localhost:8080> for the passenger site and <http://localhost:8080/admin/login.php> for the admin portal.

## Tests

With the Docker setup above running:

```sh
docker run --rm --network or2s --env-file .env -e HTTP_BASE=http://or2s-web:8080 -v "$PWD:/repo:ro" -w /repo or2s php tests/run.php
```

The suite covers migrations, booking rules, simultaneous payments, access control, the admin portal, translations and the running website. It creates and removes its own temporary databases.

On 28 December 2026, all 95 tests passed locally on MySQL 8.4.13 and on MySQL 9.6.0. The checks of Apache's own rules need the Docker image and were skipped in that run. The [GitHub Actions workflow](.github/workflows/tests.yml) is set up to build the image, run the suite on MySQL 8.4 and 9, and check recovery from a database outage on every push.

## Deployment

The live demo runs on [Railway](https://railway.com) as one Docker service and one MySQL service. To run your own copy:

1. Create a MySQL service and a service from this repository. Railway builds the `Dockerfile`.
2. Add the variables listed above to the website service, with `APP_ENV=production`. Link the `DB_*` values to the MySQL service instead of copying them.
3. In the service settings, set the pre-deploy command to `sh docker/predeploy.sh` and the health check path to `/health.php`. New Railway services do not read these from `railway.json`.
4. Deploy, log in to the admin portal, then remove `ADMIN_PASSWORD` from the variables.

## Security

- Passwords are stored as bcrypt hashes, and login attempts are limited
- Input goes through prepared statements, output is escaped, and forms carry a token against forged requests
- A content security policy allows only this site's own scripts and styles
- Tickets are found through their owner, so a guessed PNR opens nothing
- No Aadhaar, PAN, phone or card number is asked for, and MySQL refuses to store Aadhaar or PAN
- Secrets come from environment variables

To report a problem, see [SECURITY.md](SECURITY.md).

## Limits of the demonstration

- Payments and refunds are simulated. No payment company is involved and no money moves.
- Tickets cover a train's whole route. Stops along the way are shown but cannot be booked separately.
- There is no waiting list, and each train of a connecting journey is its own ticket.
- OR2S sends no email. An admin issues password reset links.
- Demo accounts and their bookings are deleted after a day.
- The admin portal, the technical part of the About page, and station and train names are in English.
- Voice search expects station names in English, and some browsers send speech to their own service.

## Possible improvements

- Booking between stops along a route
- One ticket for a whole connecting journey
- A waiting list for full trains
- A review of the Hindi and Bengali text by native speakers

## Credits and licence

Created by [rak3xh](https://github.com/rak3xh). See [CONTRIBUTING.md](CONTRIBUTING.md) to take part. The code is under the [Apache License 2.0](LICENSE). The Anek typefaces are under the SIL Open Font License, included in `public/assets/fonts`.
