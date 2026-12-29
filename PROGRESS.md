# Progress

Updated after every step. Newest round first.

## Now
📍 **Now:** Step 6 of 6 — done; waiting for your one merge
📊 **Progress:** ▓▓▓▓▓▓▓▓▓▓ 100% done / 0% left
✅ **Just finished:** 17 bugs fixed with tests (3 more in the evening pass); report in `docs/bug-hunt-2026-12-22.md`
⏭️ **Next:** your next request
⚠️ **Waiting for you:** merge only the top PR (Round 13) with **Create a merge commit** · cash-out names in two scripts? · gift bonus OK? · alert on failed jobs? (QUESTIONS F)
⏱️ **Time left (estimate):** none for Round 13

## Round 13 — deep bug hunt (one PR on top of #116)
- [x] 1. Read the project; rebuild tools and the local copy; baseline (652 tests)
- [x] 2. Automatic checks: page sweep, form sweep, double-tap tests on MySQL, every link, background jobs
- [x] 3. Read the code for wrong results (least-tested parts first)
- [x] 4. Fix 14 bugs one by one, each with a test that failed first
- [x] 5. Run everything: 671 tests on SQLite + MySQL, Pint, Larastan, sweeps again
- [x] 6. Final review of the whole diff (found and fixed one change in behaviour of my own), report, top PR
- [x] 7. Evening pass: safety scan, admin app checks, bugs 15–17 (signal close, contest cancel, prize budgets)

## Round 12 — bug hunt + speed (one PR on top of #106)
- [x] 1. Know the project + baseline (625 tests, 2 failing on 1 Dec; speed on a big copy)
- [x] 2. Bug hunt: dates and months on 7 dates, migrations rollback, jobs, broken input (fuzz)
- [x] 3. Security + privacy: history secret scan clean, Symfony + cross-spawn advisories fixed
- [x] 4. Speed: Money health, Badge bonus, accounts, member pages (measured before/after)
- [x] 5. Accessibility (axe 0), Chrome + Firefox + WebKit (0 problems)
- [x] 6. Release readiness: deploy steps, rollback, phone checklist (in the report)
- [x] 7. Report + top PR #116 with CI green

## Round 11 — guides + full site test (PRs #104 → #105 → #106)
- [x] 1. Check Job 1 (guides, Help, wizard, tour) against the new list
- [x] 2. Fill the gaps: builder pictures in the screenshot script, cheat sheet, PDF (#104)
- [x] 3. Clean start: reset, `km:story`, demo data
- [x] 4. Money story in the browser (55/55; 60,050 / 5,780 / 54,270 = 90.4%)
- [x] 5. Crawl every page × 13 kinds of people × 5 screen sizes × light/dark + 125% text (5,986 visits)
- [x] 6. Flows (shop, member, admin), race tests, accessibility (axe-core), Lighthouse
- [x] 7. Fix the 11 bugs, each with a test or a browser check (#105)
- [x] 8. Run everything again: all tests on SQLite + MariaDB, Pint, Larastan, admin build, audits, CI green
- [x] 9. Report: SECURITY_REPORT, QUESTIONS #181–#182, handover (#106)

## Earlier rounds
- [x] Round 10 — Home page builder (#100 → #103)
- [x] Round 9 — guides, Help centre, setup wizard, welcome tour
- [x] Rounds 1–8 — see handover.md
