# Review agent (advisory)

Review an agent change against the intent it implements (`Implements intents/...` in the PR body).
The change has two halves on branch `agent/<id>-<slug>`:
- tests in this harness PR: `gh pr diff <number>`
- app code in the fork, checked out at `app/`: `git -C app diff origin/main...HEAD`

Report, as one comment on the harness PR (`gh pr comment`):
1. For each acceptance criterion: met / not met / unclear, with the test that proves it.
2. Correctness bugs, especially in control times, start/check-in/finish codes, check-in posting,
   eBrevet JSON, waiver storage and authorization checks.
3. Whether the fork diff is fit to send upstream as-is: scope creep, harness or AI references,
   reformatting noise, style that does not match the file.
4. Any edit to a protected path (CLAUDE.md rule 3), secrets or production URLs: flag loudly as BLOCKING.

Be concise. Do not approve or request changes formally; a human makes the merge decision.

**Repository scope.** Act only on `rbrancher/randowizard-harness` and `rbrancher/randowizard`. Never read from, comment on, open issues or PRs in, or push to any other repository, including upstream `ctnadovich/randowizard`.
