#!/usr/bin/env bash
# Push an agent branch to both repos and open (or update) the paired PRs.
# Runs in CI after the agent, with AGENT_PAT (fine-grained PAT on both repos).
# Usage: publish.sh <branch>
set -euo pipefail
cd "$(dirname "$0")/../.."
: "${AGENT_PAT:?AGENT_PAT secret is not set}"
BRANCH=$1
HARNESS=${HARNESS_REPO:-rbrancher/randowizard-harness}
FORK=${FORK_REPO:-rbrancher/randowizard}
OUT=.harness-out
export GH_TOKEN=$AGENT_PAT
url() { echo "https://x-access-token:${AGENT_PAT}@github.com/$1.git"; }

app_changed=$(git -C app rev-list --count origin/main..HEAD)
if [ "$app_changed" = 0 ]; then
  echo "::warning::agent made no commits in the fork"
else
  git -C app push --force-with-lease "$(url "$FORK")" "HEAD:refs/heads/$BRANCH"
fi
git push "$(url "$HARNESS")" "HEAD:refs/heads/$BRANCH"

title=$(head -1 "$OUT/pr-title.txt" 2>/dev/null || echo "$BRANCH")
draft=(); [ -f "$OUT/draft" ] && draft=(--draft)

fork_pr=""
if [ "$app_changed" != 0 ]; then
  fork_pr=$(gh pr list -R "$FORK" --head "$BRANCH" --state open --json url -q '.[0].url')
  if [ -z "$fork_pr" ]; then
    body=$(cat "$OUT/upstream-body.md" 2>/dev/null || echo "$title")
    fork_pr=$(gh pr create -R "$FORK" --base main --head "$BRANCH" "${draft[@]}" \
                --title "$title" --body "$body")
  fi
fi

harness_pr=$(gh pr list -R "$HARNESS" --head "$BRANCH" --state open --json url -q '.[0].url')
if [ -z "$harness_pr" ]; then
  body=$(cat "$OUT/pr-body.md" 2>/dev/null || echo "Implements $BRANCH")
  body+=$'\n\n---\n'"**App change (fork PR):** ${fork_pr:-none, the agent made no app commits}"
  body+=$'\n'"Merging this PR squash-merges the fork PR (land.yml). Do not merge the fork PR by hand."
  harness_pr=$(gh pr create -R "$HARNESS" --base main --head "$BRANCH" "${draft[@]}" \
                 --title "$title" --body "$body")
  if [ -n "$fork_pr" ]; then
    fbody=$(gh pr view "$fork_pr" -R "$FORK" --json body -q .body)
    gh pr edit "$fork_pr" -R "$FORK" --body "$fbody"$'\n\n---\n'"Tests and review: $harness_pr"
  fi
fi
echo "harness PR: $harness_pr"
echo "fork PR:    ${fork_pr:-none}"
