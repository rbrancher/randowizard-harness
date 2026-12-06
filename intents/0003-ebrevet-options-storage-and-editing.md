---
id: "0003"
title: Store region and event eBrevet options and let organizers edit them
requested_by: rbrancher
issue: 6
final_slice: false
priority: medium
size: M
risk: high
touches:
  - app/Libraries/RideOptions.php
  - app/Models/Event.php
  - app/Controllers/EventProcessor.php
  - app/Controllers/EventsCrud.php
  - app/Controllers/RegionCrud.php
---

## Problem
Slice 1 (intent 0002) resolves eBrevet options and publishes them in the signed
`future_events` feed, but nothing stores them. `published_edata` reads
`region_ebrevet_options` and `event_ebrevet_options` from the event data, and
today these are never set, so no organizer can choose a proximity radius,
ignore open/close times or disable start codes for a region or an event.

## User story
As an RBA/organizer, I want to set eBrevet options on my region and on each of
my events so that eBrevet applies them to every rider of those events.

## Acceptance criteria
Refined by the maintainer on PR 10: the options are not tied to eBrevet (other
features may use them), so the slice-1 class `EbrevetOptions` becomes
`App\Libraries\RideOptions`. Each option is its own nullable column, named like
the option, on both `region` and `event`: `proximity_radius INT NULL`,
`ignore_open_close_times TINYINT(1) NULL`, `start_codes_disabled TINYINT(1) NULL`.
NULL means not set. The column DDL is supplied by a human (the fork has no
migrations). The published feed key `ebrevet_options` (intent 0002) becomes `ride_options`
(eBrevet does not read it yet).
New functions in `RideOptions` are pure: no database or network.

- [x] AC1: `from_columns($row, $prefix)` turns stored column values (strings or
      ints, as the database returns them) into an options array. NULL, empty and
      invalid values yield no option for that column and never throw; valid
      columns beside invalid ones are kept.
- [x] AC2: `select_sql()` adds every option column of the event and of the region
      to the joined event query under `event_` and `region_` prefixes, since
      `event.*, region.*` hides the event's value. `Models/Event.php` uses it in
      `getEvent` and `getEventsForClub`. Integers and booleans keep their types
      when read back.
- [x] AC3: Organizer input: blank means not set (saved as NULL, inherits); an
      explicit "No" (`0`) is kept as `false` and overrides a broader `true`.
      Non-numeric, zero, negative or oversized radius and flags other than
      blank/`0`/`1` are rejected by server-side validation rules (`setRule`), with
      a message shown on the form, and are not saved.
- [x] AC4: `publish_input($row)` maps the joined event row to the
      `region_ride_options` and `event_ride_options` arrays that `published_edata`
      reads. A fixture event whose region sets a radius and whose event sets
      `start_codes_disabled` publishes both under `ride_options` on the event
      object.
- [x] AC5: An event whose region and event columns are all NULL publishes exactly
      the same array as before this slice (`assertSame` after `json_encode`
      against a fixed fixture), and event feed signature behaviour is unchanged.
- [x] AC6: Editing screens expose the three options for the region and for the
      event through `add_crud_fields($crud)`, built from `RideOptions::OPTIONS`
      (name, label, allowed values, rules), so the Crud controllers add no option
      names of their own. A stored "No" shows as "No" on the edit form.

## Out of scope
Remaining slices, in order:
- Slice 3: per-control options. Controls are not stored in the database; they come
  from the Ride with GPS route description (`Rwgps::parse_description`). Parse
  control options there and feed `control_ride_options`.
- Not in this repository: eBrevet (`ctnadovich/ebrevet`) applying the options.
- Any change to `Crypto.php`, check-in posting, or authorization in `BaseController`.
  Editing uses the existing region and event Crud access rules unchanged.

## Test plan
PHPUnit tests for `from_columns`, `select_sql`, the form rules and fields and
the row-to-publish mapping (AC1-AC4, AC6) and a feed regression with fixtures (AC4,
AC5). Humans must check by hand, with a database: the column DDL (applied before
deploying, since the event queries select the new columns), that the region
and event Crud forms render and save the fields, that only an authorized RBA can
change their own region and events (existing rules), and that a live
`future_events` for a region without options is unchanged.

## UI notes
Region and event edit forms: a number field "Proximity radius (m)" and two
three-way selects (not set / yes / no) for "Ignore open/close times" and
"Disable start codes". Blank means inherit from the broader level.
