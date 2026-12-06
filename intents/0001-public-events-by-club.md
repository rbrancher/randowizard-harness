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
  - app/Libraries/ClubEventRanking.php
  - app/Controllers/EventLister.php
  - app/Models/Event.php
  - app/Views/events_by_club.php
---

## Problem
A rider who wants to find events has to know a club's ACP club code and open that
club's regional events page. The existing `eventful_regions` page lists regions by
state with an event count, but it shows no events and does not rank clubs by activity.
There is no single public page showing the events of all regions.

## User story
As a rider, I want one public page listing every region's events, grouped by club
and with the most active clubs first, so that I can find a ride without knowing a club code.

## Acceptance criteria
Ranking and counting live in a pure library, `ClubEventRanking`, that takes event
rows plus a "now" time and needs no database. Each item is tested against it.

- [ ] AC1: Events are grouped by club (`region_id`). Each group has the club's code, club name, its events, an `upcoming` count and a `completed` count.
- [ ] AC2: An event is *upcoming* if its start time is after "now". It is *completed* if it started and its cutoff time is before "now". An event that has started but not yet reached cutoff (underway) counts as neither, but is still listed in its club's events.
- [ ] AC3: Events whose status includes `hidden` are excluded everywhere. Events whose status includes `canceled` are listed but counted as neither upcoming nor completed. Status is a comma-separated set, as in `Event::statusQ`, so `suspended,hidden` is hidden.
- [ ] AC4: Clubs are ordered by `upcoming` descending, then `completed` descending. Remaining ties are broken by club name ascending (case-insensitive), then club code ascending, so the order is deterministic.
- [ ] AC5: Within a club, events are ordered by start time ascending.
- [ ] AC6: A club with no visible events is omitted. Empty input gives an empty list.
- [ ] AC7: The result does not depend on the server timezone. Start and cutoff are compared as absolute instants (the caller supplies them as timestamps already resolved in the event's own timezone).

## Out of scope
- Search, filtering or paging of the list.
- Changing the existing `eventful_regions` or `regional_events` pages.
- Adding the route. Routing lives outside this repository, so a human must add one, for example `events_by_club`.
- Showing results or rider counts.
- Linking the page from the navbar or home page.

## Test plan
- Add `tests/unit/ClubEventRankingTest.php` covering AC1–AC7, including ties, a canceled event, a hidden event, an underway event, and a timezone-independence case.
- Not testable in CI: the model query, the controller and the view need the database. A human must check by hand that the page renders, hidden events do not show, and the counts match `regional_events` for a sample club.
- The controller must stay thin. It fetches events across all regions, converts each start time to a timestamp using the region's timezone, computes the cutoff with `Event::getCutoffDatetime`, and passes the rows to the library.

## UI notes
One section per club, headed by club name with "N upcoming, M completed", each linking to `regional_events/<club code>`. Under it, a compact table of date, event name and distance, and a status badge, in the style of `regional_events`.
