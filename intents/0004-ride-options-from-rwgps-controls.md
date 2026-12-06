---
id: "0004"
title: Read per-control ride options from the Ride with GPS control description
requested_by: rbrancher
issue: 6
final_slice: true
priority: medium
size: M
risk: high
touches:
  - app/Libraries/RideOptions.php
  - app/Libraries/Rwgps.php
  - app/Controllers/EventProcessor.php
---

## Problem
Slices 1 and 2 (intents 0002, 0003) resolve, store and publish ride options for a
region and an event. `published_edata` already reads `control_ride_options` and
`RideOptions::publish` already puts them on the matching control entry, but nothing
ever fills them in. Controls are not stored in the database: their attributes come
from hashtags in the Ride with GPS control description (`Rwgps::parse_description`).
So an organizer cannot yet set, for example, a larger proximity radius on one control.

## User story
As an RBA/organizer, I want to write ride options in a control's Ride with GPS
description so that eBrevet applies them to that control only.

## Acceptance criteria
The option names are those of `RideOptions::OPTIONS`, written as hashtags in the
control description, for example `#proximity_radius=800 #start_codes_disabled=yes`.
Code is pure (no database or network) and takes the attribute array that
`parse_description` returns.

- [x] AC1: `RideOptions::from_attributes($attributes)` returns the options set by
      those attributes. A radius is a positive whole number of metres (`800`).
      A flag accepts `yes`/`no`, `true`/`false`, `1`/`0`, case-insensitive and
      trimmed. An explicit `no` gives `false`. Attributes that are not option names
      are ignored.
- [x] AC2: An invalid value (`#proximity_radius=far`, `0`, `-5`, `1.5`, a flag value
      of `maybe`) yields no option for that attribute and never throws; valid
      options beside it are kept. The result passes `validate()`.
- [x] AC3: `RideOptions::attribute_warnings($attributes, $controle_num)` returns one
      message per invalid option value, naming the control number and attribute, and
      none for valid or absent options.
- [x] AC4: `Rwgps::$valid_controle_keys` includes every key of
      `RideOptions::OPTIONS`, so `extract_controles` no longer warns "Unrecognized
      attribute" for them (test with a fixture route), and adds the AC3 warnings.
      Existing attributes, warnings and `parse_description` output are unchanged.
- [x] AC5: `EventProcessor` builds `control_ride_options` from the controls'
      attributes, keyed by the same index as `$controls`, and passes it in
      `route_event`, so `published_edata` publishes `ride_options` on that
      control's entry only. A fixture with a radius on control 2 of 3 shows it on
      entry 1 (zero-based) and on no other control, and event-level options are
      unaffected.
- [x] AC6: A control's options override the event's and the region's for that
      control (resolution from slice 1), and an explicit `#start_codes_disabled=no`
      is published as `false`.
- [x] AC7: Controls with no option attributes, and routes with none at all, produce
      exactly the same published array as before (`assertSame` after `json_encode`
      against a fixed fixture), and changing a control option changes the signature
      of the signed payload.

## Out of scope
- Not in this repository: eBrevet (`ctnadovich/ebrevet`) applying the options.
- Storing control options in the database, or an editing screen for them.
- Any change to `Crypto.php`, check-in posting or authorization.
- Showing the options on cue sheets, brevet cards or the event info pages.

## Test plan
PHPUnit tests for AC1-AC3 on `RideOptions`, AC4 with a fixture RWGPS route array
through `extract_controles` (no network), and AC5-AC7 on the published array and
signature with fixtures, as in slices 1 and 2. If `EventProcessor` cannot be built
without a database, extract the attribute-to-`control_ride_options` mapping into a
pure `RideOptions` method and say so in the PR. Humans check by hand: a real RWGPS
route with option hashtags, and that a live `future_events` for an event without
them is unchanged.

## UI notes
Organizer documentation: add the hashtags to the control description, one per
option, for example `#proximity_radius=800`. Flags take `yes` or `no`.
