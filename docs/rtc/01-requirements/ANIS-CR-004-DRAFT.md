# ANIS-CR-004 — Proposed Scope Expansion: Integrated Real-Time Communication (Draft, Revision 0.2.0)

| Field | Value |
|---|---|
| Change request | ANIS-CR-004 |
| Version | 0.2.0 (revises 0.1 in ANIS-RTC-01-Review-Pack.zip, which is preserved unchanged) |
| Status | **Draft — Pending Owner Review & Association Approval.** This is a **proposed scope expansion**. It is **not approved for implementation.** |
| Date | 2026-12-05 |
| Requested by | Project owner (study request ANIS-RTC) |
| Approval authority | Association, for scope, policy and budget; project owner, for prioritization and rollout; legal or privacy review, advisory |
| Related | ANIS-RTC-001 0.2.0 (requirements), RTC Decision Matrix 0.2.0, Traceability Matrix 0.2.0, Approvals Register 0.2.0, RTC-00 Corrections Report 0.2.0 |

## 1. Summary
- **Proposal:** add an optional integrated audio and video channel for one-to-one remote sessions inside ANIS, next to the existing external meeting link (LNK).
- **This revision records:**
  - the owner's study decisions RTC-DEC-01 to 16;
  - the disposition of engineering findings RTC-F01 to F32.
- **Owner study decisions are not association approval.**
  - The current approved MVP and its LNK behaviour stay unchanged.
  - Nothing in this request authorizes code, providers, servers, subscriptions or spending.

## 2. Current documented scope (baseline)
- **External meeting service:** remote sessions are held through an external service approved by the association. Sources: Overview 12.1 and scope document v0.5, sections 2.13, 4.6 and 4.12. The SRS, pages 13 and 18, says "لقاء في الزوم".
- **No internal system:** an internal meeting system is excluded (Overview 12.1).
- **LNK as implemented:**
  - one meeting link per confirmed remote booking;
  - visible only to the beneficiary and the assigned provider;
  - available until `ends_at`;
  - dropped on cancellation, rescheduling and reassignment;
  - not deleted on closure;
  - Demo and Live kinds kept separate.
- **Not approved by the association:** the scope document v0.5 is a draft. The owner baseline is ANIS-DEV-DEC-002.

## 3. Proposed change
- **Pilot:** an RTC channel enabled for **selected pilot bookings** (RTC-DEC-01 CB).
- **External links stay the default during the pilot.**
  - RTC may become the default only after pilot acceptance and the required approvals.
  - External links remain an approved fallback.
- **Modes (RTC-DEC-02 C):**
  - The beneficiary chooses audio or video per booking. The camera is optional; audio-only is always available.
  - The rollout is audio-first, on one unified engine.
  - Audio-only is enforced server-side.
- **One-to-one only:** exactly two participants in the first release (RTC-DEC-14 B).

## 4. Current release versus future capabilities
| Area | First RTC release (if approved) | Future capability (not a first-release requirement) |
|---|---|---|
| Channel | Pilot RTC for selected bookings; LNK default and fallback | RTC as default after acceptance |
| Media | Audio phase, then video phase; beneficiary chooses mode; audio-only always available | — |
| Join policy | Local preflight from −10 min; media from start to scheduled end; 5- and 1-minute warnings; termination at end; no grace; no rejoin | Session extension (deferred, RTC-DEC-07) |
| Recording | **None** (RTC-DEC-03 AB): data model and architecture only allow later extension | Optional recording, disabled by default, with two-party consent, access, retention (RTC-DEC-04 to 06) |
| Participants | Exactly 2 | Companions, interpreters, legal guardians, observers (RTC-DEC-14), after association policy |
| Admin access | Denied by default; no silent monitoring; admin joining disabled; removal of an unauthorized participant without joining | Exceptional, consented, visible support access (RTC-DEC-13) |
| Fallback | Manual admin switch after failed reconnection and verified termination | — (no automatic switching) |
| Outcome | Connection summary advisory only; no automatic session outcome | — |
| Encryption | HTTPS, encrypted media transport, key separation, no secrets in logs | E2EE (deferred to RTC-03 and legal review) |
| Residency | Not decided (RTC-DEC-09 deferred) | Per legal opinion |

## 5. Conceptual architecture (study only, not approved)
Booking Engine → Session Communication Manager → either the External Link Module (LNK, unchanged) or the RTC Join Policy → Unified RTC Engine → Provider Adapter → Audio / Video modes → optional future Recording Module.

**Boundaries:**
- No remote provider call inside a database transaction; outbox and after-commit operations only.
- Token expiry is not proof of disconnection; removal is verified provider-side.
- No Laravel Reverb, Pusher or other broadcasting is added automatically. ANIS-DEV-DEC-010 is preserved.
- Provider-scoped access tokens are distinct from login OTP.
- Room generation protects against stale events; Demo and Live are isolated.
- A provider adapter limits coupling; it does not make a replacement free (RTC-DEC-11).

## 6. Usage assumptions for RTC-03 (not limits, not commitments)
- **Base planning case:** 10 providers, 50 beneficiaries, 150 sessions per month, 75 session-hours per month.
- **Scenarios:** assume 3 sessions per beneficiary per month, 30 minutes each, 2 participants.

| Beneficiaries | Monthly participant-minutes |
|---:|---:|
| 50 | 9,000 |
| 100 | 18,000 |
| 250 | 45,000 |
| 500 | 90,000 |
| 1,000 | 180,000 |

RTC-03 must report these quantities separately: session duration, participant-minutes, concurrent rooms, concurrent participants, TURN-relayed traffic and actual bandwidth. The table does not determine concurrency or peak load.

## 7. Impact
| Area | Impact |
|---|---|
| Scope | Reverses the "no internal meeting system" exclusion for pilot bookings; association decision required |
| Booking engine | Communication mode per booking; lifecycle events drive revocation; LNK logic unchanged |
| Security | Token issuance, rate limiting, webhook authentication, verified disconnection, kind isolation |
| Privacy | Privacy notice update; metadata minimization; no recording in the first release |
| Operations | Monitoring, alerts, incident runbook, fallback procedure; a queue worker is required (none runs in production today, EXT-WA-06) |
| Cost | Unknown until RTC-03; **no spending authorized** (RTC-DEC-16) |
| Testing | Device and browser matrix, load tests, accessibility (WCAG 2.2 AA), RTL |
| UAT | Existing LNK UATs (UAT-01 to UAT-10) unaffected |

## 8. Dependencies and blockers
- **Association approval** of this scope expansion, and of the decisions marked "association pending" (Approvals Register).
- **Legal opinion** on data residency (RTC-DEC-09), recording (RTC-DEC-04 to 06), privacy notice and metadata.
- **RTC-02 (ANIS-RTC-003):** privacy, recording and retention study.
- **RTC-03 (ANIS-RTC-002):** architecture, deployment model, provider evaluation, E2EE feasibility, TCO over 12 and 36 months.
- **Association budget** and an operations owner (RTC-DEC-16).
- **Verbatim group wording:** the approved wording for RTC-DEV, ENC, ADM, CMP, OUT and OPS (evidence gaps EG-01 to EG-06).
- **RTC-F05:** the original SRS pages 11–18 still need visual verification.

## 9. Risks
- Scope creep into recording or group sessions; mitigated by the current/future separation above.
- Residency constraints narrowing provider options.
- Operations burden of media infrastructure.
- Users' devices and networks; mitigated by audio-first and the fallback.
- Copied external URLs cannot be revoked from ANIS (RTC-BR-11).

## 10. Decisions recorded (summary; see the Decision Matrix)
- **Owner approved:** DEC-10, DEC-15 (association confirmation pending), DEC-16 (association budget pending; no spending).
- **Security baseline approved, E2EE deferred:** DEC-12.
- **Provisionally approved:** DEC-01 to 08, DEC-13, DEC-14.
- **Partially deferred:** DEC-11, model choice to RTC-03.
- **Deferred:** DEC-09, legal.

## 11. Out of scope for this change request
- Implementation, an SDK, a provider, a server or a subscription.
- Recording in the first release.
- More than two participants.
- Session extension.
- Automatic session outcomes.
- Automatic fallback switching.
- Native apps.
- Changes to LNK.

## 12. Approval
| Role | Decision | Date |
|---|---|---|
| Project owner | Pending review of revision 0.2.0 | — |
| Association | Pending | — |
| Legal or privacy review | Pending (advisory) | — |

## 13. Work-package mapping (RTC-F29)
| Stage | Output |
|---|---|
| RTC-02 | ANIS-RTC-003 — Privacy, Recording & Retention |
| RTC-03 | ANIS-RTC-002 — Architecture & Technology Evaluation (includes cost and TCO) |
| RTC-04 | Proof of concept, only after approval |

Neither RTC-02 nor RTC-03 has started.
