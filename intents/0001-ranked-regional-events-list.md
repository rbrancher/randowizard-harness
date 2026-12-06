---
id: "0001"
title: Public list of all regional events, organized by club and ranked by activity
requested_by: rbrancher
issue: null
final_slice: true
priority: medium
size: M
risk: low
touches:
  - app/Controllers/EventLister.php
  - app/Views/eventful_regions.php
  - app/Models/Region.php
  - app/Models/Event.php
---

## Problem
There is no working public page that shows events across all regions. Each club has its own
page (`regional_events/<ACP club code>`), but a rider or organizer has to know the code to find it.
The existing cross-region page, `EventLister::eventful_regions()`, only lists clubs with a total
event count in state/name order, and it currently returns HTTP 500 on randonneuring.org.

## User story
As a rider or organizer, I want one public page listing every club's events, with the most active
clubs first, so that I can see where rides are coming up without knowing each club's ACP code.

## Acceptance criteria
Definitions used below, evaluated against the current time in the event's own timezone:
- An event **counts** unless its status contains `hidden`, `canceled` or `suspended`.
- **Upcoming:** a counted event whose start is in the future, or that is underway (`isUnderwayQ`).
- **Completed:** a counted event whose cutoff (`getCutoffDatetime`) is in the past and that started
  within the last 365 days.

- [ ] AC1: The ordering logic is a pure function with no database or framework access. Given event
      rows (as returned by the event model, including `region_id`, `start_datetime`, `distance`,
      `status`, `timezone_name`) and a "now" `DateTime`, it returns one summary per club with its
      upcoming count, completed count and upcoming events.
- [ ] AC2: Clubs are sorted by upcoming count, descending; ties by completed count, descending;
      remaining ties by club name, ascending.
- [ ] AC3: Hidden, canceled and suspended events are excluded from both counts and from the lists.
- [ ] AC4: An underway event counts as upcoming, not completed. An event that ended more than
      365 days before "now" counts as neither.
- [ ] AC5: Clubs with no upcoming and no completed events are left out of the result.
- [ ] AC6: Within a club, upcoming events are listed in start order, each with its date and time in
      the event's timezone, name, distance and event code.
- [ ] AC7: `eventful_regions` renders the ranked list publicly. Each club shows its name, state
      code, region name, upcoming and completed counts, a link to `regional_events/<club code>`, and
      its upcoming events, each linking to `event_info/<event code>` when the event has a route.
      Covered by a test of the view with sample data, since the database cannot run in CI.

## Out of scope
- A link to this page from the home page or the navigation bar (a separate, small follow-up).
- A JSON version of the list.
- Showing completed events individually; they appear only as a count, and each club's own page
  already lists them.
- Changing `regional_events/<club code>` or the eBrevet feeds.

## Test plan
- Unit tests for the pure ranking function: ordering and tie-breaks (AC2), status exclusions (AC3),
  underway and 365-day boundaries with a fixed "now" (AC4), omission of inactive clubs (AC5), and
  upcoming event order and fields (AC6).
- A view test rendering `Views/eventful_regions.php` with sample summaries (AC7).
- By hand, once the site runs locally or on the live site: open `/eventful_regions` and check that
  it loads, that clubs appear in the expected order, and that the links work. The page returns
  HTTP 500 in production today; a likely cause is the `status` column in `Region::hasEvents()`
  being ambiguous if `region` also has a `status` column. The agent should qualify column names in
  any query it touches, and note in the PR if it cannot confirm the cause without the schema.

## UI notes
- Keep the existing look: w3.css cards and tables, as in `Views/regional_events.php`.
- Page title: "Regional Events". One card per club, ranked, with the counts in the card header,
  for example "Long Island Randonneurs (NY: Long Island): 3 upcoming, 8 completed".
