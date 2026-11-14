# DECISIONS — chronological register

Dates before 2026-10-28 are not recoverable from this snapshot (**UNKNOWN**); order is by PR number where available. Status: CONFIRMED / INFERRED / NEEDS CONFIRMATION / SUPERSEDED.

| # | Date | Decision | Context / reason | Status | Affected | Revisit? |
|---|------|----------|------------------|--------|----------|----------|
| 1 | early (UNKNOWN) | Laravel + Filament admin, RTL Persian, Jalali dates | Product for Iranian group | CONFIRMED | whole app | no |
| 2 | early | **No third-party CDNs; self-host fonts/libs** | Users in Iran; CDNs slow/filtered | CONFIRMED (`.ai/rules/general.md`, #222 guard test) | views, vite, `public/vendor` | no |
| 3 | early | **No PDF library**; print-optimised Blade + browser print; Excel via openspout | Host constraints/simplicity | CONFIRMED (README + code) | `*PrintController`, `TableExports` | maybe |
| 4 | early | Dynamic RBAC from `config/access-control.php`; `Gate::before`: no-role users and `admin` get everything | Backward compatibility | CONFIRMED | `AppServiceProvider`, policies | **yes** — "no role = full access" is risky for staff rollout |
| 5 | early | Queue = database, drained by the every-minute schedule (`queue:work --stop-when-empty`) | No worker daemon on host | CONFIRMED | `routes/console.php` | no |
| 6 | early | Schedules use `Schedule::call(Artisan::call…)`, never `Schedule::command()` | `proc_open` disabled | CONFIRMED + test | `routes/console.php` | no |
| 7 | early | Deploy via panel button writing a flag file; external cron performs `git pull`/`migrate --force`/cache | No terminal on host | CONFIRMED (`DeploymentTriggerService`) | deployment | no |
| 8 | early | `public/build` committed | No Node on host | CONFIRMED | `public/build` | maybe |
| 9 | workflow | One PR per feature; **merge only on the owner's «مرج کن»** and only with green CI on PHP 8.4 + 8.5 | Owner control | CONFIRMED (owner instructions) | process | no |
| 10 | workflow | Squash merge with `expectedHeadSha` | Safe, linear history | CONFIRMED (practice) | GitHub | no |
| 11 | #237 (≈2026-10) | Migrations must be idempotent (`hasTable/hasColumn`) | Prod deploy aborted on existing table | CONFIRMED | new migrations | no |
| 12 | #240 | Auto-create missing permission rows when the roles page opens + daily `access-control-sync` | Deploy button doesn't run sync; role screen had no checkboxes | CONFIRMED | `ManageRoles`, `routes/console.php` | no |
| 13 | 2026-10-28 | **Smart guide: recognition runs in the browser** (onnxruntime-web WASM + DINOv2-small int8), not on the server | Zero token/API cost, privacy (frames never leave phone), cPanel can't run ML | CONFIRMED (owner approved pilot; attached the model) | `public/guide`, `public/vendor/guide` | after accuracy test |
| 14 | 2026-10-28 | Embedding = concat(L2(CLS), L2(mean patches)); cosine; match needs `best ≥ 0.700` and gap ≥ 0.030, two consecutive frames | Reduce false accepts between similar objects | CONFIRMED (code) — values are defaults to tune | `guide-engine.js`, `GuideSetting` | **yes** after real photos |
| 15 | 2026-10-28 | Guide is **off by default**; staff can preview while off | Experimental, unmeasured accuracy | CONFIRMED | `GuideSetting`, `GuideController` | when accurate |
| 16 | 2026-10-28 | Vendor `onnxruntime-web` 1.22.0 + model files into `public/vendor/guide` | No CDN rule; no build on host | CONFIRMED (owner implicitly approved when attaching the model) | repo size +35 MB | maybe |
| 17 | 2026-10-28 | Only anonymous events stored (`guide_events`); no images server-side | Privacy | CONFIRMED | `GuideController::event` | no |
| 18 | #244 | Videos default to published | Unpublished default hid videos from the owner | CONFIRMED | `VideosRelationManager` | no |
| 19 | #246 | Prefetch the model on `/app` open (skip Save-Data/2G; re-check every 3 days) | Avoid first-scan wait; cave has poor signal | CONFIRMED (owner asked) | `customer-app.blade.php`, `guide-engine.js` | after device tests |
| 20 | 2026-11-02 | Add admin-only **«گزارش خطاهای سرور»** page (tail of laravel.log, masked) | No terminal; third diagnosis blocked by missing logs | CONFIRMED (owner: «لاگ خوان را بساز») | `ServerErrorLog`, `ServerLogReader` | no |
| 21 | 2026-11-02 | Assistant: catch any `Throwable` in chat send, log + show cause to admins | Generic Filament "page load error" hid root cause | CONFIRMED | `AssistantFailureReporter` | no |
| 22 | 2026-11-02 | Sample data via an **admin button**, marker `[تست] `, additive only, no factories/Faker, not via migration/deploy | Real prod data must not be touched; migration data-fill is irreversible; Faker not installed in prod | CONFIRMED (owner chose hospitality + CRM) | `DemoDataGenerator`, `TestDataTools` | no |
| 23 | 2026-11-06 | Keep this `project-continuity/` package current in every PR; rule recorded in `.ai/rules/project-continuity.md` | Owner instruction | CONFIRMED | all PRs | no |
| 24 | 2026-11-06 | Phase-1 staff rollout: limited roles («پذیرش», «سرپرست پذیرش»), hotel basics only, train on sample data | Owner wants to start safely | NEEDS CONFIRMATION (advice given; owner hasn't picked deliverables) | `config/access-control.php`, roles | yes |
| 25 | 2026-11-02 | Git: use `merge -s ours` to publish a rebuilt branch after squash-merge because auto-mode denies force-push | Tooling restriction | CONFIRMED (practice) — **has a footgun** (dropped open-PR commits once; fixed by cherry-pick) | git workflow | prefer a proper fix if force-push allowed |
| 26 | 2026-11-06 | Root `README.md` rewritten as a short Persian pointer to `project-continuity/`; stale content removed | It had drifted from the code (PR #36 era) and misled new AIs | CONFIRMED (owner: «بله … باز نویسی بشه») | `README.md` | no |
| 27 | 2026-11-06 | The standing update rule now covers the in-app training centre (`/system-guide`) as well as `project-continuity/` | Owner: after each added capability both must be updated | CONFIRMED (interpretation of «مرکز آموزش» = NEEDS CONFIRMATION, see Q14) | `.ai/rules/project-continuity.md`, INSTRUCTIONS §0 | no |
| 28 | 2026-11-11 | **Versioning:** v1.0.0 frozen at branch `release/v1.0.0` (commit `0c93f43`); ongoing work is 1.1 (`VERSION` = `1.1.0-dev`); exports on request via `git archive` | Owner wants to hand out / restore «ورژن ۱» at any time | CONFIRMED (owner instruction) — tag push failed from sandbox, so a branch is the pointer; GitHub tag/Release to be created in the UI | `release/v1.0.0`, `VERSION`, INSTRUCTIONS §0b | when tags can be pushed |
| 29 | 2026-11-11 | Releases are built **by GitHub** through a manual `release.yml` workflow (tag + Release + zips), not by pushing tags from the sandbox | Tag push is denied (403) in the sandbox; owner wants versions built in GitHub | CONFIRMED (workflow written; NOT TESTED) | `.github/workflows/release.yml` | after first run |

## 2026-11-14 — Developer role and account («برنامه‌نویس»)
- **Decision:** role `developer` sits above `admin`. `User::hasRole('admin')` returns true for developers, so every existing admin check (Gate::before, documents, workflows, AI) covers them without edits; `User::isDeveloper()` tells them apart. The role and developer accounts are hidden from non-developers (UserResource/RoleResource queries, role select in the user form); the role cannot be deleted from the roles table.
- **Account creation:** migration `2026_11_20_100000_create_developer_account.php` calls `App\Domain\System\DeveloperAccountProvisioner` (idempotent; skipped when `app()->environment('testing')` so test databases stay empty). Only a **bcrypt hash** of a random password is stored in the repo; the plain password was given to the owner in the chat once and must be changed after first login. If the e-mail already exists the account keeps its password and only gains the role.
- **Why a migration:** host has no terminal; deploy runs `migrate --force`.
- **Not done yet (plan only, see OPEN-QUESTIONS Q17):** tiers/packages and the «مدیر کل» restrictions.

## 2026-11-14 — Software packages (برنزی / نقره‌ای / طلایی)
- **Decision:** every module (key of `config/access-control.php`) has a minimum tier in `config/license-packages.php`; `action_tiers` can raise single actions (`delete_any` → silver). The installation's tier is a singleton row `license_settings` (`LicenseSetting::current()`, default **gold** so existing installs lose nothing). `App\Domain\License\PackageGate` answers `allows($permission)`; `Gate::before` returns **false** for any module permission outside the package — for admins too — and **true** for developers. Policy abilities (`viewAny` on a model) are mapped back to the module permission through the `resources` model map, because admins would otherwise bypass at the outer check.
- Only developers see/change the tier (page «بسته و مجوز», `LicensePackages`, registered with `developer_only` so it is not offered on the role screen). The role screen shows permissions above the package as disabled with «(نیازمند بستهٔ X)».
- «مدیر کل» = the existing `admin` role (restricted by the package); no separate role built.
- **Why:** owner wants one software with sellable packages controlled only by the developer. **Limits:** only Gate-based checks are covered so far; customer-facing routes, API, scheduled jobs and the guide scanner are not yet package-gated.
- **Gate order matters (found by CI on the first push):** spatie/laravel-permission registers its own `Gate::before` at boot and grants any permission a role holds, which let a role keep a feature outside the package. The package check is therefore registered in `AppServiceProvider::register()` via `callAfterResolving(Gate)` so it runs **before** Spatie's callback. Do not move it back into `boot()`.

## 2026-11-14 — Developer edits what each package includes
- **Decision:** the defaults stay in `config/license-packages.php`; the developer's changes are stored in `license_settings.module_tiers` / `action_tiers` (JSON, **only differences from the config**, so later changes of the defaults still reach untouched modules). `PackageGate` reads them once per request (`effectiveModuleTiers()`, `actionTier()`). Page «بسته و مجوز»: one select per module (grouped like the role screen), the bulk-delete tier, a save button and «برگشت به پیش‌فرض» (clears both overrides).
- Granularity is **per module** (+ the global `delete_any` rule). Per-permission overrides are not built; add `permission_tiers` the same way if the owner asks.

## 2026-11-14 — Package also closes public pages, API and scheduled jobs
- **Decision:** middleware alias `package:{module}` (`EnsurePackageIncludes`) uses `PackageGate::allowsModule()`, i.e. the same developer-editable tier of an existing access module: customer app (`/app`, `/app/auth/*`, account routes) → `web-app-sections`; wallet → `wallet-settings`; trip planner (customer + `/trip/{token}`) → `trip-planner-settings`; smart guide (scanner, `/guide/*`, staff enroll/accuracy) → `guide-settings`; `/lead/*` → `lead-capture-forms`; `/feedback/*` → `guest-feedback`; gate offline sync → `gate-scanner`; AI assistant helper routes → `ai-assistant`; SEO OAuth/zip/print → `seo-dashboard`; external API → `external-api-clients`; WhatsApp webhook → `whatsapp-settings`; WP connector → `seo-wp-fleet`. Web answers **404**, API **403**; a signed-in developer always passes. The custom-domain root also checks `web-app-sections`.
- Scheduled jobs: `->when($packageIncludes('module'))` in `routes/console.php` for SEO (`seo-dashboard`), AI (`ai-assistants-hub`), trip reminders, gate anomalies, booking reminders, digital-project digest. Core jobs (queue, bookings holds, wallet, CRM) always run.
- **Not covered:** `/pay/*`, `/checkin/*` (treated as core booking flow), print/download routes that already depend on staff permissions, Livewire widgets outside routes.

## 2026-11-14 — Per-permission package exceptions
- **Decision:** `license_settings.permission_tiers` (JSON, permission → tier). `PackageGate::requiredTier()` returns the exception first; it beats the module tier and the bulk-delete rule, and can be lower or higher than the module. The page «بسته و مجوز» has a section «استثناهای مجوز» (repeater: permission + tier); «برگشت به پیش‌فرض» clears module, action and permission overrides.
- Order of precedence: permission exception → (module tier raised by the `delete_any` rule) → module tier → config default.

## 2026-11-14 — Modern admin theme (switchable)
- **Decision:** the modern look is **one plain stylesheet** `public/css/panel-modern.css` (no Vite build, no CDN, no new fonts; Vazirmatn stays) injected by a `PanelsRenderHook::HEAD_END` hook (`filament.partials.modern-theme`) only when `panel_appearance_settings.use_modern_theme` is on. **Default off** — deploying changes nothing. Page «ظاهر پنل» (`PanelAppearance`, module `panel-appearance`, bronze) flips it for everyone without a deploy; `?classic=1` in any panel URL forces the classic look (escape hatch if the CSS ever breaks the layout).
- **Look:** indigo/violet/cyan accent (overrides Filament's `--primary-*` variables), aurora gradient background, glass topbar/sidebar/cards, gradient hairline on stat cards, rounded corners, hover lift, focus rings, dark mode, `prefers-reduced-motion`.
- **Rollback levels:** (1) switch off on the page / `?classic=1`; (2) revert the PR; (3) restore release `v1.0.0`.
- **Caveat:** written without seeing the panel rendered (sandbox cannot boot the app); selectors are Filament v5 `fi-*` classes from memory of the docs — expect small tweaks after the owner's first look. Edit only `public/css/panel-modern.css` (cache-busted by file time).

## 2026-11-14 — Sidebar: collapsible + only the active group open
- **Decision:** two more switches on «ظاهر پنل» (columns `sidebar_collapsible`, `sidebar_accordion`, **default on**, independent of the modern theme): (1) Filament's `sidebarCollapsibleOnDesktop()` (icon rail on desktop); (2) navigation groups `->collapsed()` plus a small script (`filament.partials.sidebar-accordion`, BODY_END, on `alpine:initialized`) that sets Filament's Alpine `sidebar` store so only the group holding the active item is open, and closes the others whenever a group is opened. The script overrides the persisted (localStorage) group state on each page load on purpose.
- Read through `PanelAppearanceSetting::flag()` (one query per request, falls back to «on» if the column is missing during a deploy). `?classic=1` also skips the script.
- **Caveat:** the script relies on Filament's `fi-sidebar-group` / `fi-sidebar-item.fi-active` classes and the `sidebar` Alpine store; written without seeing the panel rendered. If it does nothing, Filament's own `collapsed()` still applies.

## 2026-11-14 — Collapsed sidebar shows one icon per module
- **Decision:** when the desktop sidebar is collapsed to the icon rail, only **one icon per module (navigation group)** is shown, in menu order — the group's **first page's icon**, titled with the module's name — instead of every page's icon. Implemented in `filament.partials.sidebar-rail` (BODY_END): a small script sets `html.pm-rail` from Filament's Alpine `sidebar` store (`isOpen === false` on a ≥1024px screen); CSS forces groups visually open and hides every item but the first (and sub-groups). Follows the `sidebar_collapsible` switch; `?classic=1` skips it.
- Filament forbids group icons together with item icons, so a distinct icon per module needs a larger change (give every group its own icon and drop item icons, or inject SVGs) — not done.
- **Caveat:** written blind (no browser); relies on `fi-sidebar-group`, `fi-sidebar-group-items`, `fi-sidebar-item` classes and the store's `isOpen`.

## 2026-11-14 — Own icon per module in the collapsed sidebar (replaces «first page's icon»)
- **Decision (owner asked: one icon per module, module name on hover):** `App\Filament\Support\NavigationGroupIcons::ICONS` maps every sidebar group to a Heroicon (outline); `filament.partials.sidebar-rail` injects one icon button per group (script builds `.pm-rail-group`, linking to the group's first page, `title` = module name) and, in rail mode (`html.pm-rail`), hides the groups' items. Pages keep their own icons in the normal (open) sidebar, so Filament's «group icon vs item icons» restriction is not hit.
- **New module group = new icon:** `PanelAppearanceTest` fails if a group in `config/access-control.php` has no entry in `NavigationGroupIcons::ICONS` (or an icon name does not render).
- Supersedes the 2026-11-14 «Collapsed sidebar shows one icon per module» entry (which showed the first page's icon).

