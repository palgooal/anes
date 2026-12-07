# ANIS-CR-004 — Proposed Scope Expansion: Integrated Real-Time Communication (Draft, Revision 0.2.1)

| Field | Value |
|---|---|
| Change request | ANIS-CR-004 |
| Version | 0.2.1 (revises 0.2.0, committed in `8d5bc7f`; 0.1 archived in `archive/v0.1/`) |
| Status | **Draft — Pending Owner Review & Association Approval.** This is a **proposed scope expansion**. It is **not approved for implementation.** The owner adopted the RTC-01 requirements wording as a documentation baseline (2026-12-06); that adoption is not approval of this change request by the association. |
| Date | 2026-12-06 |
| Requested by | Project owner (study request ANIS-RTC) |
| Approval authority | Association, for scope, policy and budget; project owner, for prioritization and rollout; legal or privacy review, advisory |
| Related | ANIS-RTC-001 0.2.1 (requirements), ANIS-RTC Owner Requirements Baseline v1.0, RTC Decision Matrix 0.2.1, ANIS-RTC-004 Traceability Matrix 0.2.1, Pending Approvals Register 0.2.1, RTC-00 Corrections Report 0.2.0 |

## 1. Summary
- **Proposal:** add an optional integrated audio and video channel for one-to-one remote sessions inside ANIS, next to the existing external meeting link (LNK).
- **This revision records:**
  - the owner's study decisions RTC-DEC-01 to 16;
  - the disposition of engineering findings RTC-F01 to F32;
  - the owner's adoption of the requirements wording (RTC-01 v0.2.1, 2026-12-06), which is a documentation decision only.
- **Owner study decisions are not association approval.**
  - The current approved MVP and its LNK behaviour stay unchanged.
  - Nothing in this request authorizes code, providers, servers, subscriptions or spending.

## 2. Current documented scope (baseline)
- **External meeting service:** remote sessions are held through an external meeting service. Sources: Overview 12.1 and scope document v0.5, sections 2.13, 4.6 and 4.12. The SRS (pages 13 and 18, visually verified) names Zoom ("لقاء في الزوم"); this is historical context, not a mandatory selection of Zoom.
- **No internal system:** an internal meeting system is excluded (Overview 12.1).
- **LNK as implemented:**
  - one meeting link per confirmed remote booking;
  - visible only to the beneficiary and the assigned provider;
  - available until `ends_at`;
  - dropped on cancellation, rescheduling and reassignment;
  - not deleted on closure;
  - Demo and Live kinds kept separate.
- **Owner-baselined, not association-approved:** the current MVP scope is the owner's functional baseline (ANIS-DEV-DEC-002, category A2), which adopts the draft scope document v0.5 as a provisional functional basis (category A5 items). It is **not formal association approval** of the scope document; the MVP documents carry the convention "Approved (Internal — Owner, for Development) — Pending Association Approval".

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
| Join policy | Local preflight from −10 min; media from start to scheduled end; 5- and 1-minute warnings; termination at end; no grace; no rejoin | Controlled session extension is **in R1** by owner decision of 2026-12-06 (RTC-DEC-07 revision, decision matrix §3; requirements RTC-EXT-01 to 14 in ANIS-RTC-001 0.2.2): provider only, final five minutes, 5/10/15 minutes, once, no conflict, no charge. Association operational approval pending. Longer or repeated extension: not proposed |
| Recording | **None** (RTC-DEC-03 AB): data model and architecture only allow later extension | Optional recording, disabled by default, with two-party consent, access, retention (RTC-DEC-04 to 06) |
| Participants | Exactly 2, enforced provider-side or by an equivalent media-server mechanism; no token or credential sharing; no unauthorized duplicate participation; architecture designed for later extension | Companions, interpreters, legal guardians, observers (RTC-DEC-14), after association policy |
| Admin access | Denied by default; no silent monitoring; admin joining disabled; no remote control of microphones or cameras; removal of an unauthorized participant without joining | Exceptional, consented, visible support access (RTC-DEC-13) |
| Fallback | Manual admin switch after failed reconnection and verified termination | — (no automatic switching) |
| Outcome | Connection summary advisory only; shared connection duration with telemetry status; provider and administrator summaries (metadata only, RTC-OUT-10); no automatic session outcome and no outcome-dependent messages from RTC events | — |
| Encryption | HTTPS, encrypted audio and video transport, no misleading encryption claims, metadata exposure reviewed before launch, no secrets in logs; key management studied | E2EE (deferred to RTC-03 and legal review); if adopted, no silent downgrade (RTC-ENC-05) |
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
- **Scenarios:** assume 3 sessions per beneficiary per month, 30 minutes each, 2 participants. These are study assumptions, not measured demand or forecasts.

| Beneficiaries | Monthly participant-minutes |
|---:|---:|
| 50 | 9,000 |
| 100 | 18,000 |
| 250 | 45,000 |
| 500 | 90,000 |
| 1,000 | 180,000 |

RTC-03 must report these quantities separately: session duration, participant-minutes, concurrent rooms, concurrent participants, TURN-relayed traffic and actual bandwidth. The table does not determine concurrency or peak load. RTC-03 also evaluates SLAs, business continuity and disaster recovery, usage limits and budget-overrun alerts, human operating costs and scaling costs (RTC-OPS-04 to 06, 13, 14).

## 7. Impact
| Area | Impact |
|---|---|
| Scope | Reverses the "no internal meeting system" exclusion for pilot bookings; association decision required |
| Booking engine | Communication mode per booking; lifecycle events drive revocation; LNK logic unchanged |
| Security | Token issuance, rate limiting, webhook authentication, verified disconnection, kind isolation |
| Privacy | Privacy notice update; metadata minimization; no recording in the first release |
| Operations | Monitoring, alerts, incident runbook, fallback procedure; a queue worker is required (none runs in production today, EXT-WA-06) |
| Cost | Unknown until RTC-03; **no spending authorized** (RTC-DEC-16). No financial commitment before MVP launch; after launch, explicit owner authorization and association budget approval are still required (RTC-OPS-01, 12) |
| Testing | Device and browser matrix, load tests, accessibility (WCAG 2.2 AA), RTL |
| UAT | Existing LNK UATs (UAT-01 to UAT-10) must stay unaffected (RTC-AC-07). LNK acceptance is itself still open: UAT-05 blocked, UAT-08 to 10 partial, UAT-06 and 07 pending owner acceptance (LNK-FV-02 stopped by owner decision, 2026-12-05) |

## 8. Dependencies and blockers
- **Association approval** of this scope expansion, and of the decisions marked "association pending" (Approvals Register).
- **Legal opinion** on data residency (RTC-DEC-09), recording (RTC-DEC-04 to 06), privacy notice and metadata.
- **RTC-02 (ANIS-RTC-003):** privacy, recording and retention study.
- **RTC-03 (ANIS-RTC-002):** architecture, deployment model, provider evaluation, E2EE feasibility, TCO over 12 and 36 months.
- **Association budget** and an operations owner (RTC-DEC-16).
- **Resolved in v0.2.1:** the group wording (EG-01 to EG-06) was adopted by the owner as new wording (2026-12-06), and the visual verification of SRS pages 11–18 (RTC-F05) was completed and accepted. Neither resolves an association or legal question.
- **Pending external approvals do not block RTC-02 and RTC-03 studies.**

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
- **Owner documentation decisions (v0.2.1, 2026-12-06):** Decision A (adoption of the requirements wording) and Decision B (RTC-OUT-10 in the first release). Statuses above unchanged.

## 11. Out of scope for this change request
- Implementation, an SDK, a provider, a server or a subscription.
- Recording in the first release.
- More than two participants.
- Session extension beyond the controlled extension of RTC-DEC-07 (revised 2026-12-06: one provider-initiated extension of 5, 10 or 15 minutes is now in the proposed R1 scope; this line previously read «Session extension»).
- Automatic session outcomes.
- Automatic fallback switching.
- Native apps.
- Changes to LNK.

## 12. Approval
| Role | Decision | Date |
|---|---|---|
| Project owner | Requirements wording adopted as a documentation baseline (RTC-01 v0.2.1, Decisions A and B). Final acceptance of this change request: pending | 2026-12-06 (wording only) |
| Association | Pending | — |
| Legal or privacy review | Pending (advisory) | — |

## 13. Work-package mapping (RTC-F29)
| Stage | Output |
|---|---|
| RTC-02 | ANIS-RTC-003 — Privacy, Recording & Retention |
| RTC-03 | ANIS-RTC-002 — Architecture & Technology Evaluation (includes cost and TCO) |
| RTC-04 | Proof of concept, only after approval |

Neither RTC-02 nor RTC-03 has started. The next objective is RTC-02 (privacy study) and RTC-03 (comparison of actual audio and video technologies, deployment models and costs).
