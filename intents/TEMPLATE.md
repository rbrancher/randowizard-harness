---
id: "0000"
title: Short imperative title
requested_by: github-handle
issue: null              # GitHub issue number, or null for hand-written intents
final_slice: true        # false if more slices of the same issue will follow this one
priority: medium         # low | medium | high
size: S                  # S | M | L  (L should usually be split)
risk: low                # low | medium | high  (high = wire contracts, see CLAUDE.md rule 4)
touches:                 # files or areas expected to change
  - app/Libraries/Controletimes.php
---

## Problem
What is wrong or missing today, from the organizer's or rider's point of view.

## User story
As a <RBA/organizer | rider | webmaster>, I want <capability> so that <outcome>.

## Acceptance criteria
Each item must be verifiable by a PHPUnit test under tests/ with no database
and no network.

- [ ] AC1: ...
- [ ] AC2: ...

## Out of scope
- ...

## Test plan
Which tests will be added, and anything a human must check by hand (database, rendered pages, PDFs).

## UI notes
Optional: wording, placement, screenshots/sketches.
