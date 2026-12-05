# ANIS-CR-004 — Internal Audio/Video Session Communication (ANIS-RTC) — Draft

| Field | Value |
|---|---|
| ID | ANIS-CR-004 (proposed number; not yet entered in `CHANGE-REQUESTS.md`) |
| Status | **Draft — Pending Owner Review & Association Approval** |
| Date | 2026-12-05 |
| Requested by | Project owner (study authorization RTC-00/RTC-01) |
| Approving authority | The association (scope); the owner (submission) |
| Note | This draft does not approve anything on behalf of the association. The owner's study approval is not approval to implement. |

## 1. Current scope
- Remote sessions are held through an **external meeting service approved by the association** (scope document v0.5, sections 2.13 and 4.6). Remote reflection sessions in the original SRS are held "في الزوم" (SRS pages 13 and 18).
- The administrator enters one current meeting link per booking. It is shown only to authorized users and hidden after closure, cancellation or end time. Notification is manual (LNK-1 to 8; implemented, not deployed; manual UAT 2/10).
- **Out of MVP:** automatic meeting link creation and an **internal meeting system** (Overview 12.1; scope 4.12); group and family sessions (scope 2.4 and 4.6).
- **Contact method** (audio, video or both): pending association decision (DEV-PND-04).
- **Approval reality:** the scope document is a draft and not association-approved; all owner approvals are "Pending Association Approval".

## 2. Proposed scope
- An internal one-to-one **audio** and **video** session capability, ANIS-RTC, for confirmed remote bookings. It is tied to the booking engine through an independent join policy (ANIS-RTC-001, RTC-BR-01).
- **The external meeting link stays** as an alternative or fallback mode (one active mode per booking).
- **Session recording and storage only as a conditional option**, enabled only if the association approves a recording, consent, access and retention policy and a legal review passes.
- **Independent RTC infrastructure**, with Saudi hosting and data residency to be evaluated. No provider is selected by this request.

## 3. Business justification (to be confirmed by the owner and the association)
- One controlled entry point for beneficiaries and providers, with no dependency on third-party meeting accounts or links that can be forwarded (LNK risk A.5.31, A.5.32).
- Access tied to the booking lifecycle: automatic denial after cancellation, rescheduling, reassignment and closure, which external links cannot enforce.
- Potential compliance with data residency expectations for sensitive palliative-care conversations.
- Reduced dependency on a single meeting vendor.

## 4. Functional impact
- **New:** join screens, device check, in-session controls, reconnection, mode switching, admin status view; recording screens (conditional).
- **Changed:** dashboards and «حجوزاتي» show an RTC join entry when the booking mode is RTC. The LNK behaviour and `Booking::acceptsMeetingLink()` stay unchanged.
- **Booking operations** (cancel, reschedule, reassign, close) gain RTC revocation side effects through local state and an outbox.
- **Session results:** unchanged; no automatic conclusions from connection data.

## 5. Technical impact
- **New components:**
  - local room/access state;
  - transactional outbox and worker;
  - provider adapter;
  - token endpoint;
  - webhook receiver;
  - reconciliation job;
  - join policy.
- See Appendix A for the Session Communication Manager concept.
- **New dependency:** a provider client SDK or media library, which needs approval under ANIS-DEV-DEC-010. No Laravel broadcasting unless a later requirement needs it (RTC-F04).
- **Server processes:** a running queue worker and scheduler, which production does not have today (EXT-WA-06).
- **Testing:** browser and device matrix, load tests including TURN, and failure injection for revocation.

## 6. Security and privacy impact
- **New sensitive data flows:** live audio and video; recordings (conditional); technical telemetry.
- **Required:**
  - token security (RTC-SEC-02 to 04);
  - fail-closed authorization;
  - webhook security;
  - encryption in transit;
  - an E2EE decision;
  - key management separate from `APP_KEY`;
  - audit without content.
- **Privacy:**
  - data minimization to the provider;
  - residency decision;
  - no hidden admin presence;
  - updated privacy notice;
  - recording consent, access and retention (conditional);
  - a DPIA-style assessment recommended (ANIS-RTC-003).
- **Legal review:** applicable Saudi data protection requirements for health-adjacent and sensitive data; recording consent; cross-border transfer (to be assessed by qualified counsel, not by this draft).

## 7. Infrastructure impact
- Current production is **cPanel hosting** (BOOKING-ENGINE section 13), which is not suitable for media servers, TURN (UDP and high ports), or long-running workers.
- Needed (managed or self-hosted, to be evaluated):
  - media routing (SFU);
  - STUN/TURN;
  - a TLS domain;
  - a queue worker and scheduler;
  - monitoring;
  - storage for recordings (conditional);
  - backups;
  - a Saudi region if residency is required.
- Capacity from load tests (RTC-F03), not from the monthly session count.

## 8. Financial impact (categories only; no prices researched or committed)
- Infrastructure (servers, bandwidth, TURN egress) or managed provider usage fees.
- Recording storage and backup (conditional).
- Monitoring and alerting.
- Domain and TLS.
- Development, testing and security review effort.
- Legal and privacy review.
- Ongoing operations and support.

## 9. Operational impact
- **Runbooks:** RTC outage leading to the external link fallback; incident handling (A.5.32, A.5.33); participant removal; reconciliation alerts.
- **Support:** device and browser troubleshooting for beneficiaries, many of whom may be patients or elderly companions.
- **Admin training:** mode switching, status view, recording access (conditional).
- **On-call or monitoring responsibility:** to be assigned.

## 10. Dependencies
- Association approval of this change request **and** of the base scope (scope document v0.5, ANIS-CR-002, CR-PENDING-01).
- DEV-PND-04 (audio, video or both).
- CNF-DEV-03 (beneficiary accounts), because RTC join requires account ownership.
- SCOPE-PND-08 (fallback methods), 09/14 (privacy incidents), 12/16 (companions), 17 (access to results), 18 (retention).
- Legal and privacy review.
- Infrastructure decision and budget.
- ANIS-DEV-DEC-010 approval of any client SDK.
- LNK completion and deployment, as the fallback path.

## 11. Risks
| Risk | Effect | Mitigation (proposed) |
|---|---|---|
| Scope not approved | Work wasted | No implementation before approval; study only |
| Hosting unsuitable | Cannot run RTC | Separate RTC infrastructure decision (RTC-02) |
| Revocation delayed (worker or provider outage) | Unauthorized person remains connected | Fail-closed join, outbox retries, reconciliation, latency alert |
| TURN share and bandwidth underestimated | Poor quality, cost overrun | Load test with relayed clients; capacity margin |
| Device and browser problems for patients | Failed sessions | Pre-join check, external fallback, support runbook |
| Recording legal exposure | Regulatory and reputational harm | Recording disabled unless approved; consent, access audit, retention |
| E2EE vs recording conflict | Design rework | Decide RTC-DEC-12 before design |
| Vendor lock-in | Cost and migration risk | Session Communication Manager abstraction |
| Delay to MVP | Launch slips | RTC is a separate track; MVP launches with external links |

## 12. Exclusions
- Group, family or multi-party sessions; companions and interpreters (unless separately approved).
- Native mobile apps.
- Text chat, file sharing and screen sharing (unless separately requested).
- Transcription, AI analysis and automated notes.
- Automatic attendance or outcome decisions.
- Medical or emergency services.
- Recording, until its policy is approved.

## 13. Required approvals
1. Owner review of this draft.
2. Association approval of the change request (scope), DEV-PND-04, and the recording policy (if any).
3. Legal and privacy review (residency, consent, retention).
4. Owner approval of the technology and provider (after RTC-03 evaluation) and of any SDK (DEC-010).
5. Owner approval of budget and infrastructure.

## 14. Impact on MVP launch
**None, by design.** MVP launches on the external meeting link path (LNK) once LNK acceptance and the existing launch blockers are complete (Overview 13.3). ANIS-RTC runs as a separate track after roadmap phase 7 ("الجلسات"; ANIS-DEV-01 roadmap, which is itself not approved), and it neither blocks phase 8 (testing and launch) nor changes LNK acceptance criteria.

## Appendix A — Session Communication Manager (concept for study, not an approved design)
A logical layer between the booking engine and communication modes:

- **Interface (conceptual):** `prepare(booking)`, `joinFor(user, booking)` (returns an entry point or a refusal), `revoke(booking, reason)` (local state plus outbox), `close(booking)`, `status(booking)`.
- **Modes (adapters):**
  - **External Meeting Link:** wraps LNK as is, with no behaviour change.
  - **RTC Audio** and **RTC Video:** provider adapter; tokens, rooms, participant removal.
- **Optional Recording Service:** enabled only by approved policy; separate storage, keys and access audit.
- **Booking engine stays the owner of lifecycle rules.** It emits lifecycle events and writes local state and the outbox in its transaction. The manager handles provider calls after commit.
- **Goal:** limit provider coupling to one adapter, keep the booking engine unchanged in behaviour, and allow a mixed estate (external link plus RTC) during transition.
