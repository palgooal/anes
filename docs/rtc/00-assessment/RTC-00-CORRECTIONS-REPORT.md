# ANIS-RTC — RTC-00 Corrections Report (Revision 0.2.0)

| Field | Value |
|---|---|
| Version | 0.2.0 (revises 0.1 in ANIS-RTC-01-Review-Pack.zip, which is preserved unchanged) |
| Status | **Revised Draft — Pending Independent Review & Owner Acceptance** |
| Date | 2026-12-05 |
| Basis | «ANIS — RTC-01 Consolidated Revision & Owner Decisions» |
| Nature | Documentation only. No provider, SDK, server, deployment model, recording policy or residency location is selected. Nothing is implemented or tested. |

## 0. Scope governance (unchanged in substance from 0.1)
- **Documented scope:** remote sessions use an external meeting service approved by the association, and an internal meeting system is excluded. Sources: Overview 12.1; scope document v0.5, sections 2.13, 4.6 and 4.12.
- **Formally association-approved scope:** none is confirmed.
  - The scope document v0.5 is "مسودة للمراجعة والاعتماد، غير معتمدة نهائيًا" (DR-03). It is only an owner baseline under ANIS-DEV-DEC-002.
  - All owner approvals are marked "Pending Association Approval".
- **ANIS-RTC** is therefore a proposed scope expansion (ANIS-CR-004).
- **Owner approval of the study decisions RTC-DEC-01 to 16 is not association approval.**

## 1. Corrections RTC-F01 to RTC-F07, reconciled with the owner decisions
Each item states the 0.1 position, the reconciled 0.2.0 position, and the requirements that carry it.

### RTC-F01 — Transaction boundaries
- **0.1:** local state plus transactional outbox; a proposed 30-second revocation target.
- **0.2.0:**
  - The model is retained.
  - **The 30-second figure is withdrawn (RTC-F08).** Time to verified removal is measured; a target is proposed from PoC data and approved by the owner (RTC-NFR-05).
  - Failure behaviour (provider down, queue down, retry exhaustion, dead-letter, reconciliation) is specified in RTC-SEC-05 and RTC-NFR-09 (RTC-F13).
  - No remote provider call runs inside a local database transaction.
- **Carried by (RTM §4):** RTC-FR-07, RTC-FR-11, RTC-SEC-05, RTC-SEC-06. Related: RTC-FR-12 and RTC-NFR-05 (via RTC-F08), RTC-NFR-09 (via RTC-F13).

### RTC-F02 — RTC access tokens
- **0.1:** provider tokens, not OTP; expiry is not revocation.
- **0.2.0:**
  - Retained, and tokens are now also **generation-scoped** (RTC-F32) and kind-scoped (RTC-F31).
  - Audio-only bookings receive grants that cannot publish video (RTC-F20).
  - Token issuance rate limiting is mandatory (RTC-F24).
  - Token expiry is never treated as proof that an active participant disconnected.
- **Carried by (RTM §4):** RTC-SEC-02 to 04. Related: RTC-SEC-12 (via RTC-F24), RTC-SEC-14 (via RTC-F20), RTC-SEC-15 (via RTC-F32).

### RTC-F03 — Concurrency
- **0.1:** 10 is a theoretical booking bound; capacity comes from load tests.
- **0.2.0:**
  - Retained.
  - The 2× scenario is a study scenario only (RTC-F23).
  - Planning assumptions and the usage scenarios (50 to 1,000 beneficiaries) are recorded as assumptions, not limits (RTC-NFR-12, RTC-OPS-10).
  - The report keeps separate: session duration, participant-minutes, concurrent rooms, concurrent participants, TURN traffic and actual bandwidth.
- **Carried by (RTM §4):** RTC-NFR-06. Related: RTC-NFR-12 and RTC-OPS-10 (via RTC-F23); acceptance RTC-AC-10.

| Beneficiaries | Sessions / month | Session-hours / month | Participant-minutes / month (2 participants) |
|---:|---:|---:|---:|
| 50 | 150 | 75 | 9,000 |
| 100 | 300 | 150 | 18,000 |
| 250 | 750 | 375 | 45,000 |
| 500 | 1,500 | 750 | 90,000 |
| 1,000 | 3,000 | 1,500 | 180,000 |

Assumes 3 sessions per beneficiary per month and 30 minutes per session. **None of these figures determines** concurrent rooms, concurrent participants, TURN share or peak bandwidth; those need measurement.

### RTC-F04 — Signaling
- **0.1:** the provider supplies signaling; Laravel needs the join page, token endpoint, server API calls and a webhook receiver.
- **0.2.0:** retained. **No Laravel Reverb, Pusher or other signaling infrastructure is introduced automatically**, and ANIS-DEV-DEC-010 is preserved.
- **Carried by (RTM §4):** RTC-NFR-04.

### RTC-F05 — Source verification: **PARTIAL (unchanged)**
- Pages 1–10 of the SRS PDF were reviewed visually. Pages 11–18 were reviewed only from the text extraction.
- Findings are unchanged:
  - remote reflection sessions "لقاء في الزوم" (pages 13 and 18);
  - general data privacy agreements, not consent to recording (pages 3, 4 and 14);
  - gender matching of guides (pages 13 and 18);
  - no requirement for internal calling, recording or residency.
- **Status stays PARTIAL until the original SRS pages 11–18 are visually verified.** Nothing in this revision changes that.

### RTC-F06 — Encryption
- **0.1:** distinguish transit, at rest, E2EE, recording and keys; options for E2EE versus recording.
- **0.2.0:**
  - Reconciled with RTC-DEC-12: the security baseline is RTC-ENC-01 to 12 (candidate wording, evidence gap EG-02).
  - HTTPS and encrypted media transport are mandatory.
  - E2EE evaluation is prioritized for non-recorded sessions.
  - No silent downgrade.
  - Keys are separate from `APP_KEY`.
  - E2EE does not necessarily conceal metadata.
  - **The final E2EE selection is deferred** to RTC-03 and legal review.
- **Carried by (RTM §4):** RTC-ENC-01 to 12, which supersede 0.1 RTC-SEC-08 to 10.

### RTC-F07 — Independent join policy
- **0.1:** an independent policy with an early window and a grace period.
- **0.2.0 (reconciled with RTC-DEC-07):**
  - **Local preflight only** from `starts_at` − 10 min, with no media to the other participant.
  - Media only from `starts_at` until `ends_at`.
  - **No grace period and no rejoining after `ends_at`.**
  - Authoritative server time.
  - `Booking::acceptsMeetingLink()` and the LNK timing stay unchanged.
- **Carried by (RTM §4):** RTC-BR-01, RTC-BR-10. Related: RTC-BR-02, RTC-BR-03, RTC-FR-05, RTC-FR-10 (via RTC-F10); RTC-FR-19, RTC-NFR-13 (via RTC-DEC-07).

## 2. Work-package and document mapping (RTC-F29 correction)
In 0.1 the drafts referred to RTC-02 and RTC-03 inconsistently: one requirement named "RTC-02" for the architecture abstraction. The stage numbers and document numbers are different sequences:

| Stage | Purpose | Document produced |
|---|---|---|
| RTC-00 | Assessment | RTC-00 report (chat) and this corrections report |
| RTC-01 | Requirements, change request, decisions (this stage) | ANIS-RTC-001, ANIS-CR-004 draft, decision matrix, ANIS-RTC-004 seed (traceability) |
| RTC-02 | Privacy, recording and retention study; legal questions | **ANIS-RTC-003** — Privacy, Recording & Retention |
| RTC-03 | Architecture and technology evaluation; deployment models; E2EE feasibility; cost and TCO | **ANIS-RTC-002** — Architecture & Technology Evaluation |
| RTC-04 | Proof of concept (only after approval) | PoC report; measured targets for RTC-NFR-05 and 11 |

The architecture study and provider evaluation belong to **RTC-03**, and the privacy study to **RTC-02**. All references in revision 0.2.0 follow this table. Neither RTC-02 nor RTC-03 has started.

## 3. Conceptual architecture (study only, not approved)
Booking Engine → Session Communication Manager → either the existing External Link Module (LNK, unchanged) or the RTC Join Policy → Unified RTC Engine → Provider Adapter → Audio / Video modes → optional future Recording Module.

**Cross-cutting:**
- server-side authorization;
- booking lifecycle enforcement;
- provider-scoped tokens distinct from login OTP;
- verified provider-side disconnection;
- outbox and after-commit operations;
- idempotency, retries and reconciliation;
- audit without credentials or content;
- webhook authentication;
- room generation and stale-event protection.

Replacing a provider is expected to need integration work and cost. The adapter limits coupling; it does not make a replacement free.
