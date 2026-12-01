# Bug hunt + speed — 2 December 2026

Branch `pr/99-bug-hunt`, stacked on #106 (Round 11). One top PR brings in everything.

## Short summary
- **17 bugs found and fixed.** The worst 2: members who paid on the 31st lost 3 paid days, and admin sale times were saved 3 hours early.
- **Speed:** Money health went from **7.0 s to 0.28 s** on a big shop. Member pages are now about **0.1–0.3 s**.
- **Tests:** 625 tests (2 failing on 1 December) → **652 tests, 0 failing**, on SQLite and MySQL, and on **7 tricky dates**.
- **Security:** git history clean, dependency audits clean again, broken input never crashes (35 server errors → 0).

## Bugs
| # | Where | What | How bad | Test that proves it | Fixed? |
|---|---|---|---|---|---|
| 1 | Membership, signals | Paid on the 31st: the 2nd month ended on the 28th, so **3 paid days were lost** on every short month | High | `MembershipTest`, `SignalsTest` (`…31st…`), `PeriodTest` | yes · 5e75fa3 |
| 2 | Admin: flash sales, bundles, contests | Browsers send UTC: a sale set for 10:00 was **saved as 07:00** (started 3 h early) | High | `AdminTimesTest` + browser test (New York, Tokyo, UTC) | yes · 88603ff |
| 3 | Admin: banners, coupons, products | Editors showed the **day before**; saving moved the date back 1 day each time | Medium | browser test: old build fails, new passes (18/18) | yes · 88603ff |
| 4 | Coupons, banners | "Ends on 13 March" stopped at **00:00 on the 13th** | Medium | `AdminTimesTest` | yes · 88603ff |
| 5 | Reports, dashboard, CSV names | From 00:00 to 03:00, "today" was **yesterday** (UTC date) | Low | shop-time test in 4 computer time zones | yes · 88603ff |
| 6 | Loyalty reward, streak badges, dashboard | "3 months in a row" counted **1 day late** for starts on the 29th–31st | Low | `PeriodTest`, `MembershipTest` | yes · 5e75fa3 |
| 7 | Database | Rolling back failed in **5 migrations** (MySQL and SQLite), so a release rollback would fail | Medium | `MigrationsTest` (all down + up) | yes · c29e902 |
| 8 | Monthly jobs | Badge bonus and top referrers ran at **one minute on the 1st**; a server down then skipped the month | Medium | `ScheduleTest` | yes · 90bd3a6 |
| 9 | Broken input (15 routes) | Lists or huge numbers where text or a date belongs gave **35 server errors** | Medium | `BrokenInputTest`; fuzz 2,000 API + 192 form posts → 0 | yes · 7c9d298 |
| 10 | Firefox: Home page builder | The preview showed a **bare page** (no CSS, missing pictures) | Medium | `WebSecurityTest`, `HomeBuilderTest` + Firefox run | yes · dcf47e9 |
| 11 | Firefox: admin | A blocked-eval error on **every admin page** | Low | Firefox run: 0 console errors | yes · dcf47e9 |
| 12 | Accessibility | Unlabelled boxes on 6 forms, a sideways table the keyboard can't reach, badge names 1.9:1, faded sections | Medium | axe: 64 checks → 0 problems | yes · df1f800 |
| 13 | Member wallet | Sorting money history by Amount put **300 before 123** | Low | `DataTablesTest` | yes · c073ef1 |
| 14 | Demo data | Made orders "later today" (future) and reset the clock | Low | `DemoDataTest` | yes · 4f7c071 |
| 15 | Testing guide | Started on the 21st or later, Abdi gets a 300 ETB reward the guide doesn't count | Low | `AbdiStoryTest` on 6 dates; `km:story` warns | yes · 4f7c071 |
| 16 | Tests | 3 tests failed on some dates (they assumed 30-day months; "-1 month" on 31 March is 3 March) | Low | `TEST_NOW` runs on 7 dates | yes |
| 17 | Dependencies | 5 Symfony advisories + 1 critical cross-spawn advisory | Medium | `composer audit`, `npm audit` | yes · ff7c53e |

## Speed (big test copy: 13,000 orders, 174,000 ledger lines; median of 5)
| What | Before | After |
|---|---|---|
| Admin → Money health | 7,045 ms | 285 ms |
| Admin → Badge bonus | 1,128 ms | 154 ms |
| Admin → Money accounts | 323 ms | 39 ms |
| Member home (`/account`) | 611 ms | 297 ms |
| Member earnings | 699 ms | 176 ms |
| Member wallet (45,000 lines) | 483 ms | 134 ms |
| Member team | 230 ms | 190 ms |
| Books check query (EXPLAIN "Using index") | 137 ms | 35 ms |
| Wallet balance query | 76 ms | 41 ms |
| Lighthouse phone: home, shop, product, membership, signals, login | 100 (Round 11) | 99–100 in all 4 scores, CLS 0, LCP 1.0–1.7 s |
| Shop pages (server, cached / uncached) | 0.6 ms / 16–50 ms | unchanged |
| Admin JS (first load, gzip) | 190.7 KB | 190.8 KB |

**Not reached:** Money health (285 ms) and member home (297 ms) are still above the 200 ms target on this extreme copy. A member here has 45,000 wallet lines, which is far more than any real member. The next step would be a summary table, which I'd only build if a real shop gets this big.

Production settings: gzip is on, static files are cached for 1 year ("immutable"), and `php artisan optimize` runs on deploy (all already in place). OPcache is on.

## Security
- **Secret scan:** gitleaks over the full history (140 commits, every branch): **nothing found, nothing to rotate.**
- **Dependencies:** Symfony updated to 7.4.24/25 and cross-spawn to 7.1.2. Both audits are clean.
- **Fuzz:** about 2,000 broken API requests and 192 broken form posts: **0 server errors** (35 before).
- **CSP:** the admin's policy also names the shop's own address for styles, pictures and fonts (needed by Firefox). Scripts stay "own site only".
- **Access control, XSS, CSRF, uploads, rate limits:** the existing attack tests from Rounds 3–11 all still pass.

## Tests
| | Before | After |
|---|---|---|
| Tests | 625 (622 pass, **2 fail**, 1 skipped) | **652 (651 pass, 0 fail, 1 skipped)** |
| Databases | SQLite + MySQL 8 | SQLite + MySQL 8 |
| Dates | today only | 7 dates: 31 Jan, 28 Feb 23:30, 29 Feb 2028, 31 Mar, 30 Jun 00:05, 31 Dec 23:50, today |
| Browsers | Chrome | Chrome, Firefox, WebKit: 192 page visits, 0 problems |
| Static analysis, style, admin build | clean | clean (Larastan 0, Pint ok, tsc ok, lint 0 errors, 7 old warnings) |

## What I could NOT test
- **A real iPhone or Android phone:** I used WebKit (Safari's engine) and phone screen sizes instead.
- **A live site:** there is none yet (domain and hosting are still open, QUESTIONS B).
- **Telegram and SMS for real:** still no keys, so only fakes are used.
- **Production hardware speed:** all timings come from my Docker copy.
- **GitHub zip downloads are blocked here**, so the PHP packages were installed from git sources. CI installs them normally.

## Honest scores (out of 10)
| Features | Reliability | Security | Speed | Design | Tests | Ready to release | **Overall** |
|---|---|---|---|---|---|---|---|
| 9 | 9 | 9 | 8.5 | 8.5 | 9.5 | 8.5 | **9** |

## The ONE PR to merge
The top PR from `pr/99-bug-hunt` into `main`. It contains #99–#106 too. Use **Create a merge commit**; GitHub then marks the older PRs as merged by itself.

### Deploy steps (server)
1. **Backup first:** `php artisan km:backup` (and copy the file off the server).
2. `git pull` (or upload the files), then `composer install --no-dev --optimize-autoloader`.
3. `php artisan migrate --force`. This adds 2 indexes to the ledger table, which takes seconds and doesn't lock the shop on MySQL 8.
4. `php artisan optimize`. This also empties the page cache.
5. Nothing new for `.env` or cron.

### Rollback plan
1. `php artisan migrate:rollback --step=1 --force` (removes the 2 indexes; tested).
2. Put back the previous code, then `composer install --no-dev --optimize-autoloader` and `php artisan optimize`.
3. If data looks wrong: restore the backup from step 1 (`docs/deploy.md` → Real restore).

### Real-device checklist (15–30 min)
1. Phone: open the shop, a product, add to cart, check out as a guest with a bank receipt.
2. Phone: sign in as a member: home, earnings, wallet (sort by Amount), team.
3. Admin on a laptop: make a flash sale for **10:00–12:00 today**. It must show "scheduled" until 10:00 and "live" after.
4. Admin: a coupon "Ends on" today. It must still work in the evening.
5. Admin: edit a banner and save without changes. The dates must stay the same.
6. Admin → Money health and Badge bonus: both open in about a second.
7. Admin → Home page in **Firefox**: the preview shows the real styles and pictures.
8. On an iPhone (Safari): the shop and the member home have no sideways scrolling.

## Your open tasks
- Answer: is stacking on #106 OK? (I did that; it's my recommendation.)
- Decide: **alert the Super Admin when a background job fails?** (QUESTIONS F; it's a new feature.)
- Merge the one top PR (Create a merge commit), then deploy with the steps above.
