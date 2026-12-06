# Operating the harness

How a request becomes merged code, step by step: what you do, what runs, and what you should
see afterwards. For how the pieces are built, see [README.md](README.md).

## The whole flow

Blue boxes are things **you** do. Grey boxes run by themselves. Diamonds are your decisions.

```mermaid
flowchart TD
    A["1 · File a request<br/>(issue, Feature request form)"]:::human
    B["2 · Gate 0: add the 'request' label<br/>or comment /triage"]:::human
    T["triage.yml<br/>agent reads app/, drafts an intent"]:::auto
    TQ["Comment on the issue:<br/>questions, out of scope,<br/>duplicate, or 'wait for current slice'"]:::auto
    IP["Intent PR on intent/NNNN-slug<br/>(one intents/*.md file; CI validates it)"]:::auto
    R{"3 · Review the intent"}:::decision
    RV["intent-revise.yml<br/>agent edits the intent file,<br/>pushes a new commit (max 5)"]:::auto
    REJ["intent-rejected.yml<br/>comments on the issue"]:::auto
    G1["4 · Gate 1: merge the intent PR"]:::human
    BL["build-loop.yml<br/>implement agent writes code + tests,<br/>guard.sh, publish.sh"]:::auto
    PRS["Paired PRs on agent/NNNN-slug<br/>harness PR (tests) + fork PR (code)"]:::auto
    CI["ci.yml: lint + phpunit (status on both)<br/>pr-review.yml: advisory review comment"]:::auto
    C{"5 · Review the harness PR"}:::decision
    FX["fix-loop.yml<br/>agent fixes code/tests in both repos"]:::auto
    G2["6 · Gate 2: merge the HARNESS PR<br/>(never the fork PR)"]:::human
    L["land.yml<br/>squash-merges the fork PR"]:::auto
    S{"final_slice?"}
    NX["land.yml re-runs triage<br/>for the next slice"]:::auto
    DONE["7 · Done: close the issue<br/>8 · optional: upstream PR by hand"]:::human
    CL["land.yml closes the fork PR"]:::auto

    A --> B --> T
    T -->|needs input / not doable| TQ
    TQ -->|"you answer, then /triage"| T
    T -->|feature is clear| IP --> R
    R -->|"comment '@claude change X'"| RV --> R
    R -->|close| REJ
    R -->|approve| G1 --> BL --> PRS --> CI --> C
    CI -->|CI red| FX
    C -->|"comment '@claude fix X'"| FX
    FX -->|new commits| CI
    C -->|close| CL
    C -->|approve| G2 --> L --> S
    S -->|false| NX --> IP
    S -->|true| DONE

    classDef human fill:#dbeafe,stroke:#1d4ed8,color:#0b1d4a
    classDef auto fill:#f3f4f6,stroke:#6b7280,color:#111827
    classDef decision fill:#fef3c7,stroke:#b45309,color:#3b2405
```

## Step by step

| # | Step | You do | Trigger | What runs | You should see |
|---|---|---|---|---|---|
| 1 | Request | Issues → New issue → **Feature request** | — | nothing | An issue titled `[Request] …`. Nothing happens until step 2. |
| 2 | Triage (gate 0) | Add the `request` label, or comment `/triage` | label / comment by a maintainer | `triage.yml` (Sonnet) | **Either** an intent PR plus an issue comment linking it, **or** an issue comment that asks ≤3 questions, declines, flags a duplicate, or says to wait for the current slice. Never silence: if the agent leaves nothing, the run comments and fails. |
| 3 | Review the intent | Read the PR. To change it, comment `@claude <what to change>` on the PR, or edit the file by hand | PR comment containing `@claude` | `intent-revise.yml` | A new commit on the intent branch and a `Revision N/5` comment summarising it, or a comment explaining why it made no change. CI re-runs. |
| 4 | Approve (gate 1) | **Merge** the intent PR. To reject instead, **close** it | intent file lands on `main` | `build-loop.yml`: `dispatch`, then `implement` (Opus, up to 60 min) | Two PRs on `agent/NNNN-slug`: the **harness PR** (tests, intent ticks, link to the fork) and the **fork PR** (code only, upstream-shaped). Closing instead: `intent-rejected.yml` comments on the issue. |
| 5 | Review the code | Read the harness PR and its linked fork PR. Comment `@claude <what to fix>` **on the harness PR** | PR opened; CI failure; `@claude` comment | `ci.yml`, `pr-review.yml`, `fix-loop.yml` | A `ci` check (and `harness/ci` status on the fork PR), one advisory review comment. CI red → fix-loop pushes fixes on its own, up to 3 times, then adds `needs-human`. Your `@claude` comments always run. |
| 6 | Accept (gate 2) | **Merge the harness PR.** Never merge the fork PR yourself. To abandon, close the harness PR | harness `agent/*` PR closed | `land.yml` | Fork PR squash-merged into the fork's `main` (or closed, if you closed the harness PR). The intent now counts as **built**. |
| 7 | Next slice | Nothing: back to step 3 | land, when the intent has `final_slice: false` | `land.yml` → `triage.yml` | An issue comment "Drafting the next slice", then a new intent PR. When `final_slice: true`, the request is complete: close the issue by hand. |
| 8 | Upstream (optional) | `bash harness/scripts/upstream-branch.sh NNNN`, then open the PR to `ctnadovich/randowizard` yourself | you | nothing automated | A branch `upstream/<slug>` cut from upstream `main` with the landed commit. Agents never touch upstream. |

## Slices

A request too big for one PR (`size: L`) is split by triage:

- Each intent is **one slice**: its own intent PR, paired agent PRs and gates 1 and 2.
- The first intent lists the remaining slices, in order, under **Out of scope**, and has `final_slice: false`.
- The next slice is drafted **only after the previous slice's harness PR merges** (step 6). Triage
  then reads the code that actually landed, not the plan.
- While a slice is open (intent PR or agent PR not merged), `/triage` on the same issue only comments "wait".
- To change the plan for later slices, steer the current intent's Out of scope at step 3,
  or comment on the issue before the next slice is drafted.

## Where am I? What next?

| You see | Meaning | Next action |
|---|---|---|
| Issue, no label, no comments | Not sent to triage | Add `request` (step 2) |
| Issue comment with questions | Triage needs input | Answer on the issue, then comment `/triage` |
| "Triage ended without drafting an intent…" | The agent failed silently | Open the run, read the transcript artifact, then `/triage` again |
| Open `intent/*` PR | Gate 1 pending | Review; `@claude` to steer; merge or close |
| Intent merged, no agent PRs yet | build-loop running | Check Actions → build-loop (takes up to an hour) |
| Intent merged, build-loop failed | Guardrail or agent failure; no PRs opened | Read the run log and transcript. Rebuild with `gh workflow run build-loop.yml -f intent=intents/NNNN-slug.md` |
| Open `agent/*` PRs, CI red | fix-loop working | Wait, or comment `@claude` with guidance |
| `needs-human` label | Fix budget used up | Fix by hand on the branch, or close the harness PR |
| Open `agent/*` PRs, CI green | Gate 2 pending | Review; merge the **harness** PR |
| Harness PR merged, fork PR still open | land.yml failed (it comments on the PR) | Merge or close the fork PR by hand |
| "Slice … merged. Drafting the next slice." | Next slice on its way | Wait for the new intent PR (step 3) |

`python3 harness/scripts/intents.py index` prints every intent and its state;
`python3 harness/scripts/intents.py for-issue N` lists the slices of issue N.

## Things that catch people out

- **Comment on the harness PR, not the fork PR.** The fork has no workflows.
- **Editing an intent after it is on `main` does not rebuild it.** Steer it before merging (step 3),
  or rebuild by hand with `gh workflow run build-loop.yml`.
- **Do not rebase-merge harness agent PRs.** "Built" is read from the squash or merge commit.
- **Comments from non-collaborators are ignored** by every workflow. `/triage` and `@claude` need
  owner, member or collaborator access.
- **Quick successive `@claude` comments** on one PR can drop the middle one (only one run is queued per PR).
- **Every agent run keeps a transcript** as a run artifact for 3 days. Start there when something
  did nothing.

## Changing the harness itself

Workflows, prompts, scripts and these docs change through a normal PR titled `[Harness] …` from a
`harness/<topic>` branch. Do not use `agent/*` or `intent/*` branch names for these: those
names start pipeline workflows. Agents cannot change harness files (`guard.sh`, CLAUDE.md rule 3).
