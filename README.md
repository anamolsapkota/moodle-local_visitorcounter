# Visitor counter for Moodle

Shows the total number of visitors and today's visitors at the end of every page, including the login page.

    Visitors: 12,345 | Today: 67

It stores one number per day. It does not store IP addresses, user IDs or any other personal data, and it does not need cron.

## Requirements

Moodle 4.5 to 5.3.

## Installation

1. Download the zip from [Releases](https://github.com/anamolsapkota/moodle-local_visitorcounter/releases).
2. Go to Site administration > Plugins > Install plugins, and upload it.
3. Follow the upgrade screen.

To install by hand, copy this folder to `public/local/visitorcounter` on Moodle 5.1 or later, or to `local/visitorcounter` on earlier versions. Then open Site administration.

The counter appears straight away.

## Settings

Site administration > Plugins > Local plugins > Visitor counter

| Setting | Default | Use |
|---|---|---|
| Starting count | 0 | Added to the total. Use it to carry over the number from a previous counter. |
| Count again after | 2 hours | The same browser is counted again only after this much time has passed. |

## How visits are counted

- The page loads a 1x1 image, which adds one visit and sets a cookie named `local_visitorcounter`. The cookie holds no identifier and expires after the "Count again after" time.
- Guests and people who have not logged in are counted, as well as logged-in users.
- Known search engine crawlers are not counted. Neither are clients that do not load images, such as uptime monitors.
- A browser that blocks cookies is counted on every page. Two people who share a browser are counted once.
- A new visitor sees the number from before their own visit until they open the next page.

The number is an indication of traffic, not an audited figure.

The counter is hidden in popup, embedded, print, secure (quiz) and maintenance layouts.

## Changing the look

Add CSS for `.local_visitorcounter` in your theme, or override the `local_visitorcounter/counter` template.

## License

[GNU GPL v3 or later](LICENSE). Copyright 2026 Anamol Sapkota.
