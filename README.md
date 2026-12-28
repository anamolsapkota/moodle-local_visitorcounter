# Visitor counter for Moodle

Shows the number of visitors on every page, including the login page, and gives managers a visitor analytics report.

- **Counter:** total visitors and today's visitors, in a small badge that follows your theme.
- **Visitor analytics:** visits per day, the trend against the previous period, the busiest day and the most viewed courses.
- **Who opened a course:** select a course to see who viewed it, how often and when.
- **Private by design:** the plugin stores one number per day. It does not store IP addresses, user IDs or any other personal data.

It needs no cron and no external service.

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

## Visitor analytics

Site administration > Reports > Visitor analytics

Choose the last 7, 30, 90 or 365 days. The course table can be downloaded as CSV.

Course figures come from Moodle's standard log, so they go back only as far as the site keeps its logs. To change that, go to Site administration > Plugins > Logging > Standard log > Keep logs for. A view is one opening of the course page. Views made with "Log in as" are left out. Hidden courses are listed only for people who may see hidden courses.

| Permission | Allows | Given to |
|---|---|---|
| `local/visitorcounter:viewreport` | Seeing the analytics report | Managers |
| `report/log:view` in the course | Seeing who opened that course | Moodle's own default. Access to the course is also needed, and access to all groups if the course uses separate groups. |

## How visits are counted

- The page loads a 1x1 image, which adds one visit and sets a cookie named `local_visitorcounter`. The cookie holds no identifier and expires after the "Count again after" time.
- Guests and people who have not logged in are counted, as well as logged-in users.
- Known search engine crawlers are not counted. Neither are clients that do not load images, such as uptime monitors.
- A browser that blocks cookies is counted on every page. Two people who share a browser are counted once.
- A new visitor sees the number from before their own visit until they open the next page.

The number is an indication of traffic, not an audited figure.

The counter is hidden in popup, embedded, print, secure (quiz) and maintenance layouts.

## Changing the look

Add CSS for `.local_visitorcounter-badge` in your theme, or override the `local_visitorcounter/counter` template.

## License

[GNU GPL v3 or later](LICENSE). Copyright 2026 Anamol Sapkota.
