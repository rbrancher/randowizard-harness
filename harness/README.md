# AI-SDLC harness

To run a request through the pipeline step by step, see [OPERATING.md](OPERATING.md).

Two repositories:
- **`rbrancher/randowizard-harness`** (this one) holds intents, tests, CI and prompts.
- **`rbrancher/randowizard`** is a clean fork of `ctnadovich/randowizard`, holding only app code.

CI checks the fork out into `app/`, so together they form one CodeIgniter 4 project.
Every change ends up as a pair of PRs on the same `agent/<id>-<slug>` branch: tests here, code in the fork.

```
issue (feature form) ──maintainer adds `request` label──▶ triage.yml
   triage agent reads app/, writes intents/NNNN-slug.md, opens an intent PR here
        │
   intent-revise.yml: maintainer "@claude <change>" on the intent PR ──▶ agent edits only
      that intent file, the workflow validates and pushes it (max 5 revisions per PR)
        │
   GATE 1: human merges the intent PR (approve), or closes it (reject)
        │
   build-loop.yml (push to main that adds a new intent file)
   implement agent: app code in app/ + tests here, lint + phpunit
   guard.sh (protected paths), then publish.sh pushes agent/NNNN-slug to BOTH repos and opens
      ├─ fork PR   (code only, upstream-shaped description)
      └─ harness PR (tests + intent ticks, links the fork PR)
        │
   ci.yml on the harness PR: checks out the fork's same-named branch, php -l + phpunit,
      and posts the result as a `harness/ci` commit status on the fork PR
   pr-review.yml: advisory AI review of both halves, as a comment on the harness PR
   fix-loop.yml: CI red, or maintainer "@claude ..." on the harness PR ──▶ agent fixes both
      repos (max 3 attempts, then `needs-human`)
        │
   GATE 2: human merges the harness PR
   land.yml: squash-merges the fork PR, then continues to the next slice if any
        │
   (later, by hand) harness/scripts/upstream-branch.sh NNNN ──▶ branch off upstream main
      ──▶ you open the PR to ctnadovich/randowizard
```

## Rules of thumb
- **Merge the harness PR, never the fork PR directly.** Merging the harness PR is the record that
  the intent is built, and it lands the fork PR. Closing the harness PR closes the fork PR.
- **Steer an intent with comments, not edits.** On an open intent PR, comment
  `@claude make slice 1 include storage` (or any change). The revision is pushed as a new commit,
  with a summary comment; editing the file by hand still works too.
- **Comment on the harness PR.** The fork has no workflows, so `@claude` there does nothing.
- **Re-run CI after pushing to the fork branch by hand.** Push an empty commit to the harness branch, or run
  `gh workflow run ci.yml --ref agent/<slug>`.
- **The fork's `main` is upstream plus landed intents.** To sync upstream:
  `git -C app fetch upstream && git -C app merge upstream/main && git -C app push`.
- **Upstream PRs are always opened by a human.** Use `upstream-branch.sh`; the agents are
  forbidden from touching `ctnadovich/*`.

## Testing limits
The fork has no `Config/`, routes, schema or secrets; they live on the production server.
`setup.sh` fills in the framework's stock config and dummy secrets so code can load. Pure
libraries (`Controletimes`, `Crypto`, ...) are testable now. Database-backed models and
controllers need a schema the harness does not have yet. There are no web previews: the
app is server-rendered PHP with a database, so Cloudflare Pages does not fit.

## One-time setup
1. **Secrets** (harness repo):
   - `CLAUDE_CODE_OAUTH_TOKEN`: from `claude setup-token`.
   - `AGENT_PAT`: a fine-grained personal access token limited to `rbrancher/randowizard` and
     `rbrancher/randowizard-harness`, with Contents, Pull requests and Commit statuses set to read/write.
     It pushes agent branches, opens and lands the paired PRs, and posts statuses on the fork.
     PRs opened with it trigger CI, unlike ones opened with `GITHUB_TOKEN`.
2. **Variables (optional):** `TRIAGE_MODEL`, `IMPLEMENT_MODEL`, `REVIEW_MODEL`.
3. **Claude GitHub App** installed on this repo (`/install-github-app` in Claude Code).
4. **Labels:** `request`, `needs-human`.
5. **Branch protection** on `main` in both repos: require a PR; here also require `ci` and Code Owners.

## Intent state
Intents have no status field. Their state comes from git and GitHub:

| State | Signal |
|---|---|
| proposed | open `intent/*` PR (gate 1 pending) |
| rejected | intent PR closed unmerged; `intent-rejected.yml` comments on the issue |
| approved | the intent file is on `main`; adding it starts the build loop |
| building / in review | running `build-loop` job, or open `agent/*` PRs |
| stuck | `needs-human` label on the harness PR |
| built | the harness `agent/<slug>` PR is merged (and land.yml merged the fork PR) |

- Rebuild an approved intent with `gh workflow run build-loop.yml -f intent=intents/NNNN-slug.md`
  (refused if already built).
- "Built" is read from this repo's history: a squash commit titled `<id>: … (#N)` or a merge commit
  from `agent/<slug>`. Do not rebase-merge harness agent PRs.
- `python3 harness/scripts/intents.py index` prints a table; `for-issue N` lists an issue's slices.
