# ANIS-RTC-001 — Requirements (Draft)

| Field | Value |
|---|---|
| Status | Draft — Pending Owner Review. **No requirement here is approved.** Association approval is required for the whole RTC scope (ANIS-CR-004). |
| Date | 2026-12-05 |
| Stage | RTC-01 (study and documentation only) |
| Language | Drafted in English for review. The official version would follow the project's Arabic documentation convention after approval. |

**Legend**
- **Source:**
  - OWN-A: owner planning assumptions (RTC-00 §3), study values, not requirements;
  - OWN-C: owner corrections RTC-F01 to F07 (RTC-01 authorization);
  - OWN-R: RTC-01 coverage list;
  - existing IDs (LNK-x, SR-x, DEC-x, SCOPE-x, SRS page) where a rule is reused.
- **Priority:** M = must for any RTC release; S = should; C = could; **COND** = only if the association approves the related policy.
- **Status:**
  - **P-OWN** = Proposed — Pending Owner Review;
  - **P-ASSOC** = Proposed — Pending Association Approval;
  - **P-LEGAL** = additionally needs legal or privacy review.
- **Owner** (decision owner): OWN = project owner; ASSOC = association; LEGAL = legal review.
- Every RTC requirement depends on **CR-004** (scope) and **DEV-PND-04** (audio, video or both). These two are not repeated per row.

## 1. Functional requirements (RTC-FR)

| ID | Description | Source | Prio | Dependencies | Acceptance criteria | Status | Owner |
|---|---|---|---|---|---|---|---|
| RTC-FR-01 | One-to-one **audio** session between the booking owner and the assigned provider | OWN-A, OWN-R | M | DEV-PND-04 | Two authorized participants hear each other; no third participant can join | P-ASSOC | ASSOC |
| RTC-FR-02 | One-to-one **video** session, with audio | OWN-A, OWN-R | M (if video approved) | DEV-PND-04; RTC-BR-08 gender-matching question | Both see and hear each other; camera can be turned off at any time | P-ASSOC | ASSOC |
| RTC-FR-03 | Exactly two participant roles per room (beneficiary, provider). No group or family sessions. | Scope 4.6; OWN-A | M | SCOPE-PND-12/16 (companions) | A third identity is refused, even with valid ANIS credentials | P-ASSOC | ASSOC |
| RTC-FR-04 | Microphone and camera selection before and during the session | OWN-R | M | — | User can list and switch input devices; the choice is remembered on the device only | P-OWN | OWN |
| RTC-FR-05 | Pre-join device check (permissions, mic level, camera preview, connectivity test) | OWN-R | M | — | Clear Arabic messages for denied permission, no device, or blocked network; join is possible after a passed check | P-OWN | OWN |
| RTC-FR-06 | Mute/unmute and camera on/off controls, with visible state for both sides | OWN-R | M | — | State changes reach the other side within a few seconds | P-OWN | OWN |
| RTC-FR-07 | **Room management:** one room per booking communication, created on demand or before the start; closed after the end, on closure or on revocation | OWN-R, OWN-C (F01) | M | RTC-SEC-05 | No room exists for a cancelled booking; a room is never shared between bookings | P-OWN | OWN |
| RTC-FR-08 | **Join entry points:** a "join" action in the provider dashboard, the beneficiary dashboard and «حجوزاتي», shown only when the join policy allows | OWN-R; LNK-4 (UI pattern only) | M | RTC-BR-01 | Button absent outside the window and for unauthorized users, including in the HTML source | P-OWN | OWN |
| RTC-FR-09 | **Reconnection:** automatic reconnect after network loss within a bounded time, with a re-check of the join policy | OWN-R, OWN-C (F02) | M | RTC-SEC-03 | Loss of up to N seconds (to be decided) recovers without a manual action; a revoked user cannot reconnect | P-OWN | OWN |
| RTC-FR-10 | **Ending the session:** either participant can leave; the room closes at `ends_at + grace` or on closure | OWN-R | M | RTC-BR-03 | After the end time plus grace, no one can join and existing participants are removed | P-OWN | OWN |
| RTC-FR-11 | **Revocation on lifecycle events:** cancellation, rescheduling, reassignment to another provider, administrative closure, and loss of eligibility or role revoke access | OWN-R, OWN-C (F01, F07); LNK-5 (events only) | M | RTC-SEC-05/06 | Local access is revoked in the same transaction as the event; provider-side removal follows after commit | P-OWN | OWN |
| RTC-FR-12 | **Active disconnection** of participants whose access is revoked during a call | OWN-R, OWN-C (F02) | M | RTC-NFR-05 | A connected participant is removed within the revocation latency target | P-OWN | OWN |
| RTC-FR-13 | **External link fallback:** a booking can use the existing external meeting link (LNK) instead of, or as a fallback to, RTC; one active mode per booking at a time | OWN-A; LNK-1 to 8; SRS p13/p18 (Zoom) | M | RTC-DEC-01, RTC-DEC-08 | The admin switches mode; the old mode's access is revoked; the beneficiary sees one clear entry point | P-OWN | OWN |
| RTC-FR-14 | **Admin session status view:** room state and connection presence (not content), via Fetch polling | OWN-C (F04); DEC-010 | S | RTC-PRV-03 | Admin sees "not started / connected / ended" without media or content access | P-OWN | OWN |
| RTC-FR-15 | **Session recording** start, stop and indicator | OWN-A (proposed only) | COND | RTC-DEC-03/04/05; legal review | Only if approved: recording requires prior consent and a visible indicator for both sides | P-ASSOC, P-LEGAL | ASSOC, LEGAL |
| RTC-FR-16 | **Recording storage, retrieval and deletion** with restricted, recorded access | OWN-A (proposed only) | COND | RTC-DEC-04/05/06; SCOPE-PND-18 | Only if approved: every view is audited with a reason; deletion follows the approved retention | P-ASSOC, P-LEGAL | ASSOC, LEGAL |
| RTC-FR-17 | **Quality and error reporting:** connection quality indicator for users; technical events logged without content | OWN-R | S | RTC-NFR-07 | Poor-network warning shown; failed joins and drops recorded as technical events | P-OWN | OWN |

## 2. Non-functional requirements (RTC-NFR)

| ID | Description | Source | Prio | Dependencies | Acceptance criteria | Status | Owner |
|---|---|---|---|---|---|---|---|
| RTC-NFR-01 | **Browsers:** current Chrome, Edge, Safari (macOS and iOS) and Firefox; the exact list is to be decided | OWN-R | M | RTC-DEC-10 | Matrix test passes on the approved list | P-OWN | OWN |
| RTC-NFR-02 | **Mobile:** works in mobile browsers (iOS Safari, Android Chrome); no native app in this scope | OWN-R | M | RTC-DEC-10 | Join, devices, reconnect and leave work on approved phones | P-OWN | OWN |
| RTC-NFR-03 | **RTL and Arabic:** all RTC screens RTL-first and responsive, consistent with the current UI | OWN-R; Overview 11.10 | M | — | No mirrored-media issues; text fits on mobile widths | P-OWN | OWN |
| RTC-NFR-04 | **Frontend constraints:** Blade, Tailwind 4, Vite, organized Vanilla JS. Any provider client SDK needs explicit approval. | ANIS-DEV-DEC-010 | M | RTC-DEC-11 | No Livewire, Volt, Flux, Alpine, Vue or React; the SDK is approved before use | Existing decision (OWN); SDK P-OWN | OWN |
| RTC-NFR-05 | **Revocation latency:** target to be decided (proposal ≤ 30 s from commit), measured and alerted | OWN-C (F01) | M | Queue worker (EXT-WA-06) | Measured in PoC/UAT; alert on breach | P-OWN | OWN |
| RTC-NFR-06 | **Capacity:** sized by load test across concurrent rooms, participants, devices and tabs, reconnection, TURN share and recording, not by monthly volume | OWN-C (F03) | M | RTC-03 evaluation, PoC | Load test at ≥ 2× the theoretical booking bound passes the quality targets | P-OWN | OWN |
| RTC-NFR-07 | **Observability:** room and connection metrics, error rates, webhook failures, outbox backlog, reconciliation results | OWN-R | M | — | Dashboard or alerts defined; no media or content in logs | P-OWN | OWN |
| RTC-NFR-08 | **Continuity:** documented fallback to the external link when RTC is unavailable; no automatic "no-show" from a technical failure | OWN-R; Overview 11.4; A.5.30 | M | RTC-DEC-08, SCOPE-PND-08 | Fallback runbook tested; session results remain manual (SR-1, SR-2) | P-OWN (runbook) / P-ASSOC (fallback policy) | OWN, ASSOC |
| RTC-NFR-09 | **Recovery:** RTC failure never blocks booking operations; the booking engine works without the RTC provider | OWN-C (F01); Overview 11.6 | M | — | With the provider unreachable, booking operations commit and revocations queue | P-OWN | OWN |
| RTC-NFR-10 | **Provider independence:** provider-specific code is isolated behind an internal interface (Session Communication Manager) | Owner §4 | S | RTC-02 | Swapping the provider does not change booking code | P-OWN | OWN |

## 3. Business rules (RTC-BR)

| ID | Description | Source | Prio | Dependencies | Acceptance criteria | Status | Owner |
|---|---|---|---|---|---|---|---|
| RTC-BR-01 | **Independent join policy:** confirmed + remote + mode RTC; owner by account, or active assigned eligible provider; inside the window; local room active; kind matches. `acceptsMeetingLink()` and LNK unchanged. | OWN-C (F07) | M | RTC-DEC-07 | Each condition tested negatively; LNK tests unchanged | P-OWN | OWN |
| RTC-BR-02 | **Early join:** joining opens `early_join` minutes before `starts_at` (value to be decided) | OWN-R | M | RTC-DEC-07 | Refused one minute before the window; allowed inside it | P-OWN (value P-ASSOC if policy) | OWN/ASSOC |
| RTC-BR-03 | **Grace after end:** access ends at `ends_at + grace` (value to be decided) | OWN-R | M | RTC-DEC-07 | Participants are removed after grace | P-OWN | OWN |
| RTC-BR-04 | **One active communication mode per booking** (external link or RTC); switching revokes the other | OWN-A | M | RTC-DEC-01 | Never both active for the same booking | P-OWN | OWN |
| RTC-BR-05 | **Beneficiary account required** for RTC join (ownership through the existing mechanism) | LNK-4; CNF-DEV-03 | M | CNF-DEV-03 | A booking without an owning account shows no RTC join | P-ASSOC (CNF-DEV-03) | ASSOC |
| RTC-BR-06 | **No automatic conclusions:** join or leave data never sets attendance, completion or no-show by itself | Overview 8, 11.4; SR-2 | M | — | Session results stay manual | Existing principle (OWN) | OWN |
| RTC-BR-07 | **Technical failure handling:** offer the external fallback or a reschedule with the beneficiary's consent; never mark the beneficiary absent | A.5.30 | M | SCOPE-PND-08 | Runbook and UI messages follow the rule | P-ASSOC | ASSOC |
| RTC-BR-08 | **Gender matching in video sessions** (SRS p13 §30, p18 §15) must be considered before enabling video | SRS | S | DEV-PND-04 | Association decision recorded before video goes live | P-ASSOC | ASSOC |
| RTC-BR-09 | **Unauthorized person in session:** stop sensitive talk, verify participants, remove the person, resume only with consent; record the incident | Scope A.5.33 | M | SCOPE-PND-14 | Admin can remove a participant; incident recorded without content | P-ASSOC | ASSOC |

## 4. Security requirements (RTC-SEC)

| ID | Description | Source | Prio | Dependencies | Acceptance criteria | Status | Owner |
|---|---|---|---|---|---|---|---|
| RTC-SEC-01 | **Server-side authorization** for every join and token; the UI only displays | DEC-010 (5) | M | — | Direct calls to the token endpoint without authorization are refused | P-OWN | OWN |
| RTC-SEC-02 | **Provider access tokens:** room-scoped, opaque participant identity, least privilege, short expiry, replay protection where supported, issued server-side; secrets never in the browser | OWN-C (F02) | M | RTC-DEC-11 | Token inspection shows only the allowed claims; no secret in client bundles | P-OWN | OWN |
| RTC-SEC-03 | **Revalidation on reconnect:** every new token re-runs RTC-BR-01 | OWN-C (F02) | M | — | A revoked user's reconnect fails | P-OWN | OWN |
| RTC-SEC-04 | **Expiry is not revocation:** removal uses the server API | OWN-C (F02) | M | — | Test: revoke during a call removes the participant before token expiry | P-OWN | OWN |
| RTC-SEC-05 | **Transaction boundaries:** local state plus outbox in the booking transaction; provider calls after commit; idempotent; retried; reconciled | OWN-C (F01) | M | Queue worker, scheduler | Rollback leaves neither a revocation nor an outbox row; duplicate processing is harmless | P-OWN | OWN |
| RTC-SEC-06 | **Fail-closed:** unknown, unreadable or uncertain state means no access | OWN-C (F01) | M | — | Simulated database or provider errors refuse joins | P-OWN | OWN |
| RTC-SEC-07 | **Webhook security:** signature verification, replay window, idempotent handling; unauthorized joins trigger removal | OWN-C (F01, F04) | M | — | Forged or replayed webhooks are ignored | P-OWN | OWN |
| RTC-SEC-08 | **Encryption in transit:** TLS for signaling and pages; DTLS-SRTP for media; TURN over TLS available | OWN-C (F06) | M | — | Verified in PoC | P-OWN | OWN |
| RTC-SEC-09 | **E2EE position** decided before design (see RTC-DEC-12); conflicts with server-side recording | OWN-C (F06) | M | RTC-DEC-03, RTC-DEC-12 | Decision recorded | P-OWN, P-LEGAL | OWN, LEGAL |
| RTC-SEC-10 | **Key management:** RTC and recording keys separate from `APP_KEY`; rotation; residency of keys | OWN-C (F06); L3 findings | M (COND for recording) | RTC-DEC-06 | Key inventory and rotation procedure documented | P-OWN | OWN |
| RTC-SEC-11 | **Audit:** room created, access revoked, participant removed, mode switched, recording events, with identifiers only and no content, links or tokens | DEC-006; LNK-6 | M | — | Audit allow-list extended; tests prove no secrets in audit or logs | P-OWN | OWN |
| RTC-SEC-12 | **Abuse limits:** rate limits on join and token endpoints | AUTH patterns | S | — | Limits enforced and tested | P-OWN | OWN |

## 5. Privacy requirements (RTC-PRV)

| ID | Description | Source | Prio | Dependencies | Acceptance criteria | Status | Owner |
|---|---|---|---|---|---|---|---|
| RTC-PRV-01 | **Data minimization:** the provider receives an opaque participant ID and room ID only; no phone, name, diagnosis or booking details | Scope 3; OWN-C | M | RTC-DEC-11 | Data flow review shows no personal data sent | P-OWN, P-LEGAL | OWN, LEGAL |
| RTC-PRV-02 | **Data residency** of media servers, TURN, recordings, logs and keys decided before selection | OWN-A ("to be evaluated") | M | RTC-DEC-09 | Decision recorded; selection matches it | P-ASSOC, P-LEGAL | ASSOC, LEGAL |
| RTC-PRV-03 | **Admin is not a silent participant:** no hidden observation; any admin presence is visible to both sides and recorded | Scope 3, SR-4 spirit | M | RTC-DEC-13 candidate | Admin cannot join unseen | P-ASSOC | ASSOC |
| RTC-PRV-04 | **Recording consent** (if recording is approved): informed prior consent of the beneficiary and the provider, revocable before or during the session, recorded | Proposed | COND | RTC-DEC-04 | No recording starts without recorded consent from both | P-ASSOC, P-LEGAL | ASSOC, LEGAL |
| RTC-PRV-05 | **Recording access** (if approved): least privilege, purpose-bound, every access recorded with a reason (SR-4 pattern) | SR-4; SCOPE-PND-17 | COND | RTC-DEC-05 | Access log shows who, when, why | P-ASSOC, P-LEGAL | ASSOC, LEGAL |
| RTC-PRV-06 | **Retention and deletion** (if approved): defined period, secure deletion, deletion on request where applicable, backups included | SCOPE-PND-18; SVC-BR-67 | COND | RTC-DEC-06 | Deletion job verified, including backups | P-ASSOC, P-LEGAL | ASSOC, LEGAL |
| RTC-PRV-07 | **Technical telemetry** (quality stats) kept separate from session content, minimized and time-limited | OWN-R | S | SCOPE-PND-18 | Telemetry schema reviewed | P-OWN | OWN |
| RTC-PRV-08 | **Privacy notice** updated to describe RTC (and recording if approved) before launch | Overview 13.3 | M | Legal review | Notice approved | P-LEGAL | LEGAL, ASSOC |

## 6. Acceptance criteria (RTC-AC), cross-cutting

| ID | Criterion | Covers |
|---|---|---|
| RTC-AC-01 | Owner and provider complete a 30-minute audio session (and video if approved) on the approved browser and device matrix | FR-01/02, NFR-01/02 |
| RTC-AC-02 | A third ANIS user (another beneficiary, an unassigned provider, a guest) cannot join or obtain a token, by UI or direct request | FR-03, BR-01, SEC-01/02 |
| RTC-AC-03 | Join refused before the early window and after grace; allowed inside | BR-02/03 |
| RTC-AC-04 | Cancellation, rescheduling, reassignment and closure during a live call remove the affected participants within the latency target; booking rollback leaves access unchanged | FR-11/12, SEC-04/05, NFR-05 |
| RTC-AC-05 | With the provider API down, booking operations still commit; revocations are applied by retry or reconciliation once it recovers; no access is granted meanwhile | NFR-09, SEC-05/06 |
| RTC-AC-06 | Network drop of up to N s recovers automatically; a revoked user cannot reconnect | FR-09, SEC-03 |
| RTC-AC-07 | Switching a booking between external link and RTC leaves exactly one active entry point; LNK acceptance tests UAT-01 to UAT-10 unaffected | FR-13, BR-04 |
| RTC-AC-08 | Audit and logs contain identifiers only: no tokens, links, media or content | SEC-11, PRV-01 |
| RTC-AC-09 | RTL and mobile layout checks pass on all RTC screens | NFR-03 |
| RTC-AC-10 | Load test at ≥ 2× the theoretical booking bound, including TURN-relayed clients, meets the quality targets | NFR-06 |
| RTC-AC-11 (COND) | If recording is approved: no recording without both consents; indicator visible; access audited; retention deletion verified | FR-15/16, PRV-04 to 06 |
