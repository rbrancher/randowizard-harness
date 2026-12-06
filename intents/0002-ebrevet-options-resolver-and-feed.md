---
id: "0002"
title: Resolve eBrevet options by control, event and region and publish them in the event feed
requested_by: rbrancher
issue: 6
final_slice: false
priority: medium
size: M
risk: high
touches:
  - app/Libraries/EbrevetOptions.php
  - app/Controllers/EventProcessor.php
  - app/Controllers/EventLister.php
---

## Problem
eBrevet options that change how a ride is checked (control proximity radius,
ignoring control open/close times, disabling start codes) are set only in the app
on each rider's phone. Organizers cannot choose them for a region, event or control.
The `future_events` feed carries no such options.

## User story
As an RBA/organizer, I want eBrevet options to be resolved per control, event and
region and published in the signed event feed, so that eBrevet can apply them to
every rider of the event.

## Acceptance criteria
Logic lives in a new pure class `App\Libraries\EbrevetOptions` (no database, no
network). It takes already-fetched option arrays, so a later slice can add storage
without changing it. Known options: `proximity_radius` (integer metres, > 0),
`ignore_open_close_times` (bool), `start_codes_disabled` (bool).

- [x] AC1: `resolve($region, $event, $control)` returns, per option, the control
      value if set, else the event value, else the region value; an option set at no
      level is absent from the result (not null, not a default).
- [x] AC2: A more specific level overrides a broader one per option, independently
      (for example control sets the radius, event sets start codes: both appear).
      An explicit `false` at a specific level overrides `true` at a broader level.
- [x] AC3: `validate()` rejects unknown option names, non-positive or non-integer
      radius, and non-boolean flags, returning a message per problem; invalid
      input never reaches `resolve()` output.
- [x] AC4: Event-level options (region + event resolved) are published under a
      single `ebrevet_options` key on the event object, and per-control options
      (control level only, so other controls are unaffected) under the same key on
      that control's entry. Entries with nothing set carry no such key.
- [x] AC5: An event with no options at any level produces exactly the same
      published event array and control entries as before (regression test with a
      fixed fixture, compared with `assertSame` after `json_encode`).
- [x] AC6: The published event array, including `ebrevet_options`, is part of
      `event_list` in the payload, which `sign_json` signs; a test builds the
      payload from a fixture, signs it, and shows that changing a published
      option changes the signature.

## Out of scope
Remaining slices, in order:
- Slice 2: store options (database columns/fields for region, event, control) and
  organizer editing screens via GroceryCrud, with authorization. Needs a schema
  change a human must supply, since the fork has no migrations.
- Slice 3: take per-control options from the Ride with GPS route description
  (`Rwgps::parse_description`).
- Not in this repository: eBrevet (`ctnadovich/ebrevet`) reading and applying the
  options. Until it does, published options have no effect in the app.
- Any change to `Crypto.php`: disabling start codes only publishes a flag. Server
  side start-code checks are unchanged.

## Test plan
PHPUnit tests for `EbrevetOptions` (AC1-AC3), and for the feed shape and signature
(AC4-AC6) using fixtures. If `sign_json` cannot be called from a test as a private
controller method, the test reproduces the documented algorithm (HMAC-SHA256,
base64, `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`); the implementer should
say so in the PR. Humans check by hand: that the live `future_events` JSON for an
existing region is unchanged, and the eBrevet side once it ships.

## UI notes
None in this slice. Option names in the JSON are snake_case, as in the issue's
terms, and should be agreed with the eBrevet maintainer before release.
