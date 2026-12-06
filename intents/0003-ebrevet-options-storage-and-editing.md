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
  - app/Libraries/EbrevetOptions.php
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
Storage is one nullable text column `ebrevet_options` on each of `region` and
`event`, holding a JSON object of option name to value (for example
`{"proximity_radius":300,"start_codes_disabled":true}`). The column DDL is
supplied by a human (the fork has no migrations). New pure functions go in
`App\Libraries\EbrevetOptions`; no database or network.

- [x] AC1: `decode($text)` turns a stored column value into an options array.
      `null`, empty string, invalid JSON, a non-object JSON value, and unknown
      option names or invalid values yield no options for the bad parts and never
      throw; valid entries beside invalid ones are kept.
- [x] AC2: `encode($options)` returns the JSON text to store, containing only
      valid options, or `null` when none remain. `decode(encode($x))` equals the
      valid part of `$x` (round trip), with integers and booleans keeping their
      types.
- [x] AC3: `from_form($input)` converts organizer form input (radius text such as
      `"300"`, and per flag one of `""` = not set, `"1"` = true, `"0"` = false)
      into an options array. Blank means not set, so the option is absent.
      Non-numeric, zero or negative radius is reported by `validate_form($input)`
      with a message and is not saved. An explicit `"0"` flag is kept as `false`
      (it can override a broader `true`).
- [x] AC4: A function that maps the joined event row to publish input, taking
      the `ebrevet_options` text of the region and of the event, produces the
      `region_ebrevet_options` and `event_ebrevet_options` arrays that
      `published_edata` reads. `published_edata` uses it, and a fixture event whose
      region sets a radius and whose event sets `start_codes_disabled` publishes
      both under `ebrevet_options` on the event object.
- [x] AC5: An event whose region and event columns are `null` publishes exactly
      the same array as before this slice (`assertSame` after `json_encode`
      against a fixed fixture), and event feed signature behaviour is unchanged.
- [x] AC6: Editing screens expose the three options for the region and for the
      event through a helper that returns the form-field definitions (name,
      label, allowed values) from `EbrevetOptions::OPTIONS`, so the Crud
      controllers add no option names of their own.

## Out of scope
Remaining slices, in order:
- Slice 3: per-control options. Controls are not stored in the database; they come
  from the Ride with GPS route description (`Rwgps::parse_description`). Parse
  control options there and feed `control_ebrevet_options`.
- Not in this repository: eBrevet (`ctnadovich/ebrevet`) applying the options.
- Any change to `Crypto.php`, check-in posting, or authorization in `BaseController`.
  Editing uses the existing region and event Crud access rules unchanged.

## Test plan
PHPUnit tests for `decode`, `encode`, `from_form`, `validate_form` and the
row-to-publish mapping (AC1-AC4, AC6) and a feed regression with fixtures (AC4,
AC5). Humans must check by hand, with a database: the column DDL, that the region
and event Crud forms render and save the fields, that only an authorized RBA can
change their own region and events (existing rules), and that a live
`future_events` for a region without options is unchanged.

## UI notes
Region and event edit forms: a number field "Proximity radius (m)" and two
three-way selects (not set / yes / no) for "Ignore open/close times" and
"Disable start codes". Blank means inherit from the broader level.
