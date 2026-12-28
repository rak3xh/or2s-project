# Security policy

OR2S is a portfolio demonstration. Its trains, bookings and payments are fictional, no money moves, and it is not connected to any real railway service.

## Supported version

Only the latest commit on `main` is maintained. There are no numbered releases.

## Reporting a problem

Please don't describe a vulnerability in a public issue. Send a short message through the [contact page](https://or2s-project-production.up.railway.app/contact.php), which only the site owner can read, and say how you can be reached. Leave out passwords and personal data.

Include the page or file concerned, the steps to reproduce the problem, and what it allows someone to do. This is a personal project, so there is no guaranteed response time and no reward.

## Testing

Please test on your own copy; the [README](README.md#running-it-locally) explains how to run one. On the live demo, don't run load tests or automated scans, and don't try to reach other visitors' data.

## What the project does

- Stores passwords as bcrypt hashes and limits login attempts
- Uses prepared statements, escaped output and form tokens
- Allows only its own scripts and styles through a content security policy
- Keeps the public admin demonstration read-only in PHP and in its MySQL session
- Reads secrets from environment variables; never commit an `.env` file

Use made-up details in the demo. It never needs identity, card or bank numbers.
