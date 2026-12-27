# دبیرخانه هوشمند مدیریت — طرح مصوب برای توسعه آزمایشی
Baseline: 83638fb1559278ece7caefcc7c31721219146d98. Branch: dot/management-secretariat. No production changes, no merge until owner returns.
Reference: chat spec v1.2 (2026-12-27), 17 phases. Phase completion requires tests and acceptance evidence; drafts do not certify release.

## Architecture / safety
- Separate domain `ManagementSecretariat` on top of existing CRM, data model for managerial directives independent of ordinary task status.
- Explicit active membership per company; no implicit permission from Laravel's legacy admin/developer/no-role Gate override. Chair sees authorized company; internal manager sees nonconfidential company directives and explicitly assigned confidential ones; execution staff see only their own. Issuer alone closes; no authority by mere technical role. Secretary access is limited to the mapped commission, added later.
- Existing Task and FormTaskGenerator are used only after explicit scope/read-write integration is tested; generic TaskResource and AI tools currently have broad access. Do not copy confidential content into globally readable tasks or allow generic task status to finalize a managerial directive.
- Existing forms unchanged: map commission to active FormTemplate; explicit source association and stable IDs, immutable finalized minutes, no duplicate tasks. Actual production mappings are not verified; owner must configure them before release.
- SQL/Laravel deterministic counts/overdue/dispatch, AI for scoped summaries and proposals only. No outgoing provider calls in test; fake services and synthetic data.
- Planned channels: database, WebPush, SMS.ir, Bale ordinary and business API with secure binding, message idempotency, privacy-preserving links, explicit owner confirmation for paid/live sends.
- 26 videos: record actual implemented screens with synthetic records; Farsi narration, captions, numbered arrows, per-page player. A lesson without video/narration does not count complete.

## Phases / acceptance gates
0 repo and UI/permission discovery; existing source verified, live mappings and real credentials not yet verified.
1 isolated additive data model / explicit permission checks; tests no implicit admin access, company boundary, private data.
2 create/assign + dashboard skeleton.
3 commission mapping/agenda/finalization and existing form preservation.
4 progress, work item/checklist/attachments, extensions and blockers.
5 issuer review/return/close/audit.
6 deterministic scheduler/notifications, idempotency failures.
7 dashboard/report drilldown and valid denominators, PDF/Excel.
8 restricted assistant tool and deterministic data.
9 analysis and progress/commission watchdog.
10 scheduled reports and interactive safe draft.
11 SMS/settings/receipts/fakes.
12 Bale identity and outbound reports/fakes.
13 authenticated two-way report/action/confirm/chat.
14 real screen video training/center.
15 independent review, security, migration, mobile/accessibility and pilot with synthetic data.
16 merge/production backup/deploy only after owner approval.
