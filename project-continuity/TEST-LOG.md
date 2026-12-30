# TEST-LOG — what was actually run

Rule: record only what really ran; never mark unrun checks as passed. Append new entries at the bottom of each section.

## Environment (sandbox)
Linux 6.18, **PHP 8.3.6**, Node v22.22.0, Composer 2.8.12. The Laravel app **cannot boot here**; the PHPUnit suite is **not runnable** locally.

## Commands executed in this inspection (2026-11-06)
| Command | Result | What it proves |
|---|---|---|
| `composer check-platform-reqs` | **FAILED** for `php`: installed 8.3.6; `spatie/laravel-activitylog` requires `^8.4` (all extensions OK) | The sandbox cannot satisfy the lockfile; explains why tests cannot run here |
| `php artisan --version` | **FAILED** (`In Request.php line 117 …`, output truncated) | App cannot boot on PHP 8.3 here (hypothesis: platform mismatch); not investigated further because the cause is already known |
| `git status`, `git log`, `git rev-list --count origin/main` (=256) | OK | Repo state as documented |

## Checks run earlier in the session (from visible history)
| Check | Result | Notes |
|---|---|---|
| `vendor/bin/pint --dirty --format agent` before each commit | passed/fixed (all PRs #241–#251) | style only |
| `node --check` / `node --input-type=module --check` on `public/guide/guide-engine.js`, `public/customer-app-sw.js`, scanner/enroll inline modules | passed | syntax only, no execution of third-party code (auto-mode denied running downloaded npm code) |
| `php -l` on new PHP/test files | passed | syntax only |

## CI evidence (GitHub Actions, matrix PHP 8.4 + 8.5) — the real verifier
| PR / head | 8.4 | 8.5 | Notes |
|---|---|---|---|
| #241 `77bdf9a` | PASS | PASS | after fixing 4 initial failures (null defaults on fresh rows; `->each->delete()` on relation) |
| #242 `7f41b19`… | PASS | PASS | first run: 8.5 FAIL on `GuideModuleTest` (`assertSame` 0.0 vs 0 after JSON) → `assertEquals` |
| #243 `34dde65` | PASS | PASS | |
| #244 `87cf735` | PASS | PASS | |
| #245 `3570faa` | PASS | PASS | |
| #246 `82abb5f` | PASS | PASS | |
| #247 first run | PASS (not seen) | **FAIL** `AttendanceTest › monthly summary…` (480 vs 880) | date-dependent test (run on the 2nd of the month); fixed with pinned clock → `a550750` PASS/PASS. Same run: 2,186 passed, 1 failed (~2,187 tests) |
| #248 `c60c4f4` | PASS | PASS | |
| #249 `32b870b` | PASS | PASS | |
| #250 `60d4a51` | PASS | PASS | |
| #251 `f339a6f` | PASS | PASS | CI re-run needed after this package is added |

| #251 `81a2847` (nightly **schedule** run, 2026-11-09) | **FAIL** | not seen | `TicketingBoxOfficeRulesTest › test_weekend_prices_apply_only_on_thursday_and_friday`: `Attempt to read property "amount" on null`. Cause: date-dependent test — it pins Nov 5/6/7 2026 but the base price came from the factory default `effective_from = now()->subDay()`, which post-dates the pinned dates once the real date passes Nov 7. Not caused by #251. Fixed by giving both prices `effective_from = now()->subYear()` in the test. 2,203 other tests passed. |

(Head SHAs abbreviated from session notifications; verify in GitHub.)

## Known date-dependent test hazards
Tests that pin fixed calendar dates (`Carbon::setTestNow('2026-…')`) can silently depend on the real date through factory defaults (`now()->subDay()` etc.). Seen twice: `AttendanceTest` (month boundary, PR #247) and `TicketingBoxOfficeRulesTest` (nightly run 2026-11-09). When writing such tests, give every price/date fixture an explicit, far-past start or pin the clock before creating fixtures. Other tests pin 2026-09/10 dates (e.g. under `tests/Feature/Seo/`) — NOT audited for the same hazard.

## Developer account (branch work 2026-11-14)
- `tests/Feature/DeveloperAccountTest.php` added (provisioning, idempotency, existing account, developer passes Gate, admin is not developer, hiding from non-developers, migration no-op under tests). **CI result: pending until the PR's checks are read — not yet recorded as passed.**

## Packages (branch work 2026-11-14)
- `tests/Feature/PackageTiersTest.php` added (explicit tier per module, default gold, bronze/silver behaviour, action tier, admin blocked, policy checks, role permission above package, developer bypass, developer-only page, role screen at bronze). **CI result: pending — not recorded as passed yet.**

## Package editing (branch work 2026-11-14, second step)
- 4 tests added to `PackageTiersTest` (module override, bulk-delete override, page stores only differences + reset, role-screen lock follows changes). **CI result: pending — not recorded as passed yet.**

## Package on public surfaces (branch work 2026-11-14, third step)
- `tests/Feature/PackageRoutesTest.php` added (customer app closed at bronze, developer passes, external API 403, public trip/lead 404, scheduled job filters). **CI result: pending — not recorded as passed yet.**

## Per-permission exceptions (branch work 2026-11-14, fourth step)
- 4 tests added to `PackageTiersTest` (exception higher / lower than module, beats bulk-delete rule, admin blocked in the Gate, page stores and resets). **CI result: pending — not recorded as passed yet.**
- **Owner-verified 2026-11-14 (owner's message, no screenshot):** after deploying #255 the developer account login worked on the real server (migration + role path confirmed). Not verified: the «بسته و مجوز» page, bronze behaviour.

## Modern theme (branch work 2026-11-14, fifth step)
- `tests/Feature/PanelAppearanceTest.php` added (off by default, stylesheet link on/off, `?classic=1`, no external URL in the CSS, page saves the switch). **CI result: pending.** The CSS itself has **never been seen rendered** by the AI.

## Sidebar options (branch work 2026-11-14, sixth step)
- 3 tests added to `PanelAppearanceTest` (defaults on / off, accordion script follows the switch and `?classic=1`, page saves the toggles). **CI result: pending.** The sidebar behaviour itself has **never been seen in a browser** by the AI.

## Collapsed sidebar rail (branch work 2026-11-14, seventh step)
- 1 test added to `PanelAppearanceTest` (rail style follows the switch and `?classic=1`). **CI result: pending.** Never seen in a browser; owner reported on 2026-11-14 that in collapsed mode items were not shown in order and asked for module icons only.

## Own rail icon per module (branch work 2026-11-14, eighth step)
- 1 test added to `PanelAppearanceTest` (every group has a rail icon and each icon renders to an `<svg>`). **CI result: pending.** Never seen in a browser.

## Hover flyout (branch work 2026-11-14, ninth step)
- `PanelAppearanceTest` now also asserts the flyout markup is part of the rail partial. **CI result: pending.** Behaviour never seen in a browser; owner reported the collapsed menu «became bad» without sub-menus on hover.

## Flyout hover fix (branch work 2026-11-14, tenth step)
- `PanelAppearanceTest` also asserts the flyout is appended to `<body>`. **CI result: pending.** Behaviour never seen in a browser.

## Dashboard in the collapsed sidebar (branch work 2026-11-14, eleventh step)
- `PanelAppearanceTest` asserts the rail CSS only hides items of groups with a rail icon. **CI result: pending.** Never seen in a browser.

## Executive dashboard (branch work 2026-11-14, twelfth step)
- `tests/Feature/ExecutiveDashboardTest.php` added (full-access user gets all six figures + charts, role without permissions gets none, bronze package drops silver modules even for admin, widget renders/refreshes/follows the switch, dashboard swaps old widgets, library self-hosted). **CI result: pending.** The charts have **never been seen rendered** by the AI.

## Dashboard script fix (branch work 2026-11-14, thirteenth step)
- Owner screenshot after deploying #264: banner + cards rendered, **no charts, clock stuck, no count-up** (script never ran). Fixed by moving the code to `public/js/executive-dashboard.js` (see DECISIONS). `ExecutiveDashboardTest` extended (loader follows the switch, `data-snapshot` and error box present, no CDN). `node --check` of the script passed in the sandbox. **CI result: pending.** Still not seen in a browser.

## Not run / gaps
- **No local test execution** (PHP version). No browser/e2e tests. No tests of the real host (cron, deploy script, `.htaccess`, storage symlink).
- **ONNX model execution never ran in CI or the sandbox**; on-device recognition is verified only by the owner's phone test (owner reported it recognised an object). No numeric accuracy measurement.
- JS (scanner, enroll, accuracy, prefetch, service worker) has **no automated tests**; Blade pages are only asserted to contain certain strings.
- Visual checks of pages were never done by the AI.
- Coverage gaps worth closing: guide scanner logic (rank/margin) as a JS unit test; deploy flow; dashboard widget permissions.

## Form-submission visibility fix (branch work 2026-11-18)
- Added `tests/Feature/FormSubmissionVisibilityTest.php`; changed `PeriodicFormReportTest`, `AiAssistantFormWorkflowToolsTest` (`view_all`). **Not run locally** (no `vendor/` in the sandbox, so neither `php artisan test` nor `pint` could run) — CI result to be recorded once the PR checks finish.

## Form drafts + autosave (branch work 2026-11-18)
- Added `tests/Feature/FormSubmissionDraftTest.php` (save without validation, update-not-duplicate, autosave empty/unchanged/changed, resume + submit converts the same record, other user's draft not reopenable, privacy from admins, tabs, delete, round trip of number/date/checkbox/GPS/table). **Not run locally** (no `vendor/`; `composer install` timed out at the proxy) — CI result to be recorded once the PR checks finish.

## Contractors registry (branch work 2026-11-18, phase 1)
- Added `tests/Feature/ContractorTest.php`. The pure-PHP helpers were run directly in the sandbox: `IranianIdentity` — national code `0499370899` valid / `…98` invalid, IBAN `IR062960000000100324200001` valid / `…02` invalid, name-key and digit folding as expected (this caught two swapped sample values in the first draft of the test). The Livewire/Filament tests were **not run locally** (no `vendor/`) — CI result to be recorded once the PR checks finish.

## Contractor form field (branch work 2026-11-18, phase 2)
- Added `tests/Feature/FormContractorFieldTest.php` (own/shared accepted, inactive and other-company refused, snapshot survives a later edit, print/Word/merged document, draft round trip, deleted contractor still shown). **Not run locally** (no `vendor/`) — CI result to be recorded once the PR checks finish.

## Contractor details in the document text (branch work 2026-11-18, phase 3)
- Extended `tests/Feature/FormContractorFieldTest.php` (every detail placed in a text, chip form, snapshot survives an edit, empty/invalid/non-contractor tags, the picker's tag list). **Not run locally** (no `vendor/`) — CI result to be recorded once the PR checks finish.

- **Caught by CI (PR phase 3, 6 `SystemGuideTest` failures, PHP 8.5 run):** the training-centre paragraph about `{{contractor.name}}` tags was written inside a Blade view, where `{{ … }}` is an echo — «syntax error, unexpected identifier». Fixed by wrapping that paragraph in `@verbatim … @endverbatim`. Rule for next time: any literal `{{` in `system-guide.blade.php` needs `@verbatim`.

## Task-table field (branch work 2026-11-18, phases 1-2)
- Added `tests/Feature/TaskTableFieldTest.php` (type exists, `tasks.source_key` + unique index, old tasks unaffected, clean rows with stable row ids, validation of title/active assignee, empty table, draft round trip incl. half-filled row, print + merged document). **Not run locally** (no `vendor/`) — CI result to be recorded once the PR checks finish.

- **Caught by CI (task-table PR, PHP 8.5, 1 failure of 2304):** the form's priority Select hands the enum itself (`TaskPriority`) to the value, not its string — `TaskTableRows::normalize()` cast it with `(string)` and crashed. Fixed (`priorityValue()` accepts enum or string; the Select default is now the string value). Only the new test caught it.

## Tasks from the task table (branch work 2026-11-23, phase 3)
- Added `tests/Feature/FormTaskGenerationTest.php` (one task per row with every field, nothing from a draft or a pending form, idempotent, rejected cancels open tasks and keeps finished ones, inactive/missing assignee skipped without blocking the approval, status shown back + task in the assignee's list, forms without the field unaffected). **Not run locally** (no `vendor/`) — CI result to be recorded once the PR checks finish.

## Procedure for recording future results
1. After pushing, read the `PHP 8.4` / `PHP 8.5` check runs for the exact head SHA.
2. Add a row under "CI evidence": PR, short SHA, result per PHP version, failing test names + one-line cause + fix.
3. For anything the owner verified manually, note it as "owner-verified (screenshot/message)", with date.
4. Never record "PASS" for a check you didn't see complete.

## 2026-11-23 — Complete a generated task from the form detail

- Added Livewire coverage for completing an assigned row, rejecting a call on another assignee's row, reflecting the completed status and preserving the timestamp on retry. The PHPUnit suite needs a checkout with dependencies.

## 2026-11-23 — Personal urgent tasks dashboard

- Added dashboard coverage for discovery, deadline order, the ten-record limit, ownership, priority, open status and a required deadline. PHP tests were not executed locally because PHP and Composer are unavailable.

## 2026-11-29 — Word form import

- PHP 8.5.13 / PHPUnit 12.5.35: `vendor/bin/phpunit --filter WordFormImportTest` passed (4 tests, 49 assertions). Covers the Filament upload action, persisted fields and escaped merge text, warnings, malformed/no-field archives and create permission.
- Real owner documents and browser interaction remain untested.

### Refined Word field detection

- PHP 8.5.13 / PHPUnit 12.5.35 passed 74 related tests and 429 assertions. An independently generated Persian DOCX also produced five fields, including both table types and a Jalali date from a Word dot leader.
- Owner documents and the interactive browser flow remain unverified.

### Optional smart review of Word imports

- PHP 8.5.13 passed 35 related tests (283 assertions), including the upload wizard with a mocked provider, source text preservation, invalid suggestion IDs, and fallback. The provider call is not repeated on save.
- Live provider and owner documents remain unverified.

### Commission minutes Word layout

- PHP 8.5.13 passed 51 related tests (364 assertions), including abbreviated fixtures for modern and fallback text boxes, dotted continuations, Wingdings checkboxes and task column mappings.
- The supplied Word file was imported directly against a temporary database. It produced 32 fields, including eight checkbox fields, two signatures and one task table. The report appeared once, no dotted runs remained, and no task was created by importing the inactive template. The supplied document is outside the repository.

### Form template preview

- PHP 8.5.13 passed 53 related tests (392 assertions), including inactive and empty template previews, permission enforcement, and no persistence when closing or calling the preview action. No browser test was run.

### Word report grids with fixed labels

- PHP 8.5.13 passed 57 related tests (426 assertions), including fixed-label grid detection, per-cell preview adjustments, and placement of answers in the merged document.
- A local import and test submission with the supplied media DOCX produced 18 numeric answers and nine explanations in the correct table cells. The separate task table remained a task table. The source file is outside the repository.

### Dashboard widget order

- PHP 8.5.13 passed 50 dashboard and system guide tests (277 assertions). The dashboard discovery test verifies that both charts precede urgent tasks and today's follow-ups immediately follow them.

### 2026-12-30 — چرخه محلی کارمند/مدیر دبیر هوشمند
- PHP 8.4.29، SQLite مصنوعی: مرحله کارمند، 71 آزمون دبیرخانه / 940 assertion؛ بعد از افزودن بررسی مدیر، 13 آزمون اختصاصی WorkAgent / 137 assertion موفق.
- سه عملیات کارمند و دو عملیات مدیر، تأیید صریح، عدم تکرار، محدودیت ناظر، جلوگیری از تحویل با چک‌لیست باز، و ثبت نتیجه بدون بستن خودکار بررسی شدند.
- CI خارجی و تولید واقعی انجام نشده‌اند.
- اولویت‌های شروع گفتگو و اقدامات مجاز پرونده: 74 آزمون دبیرخانه / 986 assertion با تنظیمات فارسی تأیید شد. اجرای کامل نخست بدون APP_LOCALE=fa پنج خطای مربوط به محیط تنظیمات زبان داشت؛ بازآزمایی 19 تست همان ماژول‌ها با locale موجود در .env.example همگی موفق (210 assertion). اجرای کامل نسخه نهایی با تنظیم صحیح فارسی در جریان است.
- نسخه 305 بدون schema: full suite PHP 8.4.29، محیط فارسی طبق .env.example: 2415 passed / 2417 total، 2 skipped، 8848 assertions، صفر خطا/شکست. نسخه 306 حافظه و package tiers: 97/97، 1192 assertions، SQLite مصنوعی؛ نه CI خارجی/سرور.
- محاوره‌ای: 79 آزمون دبیرخانه / 1021 assertion؛ پذیرش/رد تمدید: 81/1046؛ تغییر مسئول: 83/1068؛ پیوست خصوصی: 85/1086. پایلوت مستقل چرخه و زمان‌بند: 3/60. مرورگر واقعی: نصب مرورگر موجود نبود و دانلود رسمی HTTP 403؛ آزمون UI واقعی و CI خارجی ادعا نمی‌شود.
- Full suite با locale فارسی: نسخه حافظه 2418 passed / 2420 total، 2 skipped، 8867 assertions؛ نسخه گفتار محلی 2420/2422، 2 skipped، 8883 assertions؛ نسخه تمدید 2422/2424، 2 skipped، 8908 assertions؛ همه بدون failure/error.
- تغییر مسئول/پیوست: full suite نسخه قبل از پایلوت 2426/2428، 2 skipped، 8948 assertions؛ نسخه پایلوت 2427/2429، 2 skipped، 8982 assertions. مرحله بله mock: 89/89 دبیرخانه، 1158 assertions (HTTP fake, preventStrayRequests). هیچ CI خارجی یا داده واقعی در کار نبود.
- نتیجه نهایی بسته محلی دبیر + بله، PHP 8.4.29، تنظیم فارسی و SQLite مصنوعی: 2430 passed / 2432 total، 2 skipped، 9020 assertions، صفر failure/error. آزمون مرورگر اجرا نشد (عدم دسترسی به Chromium). هیچ CI خارجی یا انتشار واقعی انجام نشده است.
