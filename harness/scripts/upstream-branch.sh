#!/usr/bin/env bash
# For a human, not an agent: prepare a branch in the fork that can be offered upstream.
#
# Takes the squash commit a landed intent left on the fork's main ("<id>: <title> (#N)"),
# cherry-picks it onto the current upstream main, and pushes it as upstream/<id>-<slug>.
# You then open the PR to ctnadovich/randowizard yourself, from the GitHub UI or with
#   gh pr create -R ctnadovich/randowizard --head rbrancher:upstream/<id>-<slug>
#
# Usage: bash harness/scripts/upstream-branch.sh 0001
set -euo pipefail
cd "$(dirname "$0")/../../app"
ID=${1:?usage: upstream-branch.sh <intent id>}
git remote get-url upstream >/dev/null 2>&1 || git remote add upstream https://github.com/ctnadovich/randowizard.git
git fetch -q origin main && git fetch -q upstream main
sha=$(git log origin/main -E --format=%H --grep="^$ID: " | head -1)
[ -n "$sha" ] || { echo "no commit for intent $ID on the fork's main"; exit 1; }
subject=$(git log -1 --format=%s "$sha")
slug=$(ls ../intents | grep "^$ID-" | sed 's/\.md$//')
branch="upstream/${slug:-$ID}"
git switch -c "$branch" upstream/main
git cherry-pick "$sha"
git push -u origin "$branch"
echo
echo "Pushed $branch: $subject"
echo "Review the diff, then open the upstream PR yourself."
