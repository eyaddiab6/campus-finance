# Final Git submission plan - approval required before execution

No staging, unstaging, commit, push, merge, reset, clean or stash was performed during Phase 6. The initial 152 staged files are an incomplete earlier integration view; submission must include the reviewed working-tree implementation from all phases.

## Exact preserved state

- Branch: `integration/m2-final`.
- Current HEAD: `a5a2ab9f2dfa861e73db4c9c47d34c32e10e4208`.
- Existing pending merge: `.git/MERGE_HEAD` contains `1bb3e0016e24f1a3823bb2af6372d98ee3348856` (`origin/pr-7-yassin`). It was already pending before Phase 6; no new merge was begun. There are no unresolved index stages.
- Original merge message: `Merge remote-tracking branch 'origin/pr-7-yassin' into integration/m2-final`.
- Before-edit backup: ignored `tmp/phase6-safety-2026-12-13T03-04-39-588Z`, including 296 source files, all 80 original untracked files, index copy, binary staged/unstaged patches, hashes, HEAD and branch. Merge metadata was also copied without alteration.
- Original index-entry SHA256: `4d0e21a1378c55db316065a72957ce3015a7a4131d027dc0424d5d5b3303c55d`.
- Original staged-diff SHA256: `a12f1835fbcecc1bc053cce5d55ffeff49ce16f3e5a79f69a1bc8371f80a6e52`.

The original Ali, Eyad and Yassin frontend feature commits are already represented in the current master ancestry through the earlier team integration. Completing this pending merge using an ordinary merge commit preserves both current HEAD history and the newer Yassin backend parent. Do not squash, rebase or create another merge while this one is pending. Do not claim the Phase 1-6 working-tree changes are already committed.

## Reviewable file manifest

`FINAL_STAGING_MANIFEST.txt` is an explicit Git pathspec list of every pending source/migration/test/config/documentation/report file selected for the final commit, including the manifest itself. Each line uses `:(literal)` so filenames are not interpreted as wildcards. Review its complete contents before approving it. It excludes generated dependencies/build output, ignored test tools and private credentials. It includes existing additive migrations and all phase reports/tests necessary for the full system.

The following original untracked Milestone 1 copies stay outside this plan and remain untouched:

- `docs/milestone1-report/Campus Finance - Milestone 1 Report.pdf`
- `docs/milestone1-report/Milestone1_Report.html`
- `docs/milestone1-report/Milestone1_Report.pdf`

All other Milestone 1 report files and historical commits remain preserved. No `.env` secret, node_modules, vendor, tmp, dist, log, database dump, runtime or cache is selected. `.env.example` is intentional source configuration with blank credentials, not a secret environment file.

## Commands for Eyad after explicit approval only

Run from the repository root. These commands are prepared, not executed. Stop immediately if the branch, HEAD, pending merge parent or unresolved status differs; review the new state before proceeding.

```powershell
$env:GIT_OPTIONAL_LOCKS='0'
if ((git branch --show-current) -ne 'integration/m2-final') { throw 'Unexpected branch' }
if ((git rev-parse HEAD) -ne 'a5a2ab9f2dfa861e73db4c9c47d34c32e10e4208') { throw 'HEAD changed; review first' }
if ((Get-Content -LiteralPath (git rev-parse --git-path MERGE_HEAD) -Raw).Trim() -ne '1bb3e0016e24f1a3823bb2af6372d98ee3348856') { throw 'Pending merge changed' }
if (git ls-files -u) { throw 'Unresolved merge entries' }
git status --short --untracked-files=all
Get-Content -LiteralPath docs/FINAL_STAGING_MANIFEST.txt
git diff --check

# Only after reviewing/approving the literal file list and final working tree:
git add --pathspec-from-file=docs/FINAL_STAGING_MANIFEST.txt
git diff --cached --check
git diff --cached --stat
git diff --cached --name-only
git diff --cached -- backend src .github scripts

# Confirm no secret/generated/unrelated Milestone 1 copies are in the staged list.
# This completes the EXISTING merge and records all approved final file versions:
git commit -m "feat: complete Campus Finance Milestone 2 integration and verification"
git rev-list --parents -n 1 HEAD
git log --graph --oneline --decorate -12
git status --short

# After checking the commit has both preserved parents and reviewing remaining work:
git push -u origin integration/m2-final
```

The merge commit must have the two parent SHAs listed above. A rejected push requires inspecting remote history; never force-push or reset to work around it. Do not delete preserved untracked reports or ignored test evidence as a cleanup shortcut.

Open a PR from `integration/m2-final` to `master` using `FINAL_PR_DESCRIPTION.md`, after push approval. Verify GitHub Actions on the actual resulting commit. Any later master integration is a separate review/approval step; no merge-to-master command is authorized by this document.

## Packaging

Use the approved final commit for the source deliverable (for example `git archive` after it exists); do not zip the current entire desktop workspace. Upload the three-page final report and the separately recorded two-minute demo with the running source into the team's submission Drive. Sharing settings, the official sheet entry, actual LogRocket evidence and deadline arrangements remain owner tasks.
