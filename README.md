# Visitor counter for Moodle

Shows the number of visitors on every page, including the login page, and gives managers a visitor analytics report.

- **Counter:** total visitors and today's visitors, in a small badge that follows your theme.
- **Visitor analytics:** visits per day, the trend against the previous period, the busiest day and the most viewed courses.
- **Compare groups:** members, active people and course views for each cohort, profile field value or course category.
- **Who opened a course:** select a course to see who viewed it, how often and when, and who has not opened it.
- **Print and CSV:** save the report as PDF, or download any table.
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
| Groupings in the report | Cohort | What the report can be grouped by. |
| Group by at first | Cohort | The grouping shown when the report is opened. |

## Visitor analytics

Site administration > Reports > Visitor analytics

Choose the last 7, 30, 90 or 365 days. Every table can be downloaded as CSV, and the page can be printed or saved as PDF.

Course figures come from Moodle's standard log, so they go back only as far as the site keeps its logs. To change that, go to Site administration > Plugins > Logging > Standard log > Keep logs for. A view is one opening of the course page. Views made with "Log in as" are left out. Hidden courses are listed only for people who may see hidden courses.

### Groups

Group people by cohort, institution, department, city, country, or a custom profile field of the menu, checkbox or short text type. Group courses by category. Select a group to narrow the whole report to it.

- Active means opened at least one course in the period.
- Suspended, deleted and unconfirmed accounts are not counted as members.
- Text that differs only in capitals or in spaces around it is one group. People with no value are under "Not set".
- "Not opened" lists people with an active enrolment in the course.
- Totals are kept for five minutes, so a new visit can take that long to appear.

### Permissions

| Permission | Allows | Given to |
|---|---|---|
| `local/visitorcounter:viewreport` | Seeing the analytics report | Managers |
| `report/log:view` in the course | Seeing who opened that course | Moodle's own default. Access to the course is also needed, and access to all groups if the course uses separate groups. |
| `moodle/course:viewparticipants` in the course, as well as the above | Seeing who has not opened that course | Moodle's own default |
| `moodle/cohort:view` | Grouping by cohort | Moodle's own default |
| `moodle/site:viewuseridentity` | Grouping by institution or department | Moodle's own default |
| `moodle/user:viewhiddendetails` | Grouping by country, or by city as well as the permission below, if the site hides them | Moodle's own default |
| `moodle/user:viewalldetails` | Grouping by city, by a short text field, or by a field that is not visible to everyone | Moodle's own default |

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
