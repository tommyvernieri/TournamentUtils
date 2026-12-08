# CLAUDE.md

## Git: continuing after a branch's PR has merged

Never force-push, including `--force-with-lease`. The permission system denies it, so trying only wastes a
turn and leads to merging the old branch history back in. Before committing new work on a branch whose PR has
merged, run `git fetch origin main <branch>` and pick one of these:

- The old branch tip is already in `main` (`git merge-base --is-ancestor origin/<branch> origin/main`
  succeeds, as after a merge-commit PR): run `git checkout -B <branch> origin/main`. Pushing it is a
  fast-forward, so a plain `git push -u origin <branch>` works.
- Otherwise (the PR was squash-merged or rebased): start a new branch from `main`, as
  `git checkout -b claude/<topic>-$(date +%s) origin/main`, and push that. Don't reuse the old branch name.

If new commits are already on the old branch, `git cherry-pick` only those onto the branch chosen above.
Never merge the old branch's history into the new one.
