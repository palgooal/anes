# ANIS-RTC — RTC-00 Assessment Report (read-only)

## 1. Executive Summary
- **The approved scope excludes an internal meeting system.**
  - Project Overview 12.1 lists "إنشاء روابط الاجتماعات تلقائيًا، ونظام اجتماعات داخلي" as **out of MVP scope**. Sources: v1.1.0 and the scope document, section 4.12.
  - The scope document (2.13 and 4.6) says remote sessions run "عبر خدمة اجتماعات خارجية معتمدة" that the association approves.
  - So ANIS-RTC is a **scope change**. Before implementation it needs a change request (the next ID would be ANIS-CR-004) and association approval.
- **No documented requirement exists** for calling, video, WebRTC, recording, recording storage, consent to recording, or data residency. This is true of the SRS PDF, the scope document 0.5 and every Markdown document.
  - The only related decision is **DEV-PND-04**: whether remote sessions are audio, video or both. It is pending with the association.
  - My search of the SRS ran on text extracted from the PDF, and the extraction garbles parts of the Arabic. A manual reading of the PDF is still advisable.
- **The code has strong building blocks:**
  - authentication and codes;
  - booking ownership and provider eligibility;
  - a link visibility rule tied to booking status and time;
  - an audit trail that excludes session content;
  - encryption with `APP_KEY`.
- **The code has no media layer:** no rooms, access tokens, WebSockets, broadcasting, recording storage or retention.
- **Infrastructure is a hard constraint.** Production deploys through **cPanel Git** (BOOKING-ENGINE section 13), which is ordinary hosting. A self-hosted RTC setup (media server, TURN, UDP ports) cannot run there, so it needs separate infrastructure.

## 2. Existing Documentation Inventory

| Document | Version | Status | RTC relevance |
|---|---|---|---|
| ANIS-DOC-001 Project Overview | 1.3.8 | Owner approved for development (1.3.0); later updates Draft; association: none | 4.2 contact method, 8 sessions, 10 security, 11 principles, **12.1 out of scope**, 13.3 launch blockers, 14 pending decisions |
| DECISION-LOG | 0.15.10 | Owner approved; association pending | DEC-006, DEC-007, DEV-PND-04, SCOPE-PND-01 to 18, SR-1 to 9, LNK-1 to 8, ANIS-DEV-DEC-010 |
| Scope document 0.5 (`sources/*.docx`, DR-03) | 0.5 | Initial scope, not association-approved (14.4) | 2.13, 2.21, 3, 4.6, 4.12, 5.9, 5.10, annex A.5.29 to A.5.33 |
| SRS (`Anis_System_Requirements_Final.pdf`, DR-04) | No version | Source document | Remote sessions only; no calling or recording found |
| ANIS-SERVICES-001 and 002 | 1.0.0 | Owner approved | SVC-BR-06 (contact method is not service data), SVC-BR-67 (no deletion before a retention policy) |
| ANIS-AVAILABILITY-001 | 1.0.1 | Owner approved | Preliminary timing values, SCOPE-PND-18 |
| ANIS-BOOKING-ENGINE-001 | 1.1.22 | Mixed (approved sections plus Draft) | 14.7 LNK, 18 association decisions (item 10: meeting method), 19 deployment |
| ANIS-SERVICES-003 Traceability | 0.13.12 | Draft — Pending Owner Review | 12.11 LNK; the pending items are listed as pending (line 646) |
| ANIS-AUTH-OTP-001 | 0.3.1 | Draft | Authentication |
| ANIS-BOOKING-JOURNEY-001 | 0.1.4 | Draft | 11.3 regulatory review |
| ANIS-WHATSAPP-SETTINGS-001 | 0.1.8 | Approved | Notification channel |
| CHANGE-REQUESTS | 0.3.1 | — | CR-001, CR-002, CR-003, CR-PENDING-01; nothing for RTC |
| DOCUMENT-REGISTER | 0.5.22 | — | DR-01 to DR-16 |

**Not found as separate documents:**
- an SRS by that name (only the source PDF);
- Business Rules (spread across SVC-BR, BKE-BR and the decision log);
- an Architecture document (Overview 11 and section 13 of the design documents);
- an approved Roadmap (Overview, line 47: the ANIS-DEV-01 phases are "غير معتمدة");
- a Security and Privacy document;
- an Infrastructure document.

## 3. Existing Requirements and Decisions

| Topic | Current state | Source | Approval status |
|---|---|---|---|
| Audio / video calling | Contact method is a separate concept from delivery method, "يُحدد لاحقًا" | DEC-007; DEV-PND-04; Overview 4.2; SVC-BR-06 | **Pending association** |
| RTC / WebRTC / internal system | **Out of MVP** | Overview 12.1; scope 4.12 | Excluded by the source |
| Meeting provider | External service approved by the association; choosing it is a launch blocker | Scope 2.13 and 4.6; Overview 13.3 | **Pending association** |
| External links | One current link entered by the admin, encrypted, shown only to authorized users; hidden after closure, cancellation or end time; no automatic notice | LNK-1 to 8 (DECISION-LOG 10.13); BKE-FR-18 and 27 | Owner (A2); implemented, not deployed; UAT 2/10 |
| Link fallbacks | Revoking a link at the provider, fallback method, exposure procedures | A.5.30 to A.5.32; SCOPE-PND-07, 08, 14 | **Pending association** / outside the system |
| Unauthorized person inside a session | Stop the sensitive conversation, remove the person, resume only with the beneficiary's consent | Scope A.5.33 | In the scope document; not implemented |
| Session recording | **No requirement** | — | Undocumented |
| Recording storage and access | **No requirement**. The closest rules: least privilege; session content stays out of the audit trail; access to confidential notes is restricted and recorded | Scope 3; DEC-006; SR-4; SCOPE-PND-13 and 17 | The rules exist; no recording requirement |
| Consent | Consent to the agreement at WhatsApp registration (SRS); resuming after a breach needs the beneficiary's consent (A.5.33). **No consent to recording** | SRS (remote patient registration); A.5.33 | Partial and indirect |
| Data residency | **Undocumented** | — | Not addressed |
| Retention and deletion | All retention periods pending; no periodic deletion before a policy; the link row is kept for that reason | SCOPE-PND-18; SVC-BR-67; LNK-5 | **Pending association** |
| Infrastructure | cPanel hosting; production PHP and database versions unverified; scheduler and queue worker not running yet | BOOKING-ENGINE 13 and 19; Overview 11.10; EXT-WA-06 | Facts and open items |
| Session authorization | Assigned, eligible provider (M-1) plus the booking owner by account; no companions or guests | LNK-4; SR-3; SCOPE-PND-12 and 16 | Owner (A2) |
| Frontend | Laravel, Blade, Tailwind 4, Vite, Vanilla JS; no Livewire, Volt, Flux, Alpine, Vue or React without approval | ANIS-DEV-DEC-010 (DECISION-LOG 10.14) | Owner approved |

## 4. Existing Code Integration Map

| Area | Evidence | Reuse |
|---|---|---|
| Authentication and codes | `OneTimeCode::issue()` replaces earlier codes; 6 digits, 5 minutes; `HandlesOneTimeCodes`; `StaffLoginController`; `BeneficiaryLoginController` | **Reuse** for logging in before joining. A room access token is a new component. |
| Accounts and roles | `UserRole::canProvideServices()` (Guide, Fiqh); gates in `AppServiceProvider` (`manage-bookings`, `record-session-results`) | **Reuse**. A new gate such as `join-session` is needed. |
| Provider eligibility | `service_eligibilities`, the filter in `DashboardController` (line 136, M-1) | **Reuse** in the join check |
| Booking lifecycle | `Booking::acceptsMeetingLink()` (confirmed + remote + `ends_at > now`); `BookingAdmin::close/cancel/reschedule/assign` | **Reuse** as the access rule. It has no early-join window, and it has no event that ends an active call. |
| Booking authorization | `BookingService::ownedBy()`; `staff.bookings.*` routes behind `can:manage-bookings` | **Reuse** |
| BookingMeetingLink | Separate table, one row per booking, encrypted (`booking_meeting_links`); `MeetingLinkFailure` | **Pattern to reuse** for a room table. Keep it as the external fallback. |
| Session start and end | `starts_at` / `ends_at` in UTC; `BusinessTime`; Asia/Riyadh | **Reuse** |
| Administrative closure | `close()` after the start; the link is not deleted | **Reuse**. Revoking room access on closure is new. |
| Cancellation, rescheduling, reassignment | `dropMeetingLink()` in the same transaction (LNK-5) | **Same pattern** for a room: revoke inside the transaction |
| Session results | `SessionResults` (SR-1 to 9); confidential content; access recorded | **Reuse**. Attendance or call duration could later inform the result as data only, with no automatic conclusion (Overview 8). |
| Audit trail | `AuditLog::record` with `ALLOWED_FIELDS`, deny by default; `booking_events` | **Reuse** with new actions, such as room created, joined, revoked, recording made or viewed, without content |
| Notifications | `BookingConfirmationNotification`, WhatsApp/mail channels, `log` driver; LNK-7 is manual | **Reuse** later. Any automatic notice needs association policy (SCOPE-PND-02). |
| Settings | `config/anis_booking.php` (env values); `filesystems` default `local`; `queue` default `database` | **Extend** with a separate config file for RTC |
| Real-time / WebSocket | No broadcasting, Reverb or Pusher in `composer.json`; frontend has only Tailwind and Vite | **Missing**. Needs a decision under DEC-010. |
| Recordings | No storage disk, encryption or retention for media | **Missing** |
| Scheduler | `routes/console.php`: token check plus the demo task only | **Missing** for any retention or deletion job |

## 5. Gap Analysis Matrix

| Item | Status | Evidence |
|---|---|---|
| Creating rooms | **Missing**, plus Pending Association Approval (out of scope) | Overview 12.1 |
| Time-limited access tokens | **Missing**. The code pattern in `OneTimeCode` can be reused. | `OneTimeCode.php` |
| Linking a room to a booking | **Partially Implemented** (`BookingMeetingLink` pattern) | LNK-1 |
| Blocking unauthorized access | **Partially Implemented** in the UI and server only; anyone holding the external link can still join | LNK-4; A.5.32 |
| Blocking access before the allowed time | **Pending Decision**. The link shows from the moment it is added until the end time. | `acceptsMeetingLink()` |
| Ending access after closure | **Partially Implemented** (hidden in the UI; the external link stays valid) | LNK-5; A.5.31 |
| Disconnecting participants when access is withdrawn mid-call | **Missing** | — |
| Dropped connections and reconnecting | **Missing** | — |
| Microphone and camera controls | **Missing**; depends on DEV-PND-04 | — |
| Session recording | **Missing**, plus Pending Association Approval | No source |
| Consent to recording | **Missing**, plus Pending Association Approval and legal review | No source |
| Encryption of media and recordings | **Missing**. Only the link is encrypted at rest. | LNK-1 |
| Storing, retrieving and deleting recordings | **Missing** | `filesystems` |
| Recording retention policy | **Pending Association Approval** | SCOPE-PND-18; SVC-BR-67 |
| Call quality monitoring | **Missing** | — |
| Mobile and browser support | **Partially Implemented** (responsive RTL UI; UAT-08); no media | Overview 11.10 |
| Privacy and sensitive data | **Partially Implemented** (DEC-006, SR-4, LNK-6, L3-F1) | DECISION-LOG |
| Continuity and recovery | **Partially Implemented** (external link as an alternative). Fallback method pending (A.5.30); backups pending (BKE-EXT-04). | BOOKING-ENGINE 12 and 18 |

## 6. Dependencies
- **Association approval:** the change request for an internal system, and DEV-PND-04 (audio, video or both).
- **CNF-DEV-03, beneficiary accounts:** booking without an account is allowed, so any room access tied to an account depends on this.
- **Companions:** SCOPE-PND-12 and 16. They would add a third participant later.
- **Privacy and retention policies:** SCOPE-PND-09, 13, 14, 17 and 18, plus a legal review of the privacy policy (Overview 13.3).
- **New infrastructure outside cPanel:** UDP, TURN and TLS; scheduler and queue worker (EXT-WA-06).
- **Backups and key management:** BKE-EXT-04 and `APP_KEY`.
- **LNK completion:** UAT acceptance and deployment, as the approved fallback path.
- **ANIS-DEV-DEC-010:** approval is needed for any client media library.

## 7. Open Questions
1. Is RTC replacing the external service, or an alternative? The planning assumptions say external links stay as the alternative. Which one is the default?
2. Audio only, video only, or both? Can the beneficiary choose?
3. Is recording mandatory, optional, or disabled by default? Who may request it, and does each party need to consent separately?
4. Who may view a recording (provider, administrator, beneficiary)? Is access recorded with a reason, as for confidential notes in SR-4?
5. Retention period, deletion mechanism, and what happens to recordings when a booking is cancelled or rescheduled.
6. Must data and media stay inside Saudi Arabia? Does that cover TURN servers too?
7. When does joining open: 5, 10 or 15 minutes before the start? Can a provider stay connected after the end time?
8. If the call fails, does the session move to the external link automatically or manually? How does that interact with A.5.30?
9. Are companions or translators allowed later? The current scope says one-to-one only.
10. What browsers and devices must be supported? Is a native app out of scope?
11. Is a failed call an operational outcome that affects the session result, with no automatic conclusion?
12. What budget and operations team are available to run separate RTC infrastructure?

## 8. Required Decisions (not decided on anyone's behalf)

| Type | Decision | Owner | Association |
|---|---|---|---|
| Technical | Managed provider vs self-hosted; media server (SFU) and TURN; client library within DEC-010; mandatory end-to-end encryption or not | ✔ | — |
| Operational | Early-join window; fallback when a call fails; who handles technical incidents; supported devices | ✔ | ✔ (operational policy) |
| Financial | Infrastructure and hosting budget, bandwidth, recording storage, monitoring, support | ✔ | ✔ |
| Legal and privacy | Recording and consent; residency; retention; who may view recordings; privacy incidents (SCOPE-PND-09 and 14); regulatory review (Booking Journey 11.3) | ✔ prepares | ✔ approves |
| Needs association approval | **Change request for the internal system** (overrides 12.1 and 4.12); DEV-PND-04; recording policy; SCOPE-PND-18 | — | ✔ |

## 9. Assumptions vs Approved Documents

| Assumption | Comparison | Status |
|---|---|---|
| Independent RTC infrastructure | Contradicts Overview 12.1 and scope 4.12 ("نظام اجتماعات داخلي" is out of scope) | **Conflict**: needs a change request |
| Audio + video | DEV-PND-04 is pending | Decision not taken |
| Session recording + restricted access | No requirement; a new category of sensitive data | Undocumented |
| Saudi hosting | No residency decision; production is on cPanel, location unverified | Undocumented |
| One-to-one | Consistent with scope 4.6 (no group sessions); companions are pending (SCOPE-PND-12 and 16) | Consistent, with a reservation |
| External links as an alternative | Consistent with LNK | Consistent |
| 10 providers / 50 beneficiaries | The launch list is pending (SCOPE-PND-15); demo data has 2 providers; beneficiary accounts are open (CNF-DEV-03) | Not verified |
| 30 minutes on average | Demo services are 30, 45 and 60 minutes; durations are pending (SCOPE-PND-15) | An assumption |
| 3 sessions per month | The SRS mentions spacing such as every 4 to 5 days; recurrence limits are pending (SCOPE-PND-03) | An assumption |

**Peak concurrency:** 150 sessions a month don't determine it. A useful upper bound comes from the code: a provider cannot have overlapping bookings (`isFree()` under lock). So concurrency is at most the number of active providers in the same time window, which is 10 sessions or 20 participants under the assumptions.

**Monthly volume:** 150 × 30 minutes = about 75 hours of media. This is an order of magnitude for storage, not a server spec. Sizing needs measurements in a later work package.

## 10. Proposed RTC Work Packages (proposal only)
- **RTC-01 Requirements and decision pack:** requirements (RTC-FR/NFR), the questions in section 7, and a draft ANIS-CR-004. Documentation only.
- **RTC-02 Legal and privacy:** recording, consent, residency, retention, and a data protection impact assessment (DPIA). For the association.
- **RTC-03 Technology evaluation:** managed vs self-hosted, and Saudi hosting options, against selection criteria. Nothing adopted.
- **RTC-04 Isolated proof of concept:** after approval only, outside the repository and production.
- **RTC-05 Architecture and design:** room model, tokens, revocation, and the external link fallback.
- **RTC-06 Booking integration:** room service, `join-session` gate, revocation inside the lifecycle transactions, audit.
- **RTC-07 Call UI:** Blade and Vanilla JS, RTL, device permissions, reconnecting.
- **RTC-08 Recording:** only if approved. Pipeline, encryption, storage, viewing access, deletion.
- **RTC-09 Operations:** monitoring, quality, recovery, backups.
- **RTC-10 Security testing, UAT, and a limited pilot with association approval.**

## 11. Proposed Documentation Structure and Roadmap Placement
- **New documents:**
  - `docs/02-requirements/ANIS-RTC-001` (requirements);
  - `docs/03-design/ANIS-RTC-002` (architecture and evaluation);
  - `ANIS-RTC-003` (privacy, recording and retention).
- **Updates to existing documents:**
  - a traceability section in ANIS-SERVICES-003, or a separate matrix;
  - ANIS-CR-004 in `CHANGE-REQUESTS`;
  - DR-17 onward in the register;
  - a new decision log section (10.15).
- **Roadmap:** the only roadmap is ANIS-DEV-01's, and it is not approved: 1 services … 7 sessions, 8 testing and launch. I suggest adding ANIS-RTC as a **separate track after phase 7, without blocking phase 8 or the MVP launch with external links**. That keeps the launch on the approved path. I have not changed anything.

## Recommended Next Step
1. Review and approve RTC-00.
2. Then RTC-01: a requirements and decision pack plus a draft ANIS-CR-004, documentation only, and a list of legal and privacy questions for the association.
3. No technology choice and no proof of concept before the change request and DEV-PND-04 are decided.

Nothing changed: no code, tests, documents, database, Demo settings or UAT-03 tasks were touched, nothing was installed, and nothing was committed. The scratch text extractions of the scope document and the SRS are in `<temporary session scratchpad>\scope-v0.5.txt` and `<temporary session scratchpad>\srs.txt`. I've stopped here and am waiting for your review before RTC-01.