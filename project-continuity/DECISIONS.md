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

## 2026-11-14 — Hover flyout on the collapsed sidebar
- **Decision (owner: "when the mouse is over a module in the closed menu, its sub-menus must open"):** in rail mode each module icon opens a **flyout** with the module's pages on hover (title = module name, each page with its own icon, active page highlighted). The flyout is built once by the `sidebar-rail` script from the open sidebar's items (cloned `a`/icon/label), shown with CSS `:hover`/`:focus-within`, `position: fixed` and placed beside the icon on `mouseenter` (RTL aware, clamped to the viewport) so the sidebar's own scrolling cannot clip it. The 0.5rem transparent padding on the flyout keeps hover continuous between icon and flyout. The earlier native `title` tooltip was dropped.
- Never seen in a browser; owner can turn the whole rail behaviour off with «منوی کناری قابل جمع‌شدن باشد».
- **Fix (owner: "the sub-menu closes when the mouse moves onto it"):** the flyout is now appended to `document.body` instead of inside the sidebar group (a sidebar with `transform`/`backdrop-filter` — the modern theme adds the latter — becomes the containing block of `position: fixed` children and offsets them, leaving a gap that ended the hover), and opens/closes from script with a 180 ms close delay (`mouseenter`/`mouseleave` on both the icon and the flyout, `focusin`/`focusout` for keyboard). Only one flyout is open at a time; they close on rail toggle and resize. Still never seen in a browser.
- **Fix (owner: the home/dashboard item vanished in the collapsed menu):** Filament renders ungrouped pages (the dashboard) inside a label-less `.fi-sidebar-group`, and the rail CSS hid every `.fi-sidebar-group-items`. The hiding now applies only to groups that got a rail icon (`.pm-rail-has`, added by the script), so ungrouped pages keep Filament's own icon-only rail entry. Not seen in a browser.

## 2026-11-14 — Animated live management dashboard (ECharts)
- **Library choice and a correction:** the owner asked for ApexCharts or ECharts. **ApexCharts' current versions are not MIT** (npm package 8.x: community licence only for organisations under USD 2M; *«Embedding in a product or platform used by other people»* needs the paid OEM licence) — the earlier chat answer that listed it as MIT was wrong for current versions. This project is a product sold to customers, so **Apache ECharts 6.1.0 (Apache-2.0)** was vendored unchanged into `public/vendor/echarts/` (with LICENSE, NOTICE, README) — no CDN, same pattern as the other `public/vendor/*` libraries.
- **What:** `ExecutiveDashboardWidget` (Filament widget, sort −10, full width) on the panel home: hero banner (greeting, Jalali date, live clock), count-up key-figure cards with sparklines, revenue area chart (14 days), occupancy gauge, booking-status donut, pipeline bars. Data from `App\Domain\Dashboard\ExecutiveSnapshot::forUser()`; **each section only if `$user->can('<module>.view_any')`** (roles + software package both apply). Live: `wire:poll.30s` → `refreshSnapshot()` → event `executive-dashboard-updated` → charts animate to the new numbers. The chart area is `wire:ignore` (JS owns it); dark mode rebuilds the charts; `prefers-reduced-motion` respected; RTL (axes inverted, y-axis on the right).
- Switch: «داشبورد مدیریتی زنده و انیمیشنی» on «ظاهر پنل» (`modern_dashboard`, **default on**). While on, `Dashboard::getWidgets()` drops `GanjnamehStatsOverview`, `RevenueTrendChart`, `BookingStatusChart` (replaced); off → the previous widgets return.
- Never seen in a browser; ECharts options written from its documented API.
- **Fix after the owner's first screenshot (2026-11-14): banner and key-figure cards showed but the clock stayed «--:--:--» and no chart drew** — the page script never ran. Cause (most likely): the widget is lazy-loaded by Livewire and its `@script` / `@assets` blocks did not execute there. The logic now lives in a plain file `public/js/executive-dashboard.js`, loaded by a `BODY_END` render hook (`filament.partials.executive-dashboard-loader`, only while `modern_dashboard` is on). It finds every `.xd` element itself (MutationObserver, so lazy-loaded widgets work), reads the data from the element's `data-snapshot`, loads ECharts from `public/vendor/echarts/` only when needed, listens for the `executive-dashboard-updated` DOM event, and **shows any error in a red box on the dashboard** (`data-role="error"`) instead of failing silently. Clock and count-up work even if ECharts cannot load. Still not seen in a browser by the AI — the red box exists so the next screenshot tells the cause.


## 2026-11-18 — «مشاهدهٔ فهرست» no longer means «see everyone's forms»
- **Bug (owner, with screenshots):** a role with «فرم‌ها و کارتابل تأییدات ← مشاهدهٔ فهرست» (`form-submissions.view_any`) saw **every user's submissions** in the «همه» tab. Cause: `FormSubmission::scopeVisibleTo()`/`isVisibleTo()` treated `view_any` as the elevated «see all» permission, but `view_any` is also the standard permission needed just to open the page — so everyone who could open it saw everything.
- **Decision:** new dedicated permission **`form-submissions.view_all`** («مشاهدهٔ فرم‌های همهٔ کاربران»), declared through a new optional `extra_actions` key on a resource in `config/access-control.php` (read by `SyncAccessControlPermissions::allPermissionNames()` / `groupedDefinitions()`; the role screen shows it automatically, created when the roles page is opened or `access-control:sync` runs). `FormSubmission::canSeeAll($user)` = `admin` role (includes developer) **or** `view_all`. Everyone else sees only: own submissions, ones they acted on, ones awaiting them.
- **Applied to:** the list/view/print/word/file routes (via `visibleTo`/`isVisibleTo`), `PeriodicFormReport::canSelectOtherUsers()`, the dashboard KPI + `GanjnamehStatsOverview` pending count, and **every submission read in the AI assistant engine** (`visibleFormSubmissions()` / `onlyVisibleSubmissionInstances()` in `HasAiAssistantEngine`: summary, comparison, search, decision summary, compliance, SLA/bottleneck/approver tools) — the assistant previously read all submissions unscoped.
- **Consequence for existing roles:** roles that relied on `view_any` to see everything now see only their own until the owner ticks the new box for them (deliberately not auto-granted — that would keep the leak).
- Tests: `FormSubmissionVisibilityTest` (+ `PeriodicFormReportTest` / `AiAssistantFormWorkflowToolsTest` updated to `view_all`). Not run locally (no vendor/PHP deps in the sandbox).

## 2026-11-18 — Form drafts + one-minute autosave («ذخیره پیش‌نویس»)
- **Request (owner):** long forms need save-and-resume; autosave every minute.
- **Decision:** a draft is a `FormSubmission` with `status = draft` **and `submitted_at = NULL`** (`isUnsubmittedDraft()`, scopes `unsubmittedDrafts()` / `submitted()`). Using `submitted_at` as the marker keeps every older row/test that is merely «Draft» by status (the factory default, the external API's momentary create-then-submit) from being mistaken for a draft. A real submission always gets `submitted_at` on its way in.
- **Logic** lives in `App\Domain\Forms\FormSubmissionDraft` (`save()`, `stateFor()`, `hasContent()`, `fingerprint()`); only the template's *general* fields are stored. `CreateFormSubmission` got `saveDraft()` (button «ذخیره پیش‌نویس», no validation, files stored), `autosaveDraft()` (called by `wire:poll.60s` from the `filament.forms.draft-autosave` view; skipped for an empty or unchanged form; **never stores new file uploads** — it would duplicate them every minute) and `?draft=ID` to reopen (own draft only; otherwise a notice and redirect). Submitting from a draft converts **that** record (no second row).
- **Privacy:** `isVisibleTo()` / `scopeVisibleTo()` hide an unsubmitted draft from everyone but its author — admins and `view_all` holders included. New list tab «پیش‌نویس‌های من» (badge = count); «همه» and «ارسالی‌های من» exclude drafts; table actions «ادامهٔ پیش‌نویس» / «حذف پیش‌نویس» (owner only; deleting does not remove an uploaded file from storage).
- **Caveats:** written without a browser or local test run (no `vendor/` in the sandbox): the signature pad / GPS picker / file field restore after reopening a draft is unverified in a real browser. `Filament\Schemas\Components\View` and `Livewire::withQueryParams` were used from memory of the v4/5 API.
- Tests: `FormSubmissionDraftTest`.

## 2026-11-18 — Contractors registry (phase 1 of «پیمانکار در فرم‌ها»)
- **Plan (owner-approved, phased, one PR each):** 1) registry + admin page + permissions; 2) form field type «انتخاب پیمانکار» storing the contractor id **plus a snapshot** of its details (so editing a contractor never rewrites a signed form), shown/printed/Word-exported/drafted/AI-readable; 3) auto-fill of other form fields from the picked contractor (designer-configured map; never overwrites what the user typed); 4) «+» button creating a contractor from inside the form (unverified until an admin confirms). Phase 5 (optional): link the contract archive's free-text `counterparty_name` to the registry.
- **Phase 1 built:** table `contractors` (nullable `company_id` = shared by all companies; `legal_type`; `name` + `name_key`; national/economic/registration ids; phone; address; representative; IBAN; `is_active`; `is_verified` (default true — phase 4 sets false for form-created ones); `created_by`; soft deletes), `Contractor` model (spelling-insensitive duplicate key, digits normalised, `availableTo($companyId)` = that company's own + shared, `snapshot()`), `ContractorResource` (modal CRUD, group «حقوقی و قرارداد», module `contractors`, package tier **silver** like forms), `IranianIdentity` helper (کد ملی check digit; شناسهٔ ملی شرکت only 11 digits — its check digit is not enforced so a real number is never refused; IBAN mod-97), rules `UniqueContractorValue` (per company and among the shared), `ContractorIdentifier`.
- **Nothing existing changes:** new table/menu only; the new permissions are given to no role (admin/developer see it). Delete = soft delete (no restore UI yet).
- Tests: `ContractorTest`. Not run locally (no `vendor/`).

## 2026-11-18 — «انتخاب پیمانکار» form field (phase 2 of «پیمانکار در فرم‌ها»)
- **New field type** `FormFieldType::Contractor` (`field_type = 'contractor'`, no migration — plain string column). In the form it is a searchable Select (`DynamicFormFieldBuilder::buildContractorSelect`): first 50 shown, then a name/national-id search on the server (never preloads thousands). It offers only **active** contractors of the form's own company (template → department → company) **plus the shared ones**; a validation rule re-checks that on submit, so a stale or hand-crafted id is refused. A template whose department has no company sees every contractor.
- **Stored as** `value_json = {id, name, legal_type, national_id, economic_code, registration_number, phone, address, representative_name, representative_role, iban}` — the id plus a **snapshot** taken when the form is saved (`valueColumns()`), so editing or deleting the contractor later never changes a form already submitted. A draft that is saved again re-snapshots; the final submit snapshots the contractor as it is at that moment.
- **Shown in:** submission detail, print, Word export (shared partial `form-submissions/partials/contractor.blade.php`), merged document («متن سند»: name + national id), drafts (`FormSubmissionDraft::stateValue` returns the id), the AI assistant (answers carry the snapshot; `search_form_submissions` matches the name via `value_json->name`). **Not** accepted through the external form-submission API (added to its unsupported types, like File/GPS/Table).
- **Not yet (phases 3–4):** filling *other* form fields from the picked contractor (e.g. a «national_id» text field), merge tags for individual contractor properties, and the «+» button to add a contractor from inside the form.
- Tests: `FormContractorFieldTest`. Not run locally (no `vendor/`).

## 2026-11-18 — Contractor details in the document text (phase 3 of «پیمانکار در فرم‌ها»)
- **Owner's need:** a form has a default text («متن سند»); the picked contractor's details must land at specific spots in it.
- **Decision:** the existing merge-tag system gets a dotted form **`{{field_key.property}}`** (regex `[a-zA-Z0-9_]+(\.[a-z_]+)?`, plain text and the RichEditor chip `data-id`). It resolves only for a field of type *Contractor* and only for `Contractor::MERGE_PROPERTIES` (name, legal_type, national_id, economic_code, registration_number, representative_name, representative_role, phone, address, iban); anything else renders `[کلید فیلد نامعتبر: …]` like any bad key, an empty detail renders `..........`. Values come from the **snapshot saved with the submission** (never the live contractor). Digit details (`DIGIT_PROPERTIES`) are shown in Persian digits; text is escaped. Plain `{{contractor}}` still shows name + national id.
- The editor's merge-tag picker (`FormTemplateForm::documentMergeTags`) lists one extra entry per property under every Contractor field.
- **Deliberately not done:** copying the details into *other form fields* while the form is being filled (they would be editable duplicates that can drift from the registry). The document text reads them live from the snapshot instead. If the owner still wants editable copy-fields later, it is a separate small step (designer maps property → field key).
- Tests: `FormContractorFieldTest` (extended). Not run locally (no `vendor/`).

## 2026-11-18 — «جدول وظیفه‌ساز» field + task source key (phases 1–2 of «فرم ← وظیفه»)
- **Owner's goal:** action items typed into a form (e.g. a weekly commission's resolutions) become tasks in the assigned users' panels, tick off automatically, and can later be analysed by the AI (week/month: done / not done). **Decision:** a **new field type** `FormFieldType::TaskTable` («جدول وظیفه‌ساز (دستورکار)»), leaving the ordinary «جدول» (`Table`) completely untouched.
- **Row shape** (`value_json`, list): `row_id` (stable uuid, kept across draft saves — `TaskTableRows::normalize()`), `title`, `assigned_to` (registered **active** user id), `due_date` (Y-m-d), `priority` (`TaskPriority`, default `neither`), `note`. In the form every row requires شرح and مسئول (so no task will ever be ownerless); max 200 rows; a completely empty row is dropped, a half-filled one is kept (drafts lose nothing). Repeater is the stacked layout (not `->table()`) because the hidden `row_id` input must survive.
- **DB:** `tasks.source_key` (nullable string 64) + unique index `(source_type, source_id, source_key)` — «one task per source row» as a database fact. Existing tasks keep NULL (NULLs are distinct → unaffected). Tasks already have the `source` morph; a form submission is the source.
- **Shown in:** submission detail, print, Word, merged document (shared partial `form-submissions/partials/task-table.blade.php`), drafts, the AI assistant (answers carry the assignee's name). Not accepted by the external form API.
- **Not yet (phase 3+):** creating the tasks (planned: on final approval, or on submit when the template has no workflow; cancel on reject/cancel; idempotent via the unique key), live checklist in the submission detail (tick ↔ task done), AI tools/report (server-side counts per week/month, a designated «تاریخ جلسه» field), carry-over of unfinished items.
- Tests: `TaskTableFieldTest`. Not run locally (no `vendor/`).

## 2026-11-23 — Tasks are made from «جدول وظیفه‌ساز» rows (phase 3 of «فرم ← وظیفه»)
- **When:** `FormSubmissionObserver::updated()` — the one place that already reacts to a submission reaching **Approved** (instantly for a template with no workflow, or after the last approval step). It archives the submission and now also calls `FormTaskGenerator::createFor()`. Drafts and pending forms never make tasks. Wrapped so a failure is `report()`ed and **never blocks the approval**.
- **What:** one `Task` per row: `task_type = FromForm`, title = شرح, `assigned_to` = the row's user, `assigned_by` = the submitter, `department_id` = the submission's, priority and due date (end of that day) from the row, status Todo, description = the note + «منبع: فرم … شمارهٔ …». `source` = the submission, `source_key` = the row's `row_id`; `firstOrCreate` on that triple plus the unique index = **idempotent** (running again creates nothing). A row without a title or with an assignee that is no longer an active user is skipped (the form requires both, so this only happens if the user was deactivated since).
- **Rejected/Cancelled after tasks exist:** `cancelFor()` cancels the still-open ones (Todo / In progress / Overdue); finished ones stay as history.
- **Status back in the form:** the task is the single source of truth. The submission detail, print, Word and merged document show a «وضعیت» column read live from the tasks (`FormTaskGenerator::statusesFor()`), so ticking a task done in the assignee's panel is what changes the form. No second copy is stored.
- **Not yet:** a tick directly inside the form's detail page, the AI tools/report (week/month counts, «تاریخ جلسه»), carry-over of unfinished items, notifying assignees beyond the task appearing in their panel.
- Tests: `FormTaskGenerationTest`. Not run locally (no `vendor/`).

## 2026-11-23 — Complete a generated task from the form detail (phase 4)

- Show «تکمیل وظیفه» on open rows assigned to the viewer on an approved submission, subject to the existing task edit permission. Recheck submission visibility, task origin, current assignee, status and permission on the server. Record completion on the existing task so the form and tasks panel show the same status.

## 2026-11-23 — Personal urgent tasks on the dashboard

- On the dashboard, show urgent tasks after the charts and immediately before today’s follow-ups.

- Use the «فوری و مهم» priority and include overdue tasks, ordered by `due_at` then ID. Show at most ten assigned to the current user and link to editing only when permitted.

## 2026-11-29 — Import a Word document as an inactive form template

- `WordFormImporter` reads bounded WordprocessingML from .docx uploads and maps labelled blanks and simple input grids to existing field types. It preserves escaped body text and inserts the form builder's merge tags.
- Creation and field writes share one transaction. Import uses the template create permission, records unresolved structures in the template description and redirects users who can edit to the existing editor.
- First release handles one file at a time. External AI, layout fidelity, Word content controls and approval routing need separate decisions after real files are evaluated.

### Refined Word field detection

- Read labelled blanks and Word dot leaders and classify a table before creating any fields. Use the existing task table only when the source clearly indicates tasks with action and assignee columns, or an authorized user selects that compatible type.
- Show the proposed classification and its reason before saving. The importer re-reads the upload and validates overrides server-side. Ambiguous or incompatible table layouts can be retained as document text.

### Optional smart review of Word imports

- The upload step offers an opt-in review using the active AI provider. Only bounded context around unmatched blanks and summaries of eligible tables are sent.
- AI identifies existing source positions and supported types. The importer validates suggestions, preserves source prose, and binds suggestions to the previewed file hash. The manager can override a table recommendation; provider failures fall back to the normal preview.

### Commission minutes Word layout

- Read the selected representation of Word text boxes once and retain their paragraph boundaries. Recognize independent checkboxes separately from option groups and fold dotted continuation lines into the preceding long answer where the source supports it.
- Recognize empty task grids with an explicit agenda heading and mapped action and assignee columns. Surface unsupported source columns and mappings in the preview, and continue to use the existing task-table schema.

### Form template preview

- The template list exposes a preview of the initial submission fields using the production field builder. It supports inactive templates, excludes fields filled later in workflow, and offers no submission or upload.

### Word report grids with fixed labels

- Preserve report tables with fixed row labels. Recognized input cells get ordered fields and merge tags in their original cells. Keep whole-table and individual-cell overrides in the preview without changing the task-table schema.

### 2026-12-30 — چرخه دبیر در گفتگو (محلی)
دریافت، شروع، تحویل برای بررسی، برگشت و تأیید نهایی از سرویس موجود DirectiveWorkflow با ثبت رویداد اتمیک و کلید عدم تکرار استفاده می‌کنند. مدیر فقط تحت نقش واقعی خودش عمل می‌کند؛ گردش کار فرم قدیمی مسیر مستقل دیگری ایجاد نمی‌کند. مخزن فعلاً عمومی و توسعه محلی است.
- اولویت‌های شروع گفتگو و پرونده پیگیری از داده زنده مجاز و ReminderEngine موجود، بدون افزودن زمان‌بند موازی یا ارسال بیرونی ساخته شد.
- حافظه حداقلی مرجع با نگهداری ۷ روزه، پاک‌سازی روزانه، عدم حفظ متن، اعتبارسنجی مجدد و بدون عملیات خودکار. تغییر schema فقط بسته جداگانه برای آزمون محلی است.
- پذیرش و رد تمدید به شناسه آخرین درخواست واقعی وابسته است؛ رد در تاریخچه ثبت و مهلت ثابت می‌ماند. تغییر مسئول به عضو فعال همان سازمان و پیش‌نمایش وابسته است. ثبت مدرک خصوصی جدا از ارسال نتیجه، با محدودیت نوع/حجم و شناسه عملیات.
- عبارت‌های محاوره‌ای فقط پیشنهادی برای پیش‌نویس‌اند؛ هیچ مدل یا کانال بیرونی برای تفسیر این متن فراخوانی نمی‌شود.
- بازوی بله از قراردادهای اجرایی موجود استفاده می‌کند و پیش‌نمایش بدون محتوای خصوصی، کد تأیید کوتاه‌عمر و هویت پیوندخورده دارد. گزارش گفتاری فارسی فقط در مسیر خواندنی محلی وارد می‌شود؛ انتخاب آزاد عملیات اجرایی و مدل خارجی فعال نشده‌اند.
