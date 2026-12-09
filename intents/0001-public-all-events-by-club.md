---
id: "0001"
title: Public list of all regional events, organized by club
requested_by: rbrancher
issue: 2
final_slice: true
priority: medium
size: M
risk: low
touches:
  - app/Libraries/EventDirectory.php
  - app/Controllers/EventLister.php
  - app/Controllers/Home.php
  - app/Models/Event.php
  - app/Views/all_events.php
  - app/Views/hero.php
---

## Problem
There is no public page listing events across all regions. A rider who wants to see
a club's events must already know its ACP club code and open that club's
`regional_events` page. The homepage shows no events at all.

## User story
As a rider, I want one public page listing every region's events, grouped by club,
and a preview of the next upcoming events on the homepage, so that I can find rides
without knowing a club code.

## Acceptance criteria
Logic lives in a new pure class `App\Libraries\EventDirectory` (no database, no
network). Controllers fetch rows and pass them in with an explicit "now".
Definitions (confirm in review): an event is **upcoming** if its start is after
now; **underway** if it has started and its cutoff has not passed; **completed**
if its cutoff has passed. **Hidden** events are never shown or counted.
**Canceled** events are shown on the full list (marked CANCELED, as on
`regional_events`) but are not counted as upcoming or completed and never appear
on the homepage.

- [x] AC1: Classifying an event as upcoming / underway / completed uses the event's
      own timezone and the same cutoff duration the `Event` model uses today
      (`isUnderwayQ`); a test pins the result for 200, 400, 600 and 1000 km events
      at the boundaries (just before start, at cutoff, just after cutoff).
- [x] AC2: Hidden events are excluded from every list and count.
- [x] AC3: Canceled events are excluded from upcoming/completed counts and from
      the homepage list, but are present, flagged canceled, in a club's full list.
- [x] AC4: Clubs are ranked by upcoming count descending, then completed count
      descending; remaining ties are broken by club name ascending so the order
      is deterministic. Clubs with no visible events are omitted.
- [x] AC5: Within a club, upcoming and underway events are listed soonest first;
      completed events most recent first.
- [x] AC6: `nextUpcoming($events, $now, 5)` returns the 5 soonest upcoming,
      non-canceled, non-hidden events across all clubs, ordered by start instant
      (not by local clock string, so differing timezones sort correctly); fewer
      if fewer exist, empty array if none.
- [x] AC7: Each homepage entry carries club name, event name, distance, sanction,
      local start text and the event code needed to link to `event_info`.
- [x] AC8: Moving the cutoff-duration calculation out of the private
      `Event::duration` into something the library can call does not change any
      cutoff result (tests compare against known values from the existing table).

## Out of scope
- Page-view analytics (the issue's success measure); webmasters use server logs.
- Search, filtering, pagination or year grouping on the full list.
- Changes to `Controletimes.php`, check-in, eBrevet JSON or authorization.
- Adding the route: `Config/Routes.php` is protected and lives outside the fork;
  a human must add e.g. `all_events` -> `EventLister::all_events`.

## Test plan
`tests/unit/EventDirectoryTest.php` covers AC1–AC8 with fixed "now" values and
fixture arrays. A human must check by hand (needs database and rendered pages):
the SQL query joining event and region across all clubs, the new page's
rendering, the homepage block and "All upcoming and past events" link, and
the route entry.

## UI notes
Homepage: a short "Upcoming events" list (up to 5) under the hero, with a link
labelled "All upcoming and past events". Full page: one section per club in rank
order, linking to that club's `regional_events` page, reusing the event table
styling from `EventLister::make_event_table`.
