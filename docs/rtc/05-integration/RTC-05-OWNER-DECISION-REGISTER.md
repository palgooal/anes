# ANIS-RTC — RTC-05 Owner Decision Register (D-01 to D-14, N-01 to N-07, C-01)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/RTC-05-OWNER-DECISION-REGISTER.md` |
| Version | 0.16.0 |
| Date | 2026-12-11 |
| Source | Owner messages «ANIS — RTC-05 Architecture & Design Authorization» (D-01 to D-14) and «ANIS — RTC-05 Final Architecture Revision Authorization» (N-01 to N-07 and the geographic scope clarification) and «ANIS — RTC-05 Targeted Final Revision — C-01 Authorization» (C-01), all 2026-12-10, after [RTC-INTEGRATION-READINESS-REVIEW.md](RTC-INTEGRATION-READINESS-REVIEW.md) |
| Status | **22 owner decisions approved (D-01 to D-14, N-01 to N-07, C-01; 2026-12-10). RTC-05 — Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered as DR-29, §4A). Accepted content: 0.2.1. **RTC-06 — Completed — Accepted with Documented Limitations** (2026-12-11, §4B). **RTC-07 F1 — Completed — Accepted with Documented Open Items** (2026-12-11, §4E); **F2 — Completed — Accepted with Deferred Verification Items** (2026-12-12, §4H); **F3 — Completed — Accepted with Deferred Verification Items** (2026-12-12, §4J); **F4 — Completed — Accepted with Deferred Verification Items** (2026-12-12, §4L); **F5 — Completed — Accepted with Deferred Verification Items** (2026-12-12, §4M); **F6 — Completed — Accepted with Deferred Verification Items** (2026-12-13, §4N; RTC-07 phase criterion not fully met, launch HOLD). Association and legal approvals pending |
| Central register | Pointer entries in [DECISION-LOG §10.17](../../00-governance/DECISION-LOG.md); RTC-DEC-01 revision in [RTC Decision Matrix §9](../01-requirements/RTC-DECISION-MATRIX.md) |

## 1. Approval levels (DOC-POL-10)

Every decision below is an **owner decision** (category A2). None of them:
- is association approval of ANIS-CR-004 or of any requirement;
- is a legal or privacy clearance;
- activates RTC (`RTC_ENABLED` stays `false`);
- authorizes RTC-06 or RTC-07, a purchase, a DNS change, a deployment, a push or a merge;
- closes any of LB-01 to LB-10 or any open finding (L-1 to L-4, REPLAY-02, SPK-17, SPK-15).

State after these decisions: **Owner Decisions Approved — Ready to Start RTC-05.**

## 2. Decisions

Each row gives the option chosen, then the approved conditions verbatim in substance. Condition identifiers are the owner's. "Trace" names the requirements, decisions and findings the decision acts on.

### D-01 — Architecture authorization (Option A)
- Prepare the RTC-05 architecture documents; code, documentation and current infrastructure may be analysed.
- No code change, no database migration, no dependency installation, no purchase.
- Stop at the RTC-05 acceptance gate.
- **Trace:** RTC-DEC-21; RTC-DEC-25; CR-004 work package RTC-05.

### D-02 — Infrastructure ownership (Option D)
- A dedicated server **in the association's name, inside Saudi Arabia**. The association provides and funds it.
- PalGoals specifies, prepares and secures it.
- The shared PalGoals server is not used for RTC. Oracle Cloud or any other provider is **not** adopted automatically.
- Local development continues in parallel. Specifications are studied before any purchase.
- **Trace:** RTC-DEC-09 (storage in Saudi Arabia); RTC-DEC-11; RTC-DEC-21; LB-01 to LB-07; Readiness Review §10 (options A to E; option D was not among them and is recorded as a new option).
- **Pending:** association provision and funding; specification document ([ANIS-RTC-005-INFRASTRUCTURE.md](ANIS-RTC-005-INFRASTRUCTURE.md)).

### D-03 — Association and legal clearance (Option A)
- The owner allows **planning** a limited demo with synthetic data. An external demo is conditional on association approval and legal verification.
- Beneficiary data and the database stay hosted in Saudi Arabia.
- Cross-border processing of media, metadata and connections is studied.
- No recording; no real beneficiary data.
- Owner approval is not a substitute for association or legal approval.
- **Trace:** RTC-DEC-09; LQ-RTC-01 to 07; AQ-RTC-13; RTC-PRV-02.

### D-04 — DNS and TLS (Option A)
- Association sub-domains for the RTC and TURN services, **DNS only**, with public trusted TLS certificates.
- Administration interfaces and the LiveKit API are never exposed directly to the Internet.
- Final names need separate approval. No DNS change, certificate issuance or external configuration now.
- **Trace:** LB-01; LB-03; RTC-SEC-01; Readiness Review G-03.

### D-05 — Dependencies (Option A)
- Candidate versions: `livekit-client` 2.26.2; LiveKit Server 1.13.11; Caddy 2.11.9; Node.js LTS (chosen after study); the TURN server built into LiveKit, subject to architectural verification.
- **Conditions:**
  - review vulnerabilities in direct and transitive dependencies, and review licences;
  - pin the approved versions exactly in lock files at implementation;
  - no final approval of versions before the review;
  - no external PHP SDK; the RtcProvider adapter uses Laravel's existing capabilities;
  - no upgrade of unrelated dependencies; nothing installed before the matching implementation stage is approved.
- **ANIS-DEV-DEC-010 kept:**
  - the stack stays Laravel, Blade, Tailwind CSS v4, Vite, Vanilla JavaScript and Fetch API;
  - no Livewire, Volt, Flux, Alpine, Vue or React, and no other unapproved dependency.
- **Trace:** RTC-DEC-11; RTC-DEC-17; dependency review in [ANIS-RTC-005 §13](ANIS-RTC-005.md).

### D-06 — Database architecture (Option A)

Three new tables: `booking_rtc_sessions`, `rtc_join_grants`, `rtc_session_events`. The `bookings` structure is not changed, and no migration runs before RTC-06 is approved.

> **Amended by C-01 (2026-12-10, §2C):** a fourth, single-purpose table `rtc_settings` is allowed, for the central meeting-channel setting only. The text above is kept as approved. The conditions D-06-C01 to C10 apply to the four tables.

| Condition | Text |
|---|---|
| D-06-C01 | One active meeting generation per booking, including under concurrent requests |
| D-06-C02 | Join credentials cannot be reused, and a legitimate participant cannot be displaced without authorization |
| D-06-C03 | Beneficiary and provider identity are checked against the current identity model |
| D-06-C04 | `effective_ends_at` is initialised to the booking's original end at activation |
| D-06-C05 | No join credential, API key or cookie is stored in the database or the logs |
| D-06-C06 | Event metadata is limited to an allow-list of fields |
| D-06-C07 | Webhook signatures are verified and replays are not processed twice |
| D-06-C08 | Constraints, transactions and concurrency are tested on MariaDB and SQLite, as each engine allows |
| D-06-C09 | Booking state, meeting state and session result stay independent |
| D-06-C10 | The new migrations have a safe rollback |

- **Trace:** [ANIS-RTC-005-DATABASE.md](ANIS-RTC-005-DATABASE.md); RTC-BR-04; RTC-DEC-15; SR-2.

### D-07 — Automatic RTC provisioning (Modified Option B; revises RTC-DEC-01)
- **Reason recorded by the owner:** the association's administration does not want to add meeting links manually for each session.
- **What is required:**
  - automatic provisioning for every eligible booking;
  - a central setting for the default channel; RTC is the default when enabled centrally;
  - automatic binding to a booking that is confirmed, remote and assigned to an eligible provider;
  - room creation only when needed, secured and authorized;
  - automatic credentials by eligibility and timing;
  - a join button for the beneficiary and the provider, with no link to copy or send.
- **LNK as fallback:**
  - LNK stays the fallback for failures;
  - never both channels for participants at once;
  - switching to LNK is manual, after the RTC connection is verified ended.
- **Lifecycle:**
  - invalidation on cancellation, rescheduling, provider change or closure;
  - automatic re-provisioning when the booking is eligible again;
  - audit of relevant actions.
- **Limits:**
  - in-person bookings are not affected;
  - meeting state never changes the booking status or the session result;
  - existing bookings are not converted without a separate decision;
  - `RTC_ENABLED=false` until activation is approved.
- **Instructions:** update RTC-DEC-01 and its related documents, keeping the earlier decision and recording why it changed. Study where the central setting is stored, using the existing structure, without a new table or an unapproved change.
- **Done in RTC-05:**
  - [Decision Matrix §9](../01-requirements/RTC-DECISION-MATRIX.md);
  - ANIS-RTC-001 Addendum B (revised RTC-FR-21);
  - DECISION-LOG §10.16 and §10.17;
  - storage study in [ANIS-RTC-005 §6.2](ANIS-RTC-005.md), which needed owner decision **N-01** (approved 2026-12-10, §2A; storage was conflict C-01, decided in §2C).
- **Trace:** RTC-FR-21 (revised); RTC-BR-04; RTC-FR-13; RTC-DEC-08; AQ-RTC-02.

### D-08 — Participant identity and privacy (Modified Option A)
- The technical identity inside LiveKit is separate from the identity shown in ANIS. LiveKit receives only random, non-identifying identifiers and roles.
- **Never sent to LiveKit:**
  - names, telephone numbers, e-mail addresses or health data as identifying data;
  - personal data in room names;
  - personal data in participant metadata.
- **Inside ANIS:**
  - names are shown under the existing permissions;
  - no join credential in logs;
  - no hidden administrator join;
  - no recording.
- The system is **not** described as fully anonymous: audio and video can carry personal information.
- **Trace:** RTC-PRV-01; new RTC-PRV-09 (Addendum B); RTC-DEC-13; threat T-16.

### D-09 — Extension and capacity protection (Option B)

RTC-DEC-07 and the extension policy are kept:
- provider only;
- during the final five minutes;
- 5, 10 or 15 minutes;
- once, with a 15-minute maximum;
- the beneficiary is notified immediately, and their approval is not required;
- no automatic charge;
- the same room continues;
- the original booking end is kept.

| Condition | Text |
|---|---|
| D-09-C01 | The provider's actual availability is checked before an extension is accepted |
| D-09-C02 | The provider's capacity is reserved for the whole accepted extension |
| D-09-C03 | Conflicting manual and exceptional bookings are prevented |
| D-09-C04 | Concurrent booking and extension requests are handled with appropriate transactions and locks |
| D-09-C05 | The original booking end time is kept |
| D-09-C06 | `effective_ends_at` decides the actual end of the meeting |
| D-09-C07 | The extra capacity is released on a verified meeting end or at the end of the extension, and the system stays safe when the end cannot be verified |
| D-09-C08 | Accepted and refused extensions are recorded |
| D-09-C09 | Conflicts and concurrency are tested on MariaDB |
| D-09-C10 | Administrative exceptional booking cannot bypass the protection |

- The booking engine gets the smallest necessary change. The `bookings` structure is not changed and the engine is not restructured.
- Race conditions, concurrency and partial failure between the database, the media server and the deadline agent are to be studied.
- **Trace:**
  - RTC-EXT-01 to 15;
  - new RTC-EXT-16 (Addendum B);
  - RTC-DEC-20 / R-13;
  - BKE lock order;
  - [ANIS-RTC-005-DATABASE §6](ANIS-RTC-005-DATABASE.md);
  - [ANIS-RTC-005 §7](ANIS-RTC-005.md).

### D-10 — Infrastructure topology (Option A)

ANIS and LiveKit run on **one dedicated association server** during the pilot. The services can be separated later.

| Condition | Text |
|---|---|
| D-10-C01 | Each service runs independently with limited privileges |
| D-10-C02 | MariaDB is never reachable from the Internet |
| D-10-C03 | Laravel, LiveKit and agent keys and secrets are separate |
| D-10-C04 | Administration and signalling interfaces are protected |
| D-10-C05 | Each service has resource limits |
| D-10-C06 | Separate sub-domains per D-04 |
| D-10-C07 | LiveKit can move to its own server without a fundamental change to ANIS |
| D-10-C08 | CPU, memory and network use are monitored |
| D-10-C09 | Authorization and webhook signature checks stay in place even with the services on the same host |
| D-10-C10 | Production specifications are approved only after load, capacity and security tests |

- **Initial study specification:** 4 vCPU, 8 GB RAM, 80 GB NVMe, Ubuntu 24.04 LTS, fixed public IPv4, TCP and UDP, Linux administration and SSH access.
- **Not** a purchase specification and not a production capacity guarantee.
- **Trace:** [ANIS-RTC-005-INFRASTRUCTURE.md](ANIS-RTC-005-INFRASTRUCTURE.md); LB-01, LB-02, LB-05, LB-07.

### D-11 — Integrated Demo scope (Modified Option A)
- **Mandatory in the first integrated demo:**
  - automatic provisioning;
  - booking and assigned-provider binding;
  - joining inside ANIS;
  - audio and video;
  - camera and microphone on and off;
  - audio and camera device selection;
  - pre-session device check;
  - remaining-time countdown;
  - extension with capacity protection;
  - automatic termination;
  - credential revocation;
  - reconnection after network loss;
  - safe fallback to LNK;
  - a real Internet test between Palestine and Saudi Arabia before the association demo.
- **Deferred to the RTC MVP, not removed:**
  - provider-only screen sharing (RTC-FR-22);
  - RTC-OUT-10 administrative connection summary;
  - advanced operational monitoring;
  - the full device and browser compatibility matrix.
- Security controls, basic operational tests and legal and administrative approvals are **not** deferred.
- Recording, group meetings and remote control are not in the approved scope.
- **Geographic correction (§2B, 2026-12-10):** the D-11 text names a test "between Palestine and Saudi Arabia". The wording is kept as approved. After the owner's clarification, the mandatory pre-demo test is **Saudi Arabia ↔ Saudi Arabia over independent Saudi networks**. Palestine ↔ Saudi Arabia is a separate development, support and authorized-demo track.
- **Trace:** RTC-DEC-22 (final); RTC-FR-22; RTC-DEC-10; [ANIS-RTC-005-SCOPE-TRACEABILITY.md](ANIS-RTC-005-SCOPE-TRACEABILITY.md).

### D-12 — Sequential implementation gates (Option A)

RTC-06 (backend) and RTC-07 (frontend) are approved and executed separately.

| Condition | Text |
|---|---|
| D-12-C01 | RTC-06 does not start before RTC-05 is accepted |
| D-12-C02 | RTC-07 implementation does not start before RTC-06 is verified and accepted |
| D-12-C03 | Backend–frontend contracts are defined in advance ([ANIS-RTC-005-CONTRACTS.md](ANIS-RTC-005-CONTRACTS.md)) |
| D-12-C04 | An implementation and test report for each stage |
| D-12-C05 | No failing test is skipped and no partial result is hidden |
| D-12-C06 | No scope expansion without owner approval |
| D-12-C07 | `RTC_ENABLED=false` until activation is approved |
| D-12-C08 | Interface study and design may run in parallel, without implementation |
| D-12-C09 | Previously accepted tests are re-run only after a material change or when independent verification is needed |
| D-12-C10 | Backend and frontend acceptance is not operational or production acceptance |

### D-13 — Git and isolation (Option A)

| Condition | Text | RTC-05 status |
|---|---|---|
| D-13-C01 | Create branch `feature/rtc-integration` | **Done, 2026-12-10**: created locally from `b90c927e5b7ba66e53f4bb46a968df2d5ba3197f` |
| D-13-C02 | Check the starting point and Git state before creating it | Done: HEAD = documented checkpoint; one untracked file (the Readiness Review); no stash, no other change |
| D-13-C03 | Keep all earlier local commits | Kept: the branch contains the four local commits ahead of `origin/main` |
| D-13-C04 | Clear, scoped commits per stage | Pending: no commit before RTC-05 review |
| D-13-C05 | No merge into `main` without owner approval | Respected |
| D-13-C06 | No push without owner approval | Respected |
| D-13-C07 | No secrets, private certificates, environment files or sensitive logs in Git | Respected; to be checked again at commit |
| D-13-C08 | `RTC_ENABLED=false` by default | Design: [ANIS-RTC-005 §6.2, §6.3](ANIS-RTC-005.md) |
| D-13-C09 | LNK changed only within the approved integration limits | Design: [ANIS-RTC-005 §11](ANIS-RTC-005.md) |
| D-13-C10 | No deployment without separate approval | Respected |
| D-13-C11 | No destructive Git command or history rewrite without explicit approval | Respected |
| D-13-C12 | ANIS-DEMO and the RTC-04 PoC unchanged without approval | Respected: read only |

### D-14 — Parallel workstreams (Option A)

| Condition | Text |
|---|---|
| D-14-C01 | Local development is not suspended while waiting for the server |
| D-14-C02 | The RTC-05, RTC-06 and RTC-07 acceptance gates apply |
| D-14-C03 | No service or server purchase without separate approval |
| D-14-C04 | The shared PalGoals server is not used for RTC |
| D-14-C05 | Current demo and test environments are kept |
| D-14-C06 | A technical specification is prepared for the association ([ANIS-RTC-005-INFRASTRUCTURE.md](ANIS-RTC-005-INFRASTRUCTURE.md)) |
| D-14-C07 | No real beneficiary data in the demo |
| D-14-C08 | Legal and administrative approvals are not bypassed |
| D-14-C09 | Effort and schedule re-estimated against the fourteen decisions ([RTC-05-IMPLEMENTATION-PLAN.md](RTC-05-IMPLEMENTATION-PLAN.md)) |
| D-14-C10 | Local test success is not evidence of Internet readiness |
| D-14-C11 | No deployment or DNS change without separate approval |
| D-14-C12 | No scope expansion or reopening of approved decisions without reason and owner approval |

## 2A. Additional decisions N-01 to N-07 (2026-12-10)

Source: «ANIS — RTC-05 Final Architecture Revision Authorization». They answer the open points of [ANIS-RTC-005 v0.1.0 §15](ANIS-RTC-005.md). They do not reopen D-01 to D-14.

### N-01 — Hybrid meeting-method configuration (Option C)

A technical kill switch and a central setting in the administration panel.

| Condition | Text | Design |
|---|---|---|
| N-01-C01 | `RTC_ENABLED` stays an independent technical switch | ANIS-RTC-005 §6.2 |
| N-01-C02 | Central setting in the administration panel, for the authorized user only | §6.2; Contracts R12; Frontend §2.7 |
| N-01-C03 | Use the existing settings system after checking that it fits | **Checked: it does not fit.** Conflict **C-01** raised and **decided** (§2C): single-purpose `rtc_settings` |
| N-01-C04 | No fourth table; no change to `bookings` | **Amended by C-01-C03** for `rtc_settings` only. The "no change to `bookings`" part stands (C-01-C02) |
| N-01-C05 | Setting changes are audited | `audit_logs`, in the same transaction as the change (C-01-C06, C08) |
| N-01-C06 | A change applies to new eligible bookings only; existing bookings are not converted | Pinning at confirmation (N-02) |
| N-01-C07 | The administration cannot override the technical switch | §6.2 precedence |
| N-01-C08 | No LiveKit keys or connection secrets in the panel | Frontend §2.7; Threat T-21 |

### N-02 — Existing booking protection (Option B modified)

Confirmation time and an existing external link decide which bookings are never converted.

| Condition | Text | Design |
|---|---|---|
| N-02-C01 | Confirmation time, not creation time | `bookings.confirmed_at` checked as the source (§6.3); pinning happens inside the confirmation transaction |
| N-02-C02 | Bookings confirmed before activation are not converted | No generation row → `link` |
| N-02-C03 | Bookings with an earlier external link are not converted | Resolution row 3 |
| N-02-C04 | Activation time and setting changes are documented | `audit_logs` (setting) + deployment record (`RTC_ENABLED`) |
| N-02-C05 | RTC applies automatically to new eligible bookings | Generation created at confirmation |
| N-02-C06 | A setting change never changes an existing meeting's channel | Channel read from the pin, never from the current setting |
| N-02-C07 | External links are kept; activation deletes none | No link deletion except the existing LNK-5 hooks |
| N-02-C08 | Concurrency between confirmation and a setting change | The `rtc_settings` row: shared lock in the confirmation, exclusive in the change (Database §5; C-01-C09) |
| N-02-C09 | `bookings` and the three approved tables are kept | No new column. Kept; `rtc_settings` is added beside them by C-01, and the pin still uses no new table |
| N-02-C10 | All scenarios tested, including disable, re-enable and reschedule | Verification VER-BE-18 to 21, VER-DB-09 |

### N-03 — Booking buffer policy (Option C)

The engine's existing buffer policy applies after the extended meeting end.

| Condition | Text | Design |
|---|---|---|
| N-03-C01 | Buffer counted after the extended end | Database §6.1 |
| N-03-C02 | The booking engine is the source of truth for the buffer | The booking's own `buffer_minutes` and `config('anis_booking.buffer_minutes')`, as today |
| N-03-C03 | No separate value inside RTC | No RTC buffer setting |
| N-03-C04 | Original booking end kept | `bookings.ends_at` never written |
| N-03-C05 | Capacity by `effective_ends_at` plus the approved buffer | `busy_until` rule |
| N-03-C06 | Extension refused on conflict | `conflict` error |
| N-03-C07 | Administrative and exceptional bookings cannot bypass it | All paths use `occupancy()` (Database §6.3) |
| N-03-C08 | Availability and capacity checked atomically | Provider-row lock (Database §5) |
| N-03-C09 | The current buffer policy is not changed without separate approval | Respected |
| N-03-C10 | Durations, concurrency and boundaries tested | VER-BE-22, VER-DB-03, 04 |

**Owner instruction:** check that `occupancy()` does not count the buffer twice, and that a change to `occupancy()` alone is not taken as sufficient. Answered in Database §6.2 and §6.6.

### N-04 — Permanent LNK fallback (Option A modified)

| Condition | Text | Design |
|---|---|---|
| N-04-C01 | The switch is an authorized administrative decision, never automatic | R10, `manage-bookings` |
| N-04-C02 | RTC disconnection verified before LNK is available | Architecture §11 |
| N-04-C03 | All RTC grants revoked; no new grant for a switched booking | Channel `link` refuses R3 |
| N-04-C04 | Never both channels at once | LNK guard + resolution |
| N-04-C05 | No return to RTC for the same booking | Sticky `switched_to_link` |
| N-04-C06 | LNK implementation and its controls unchanged | Only the guard, the end-time window and the fallback gate |
| N-04-C07 | Switch, reason and actor audited | `audit_logs` |
| N-04-C08 | Booking status and session result unchanged | D-06-C09 |
| N-04-C09 | Accepted extension, capacity protection and buffer kept | Reservation kept until `effective_ends_at` (Database §6.5) |
| N-04-C10 | Original booking end kept | Respected |
| N-04-C11 | Partial failure, concurrency, reschedule and cancel tested | VER-BE-23 to 25, VER-FI-06 |
| N-04-C12 | No change to `bookings`; no new table | Respected: the fallback uses no new table. `rtc_settings` (C-01) is unrelated to the fallback and does not affect it |

### N-05 — LiveKit credentials strategy (Option A modified)

One LiveKit key pair per environment, with Laravel, LiveKit and agent secrets separated by purpose.

| Condition | Text | Design |
|---|---|---|
| N-05-C01 | One LiveKit key pair per environment | Threat T-06 |
| N-05-C02 | Different keys for development, test and production | Threat T-06 |
| N-05-C03 | `APP_KEY` independent of LiveKit keys | Threat T-06 |
| N-05-C04 | Separate deadline-signing key | `DeadlineRecord` |
| N-05-C05 | LiveKit keys only for the services that need them | LiveKit, ANIS, agent |
| N-05-C06 | LiveKit admin interfaces never exposed to the Internet | LB-01 |
| N-05-C07 | No raw secret in Git, the database or logs | D-06-C05 |
| N-05-C08 | No admin key sent to the browser | Contracts §3.2: connect-only participant token |
| N-05-C09 | Secret files protected by OS permissions | Infrastructure §7 |
| N-05-C10 | Rotation and leak-response plan | Threat §6 |
| N-05-C11 | Participant tokens, permissions and lifetimes verified | VER-UN-04, VER-BE-26 |
| N-05-C12 | Earlier security risks not closed without independent verification | Respected |
| N-05-C13 | Relation between D-10-C03 and RTC-DEC-17 clarified | §2B below |
| N-05-C14 | No security broker or new dependency without separate approval | Respected |

### N-06 — Infrastructure and TURN/TLS strategy (Option A modified v2)

| Condition | Text |
|---|---|
| N-06-C01 | Dedicated association server in Saudi Arabia |
| N-06-C02 | Start with one fixed public IPv4 |
| N-06-C03 | The provider must be able to add a second IP |
| N-06-C04 | HTTPS/WSS on 443 |
| N-06-C05 | TURN/TLS on 5349 initially |
| N-06-C06 | Sub-domains and trusted TLS certificates per D-04 |
| N-06-C07 | DNS only for RTC and TURN |
| N-06-C08 | No administration interface or database exposed |
| N-06-C09 | Real connection test between beneficiary and provider **inside Saudi Arabia** over independent networks |
| N-06-C10 | TURN test with UDP blocked, verifying relay use, focusing on Saudi networks |
| N-06-C11 | Reconnection test on network loss |
| N-06-C12 | No extra IP or server without results that justify it and owner approval |
| N-06-C13 | No purchase, DNS or firewall change during RTC-05 |
| N-06-C14 | Network and security launch blockers kept until operational verification |
| N-06-C15 | Ports, connection requirements and a migration plan to TURN/TLS on 443 documented |
| N-06-C16 | Access by the development team from Palestine tested separately (development, maintenance, demo) |
| N-06-C17 | Technical access from outside Saudi Arabia restricted by permissions, privacy and security requirements |
| N-06-C18 | All documents and test plans updated to drop the assumption that beneficiaries are in Palestine |

**Instruction:** TURN/TLS on 443 with one IP is not to be treated as impossible. Answered in [ANIS-RTC-005 §9](ANIS-RTC-005.md).

**Design:** [Infrastructure](ANIS-RTC-005-INFRASTRUCTURE.md) §5 and §6; [Verification](ANIS-RTC-005-VERIFICATION.md) §3.7.

### N-07 — Central documentation registration (Option A)

| Condition | Text | RTC-05 status |
|---|---|---|
| N-07-C01 | Formal registration only after the owner accepts the stage | **Prepared, not applied:** proposed entries in the [completion report](RTC-05-COMPLETION-REPORT.md) appendix. **Applied 2026-12-10** after the final acceptance: DR-29 (§4A) |
| N-07-C02 | D-01 to D-14 and N-01 to N-07 included | Proposal includes them |
| N-07-C03 | Earlier decision history kept | Respected |
| N-07-C04 | DOC-POL-08 respected | Generated documents changed only through the generator |
| N-07-C05 | Versions, statuses and references updated | At registration. **Done 2026-12-10** (§4A) |
| N-07-C06 | Links, indexes and traceability checked | Done for this revision (report §5) |
| N-07-C07 | Architecture approval does not close any launch blocker | Respected |
| N-07-C08 | FAIL, PARTIAL and open risks kept | Respected |
| N-07-C09 | No commit, push or merge without separate approval | Respected |
| N-07-C10 | RTC-06 does not start before RTC-05 acceptance and an implementation authorization | Respected |

## 2B. Clarifications recorded with N-01 to N-07

### Geographic scope (owner clarification, 2026-12-10)
- The association, the platform administration, all beneficiaries, all providers and all services are **inside Saudi Arabia**.
- Hosting, the database, RTC and TURN are inside Saudi Arabia.
- The PalGoals development team works **from Palestine**.

**Consequences:**
1. The primary operating scenario is **Saudi Arabia ↔ Saudi Arabia**.
2. Palestine ↔ Saudi Arabia covers development, technical support and authorized demos only.
3. Connection-quality tests focus on the target Saudi networks.
4. Developer tests from Palestine are a separate track and never replace tests with users inside Saudi Arabia.
5. Developers are not assumed to be authorized to access real beneficiary data.
6. Legal requirements on technical access from outside Saudi Arabia, data transfer and processing are kept.
7. D-03 and the pending legal and administrative approvals are kept.
8. No real data in development or the current demo.
9. Parties and servers being in Saudi Arabia does **not** prove that every network and data path stays inside it. Carrier routing, CDN, DNS, certificate authorities, operating-system updates and remote support can cross borders.

**What was corrected:**
- Earlier statements that assumed beneficiaries or session participants in Palestine were corrected in each document. The Readiness Review carries a correction note; its original text is kept as history.
- Owner decision texts (e.g. D-11) are kept verbatim, with a correction note.

### D-10-C03 and RTC-DEC-17 (N-05-C13)
- **RTC-DEC-17** concerns the **LiveKit API key pair**: one pair (per environment, N-05-C01).
- **D-10-C03** concerns **secrets by purpose**:
  - Laravel `APP_KEY`;
  - the LiveKit pair;
  - the agent's deadline-signing key;
  - database credentials.
- These are different secrets held in different files with different owners.
- The LiveKit pair is readable only by LiveKit, ANIS and the agent, which all need the API.
- The two decisions are therefore consistent.
- **Residual risk:** whoever holds the pair has full LiveKit API control. Recorded in Threat T-06.

## 2C. C-01 — Central setting storage (Option B modified; 2026-12-10)

Source: «ANIS — RTC-05 Targeted Final Revision — C-01 Authorization». It answers conflict C-01 of [ANIS-RTC-005 v0.2.0 §15](ANIS-RTC-005.md).

**Decision:**
- A fourth, independent and limited table for the RTC setting.
- `audit_logs` is not used as the source of operational state.
- The earlier table-count constraints are amended **for this exception only**.
- `bookings` is not changed, and no implementation starts.

**Approved decisions now: 22** (D-01 to D-14, N-01 to N-07, C-01).

| Condition | Text | Design |
|---|---|---|
| C-01-C01 | A fourth independent table for RTC settings only | `rtc_settings`, one row, one setting (Database §3.4) |
| C-01-C02 | No change to the `bookings` structure | Respected; the pin stays a generation row |
| C-01-C03 | Amend N-01-C04 and related table-count constraints for this exception only | D-06 note (§2); N-01-C04, N-02-C09 and N-04-C12 rows (§2A). Historical texts kept |
| C-01-C04 | `RTC_ENABLED` stays an independent technical switch | Not stored in the table; while it is false the table is not read (ANIS-RTC-005 §6.3) |
| C-01-C05 | Only authorized administration changes the setting | R12, active administrator, proposed gate `manage-meeting-channel` |
| C-01-C06 | Every change recorded in `audit_logs` | Action `meeting_channel_changed`, `{from, to}`, reason, actor |
| C-01-C07 | `audit_logs` is not the source of operational state | The value is read only from `rtc_settings`; history is for display (Contracts §3.7; VER-BE-30) |
| C-01-C08 | Setting change and audit row in one suitable atomic transaction | One transaction under the row's exclusive lock (Database §3.4) |
| C-01-C09 | Concurrency between a setting change and booking confirmations handled | Shared versus exclusive lock on the setting row, lock step 6a (Database §5) |
| C-01-C10 | Existing bookings not converted automatically | Resolution reads the pin, never the setting (ANIS-RTC-005 §6.3) |
| C-01-C11 | LNK is the safe default before activation; no new provisioning when the setting cannot be read, without converting pinned bookings | Initial row `link`; unreadable → `link` with alert; database error → rollback (Database §3.4) |
| C-01-C12 | No LiveKit keys or secrets in the settings table | One value column only (Database §3.4; Threat T-21) |
| C-01-C13 | No dependency and no general settings system outside the scope | No package; no key-value table |
| C-01-C14 | Concurrency, authorization, audit and rollback tested on SQLite and MariaDB during implementation | VER-BE-28 to 30, VER-DB-07, VER-DB-09 |
| C-01-C15 | No migration or code before RTC-06 is authorized | Respected: documents only |

**Tables approved after C-01:** `booking_rtc_sessions`, `rtc_join_grants`, `rtc_session_events`, `rtc_settings`. The name `rtc_settings` was proposed by the owner and checked against the existing naming (`whatsapp_settings`).

## 2D. CT-01 — Admission across host names (Option B; 2026-12-11; approved limited change)

**Source:** owner message «ANIS — CT-01 Approval & RTC-06 Group 3 Continuation» (2026-12-11). It settles the open contract item CT-01 ([Contracts §7](ANIS-RTC-005-CONTRACTS.md)), raised in RTC-06 group 2.

**Decision:** a secure one-time exchange code that results in an admission cookie for the RTC host only. This is a **limited architectural change** to Contracts §3.2 (R3 no longer sets the cookie) and adds route R13 (§3.2A). It adds no decision on tables, dependencies, DNS or names; the count of approved decisions stays 22 plus this change, recorded as **CT-01** and not renumbered. All earlier texts stay as they were.

| Condition | Text (summary) | Implementation (RTC-06 group 3) |
|---|---|---|
| CT-01-C01 | Cryptographically secure random value, ≥ 256 bits | `random_bytes(32)`, base64url, 43 characters (`RtcGrantSecrets::random`) |
| CT-01-C02 | Valid ≤ 30 s, single use | `exchange_seconds` = 30 from `issued_at`; `410 expired` after |
| CT-01-C03 | Atomic consumption | Conditional `UPDATE … WHERE admission_hash = <expected>` under the grant row lock; one row or refusal. MariaDB race test with three processes |
| CT-01-C04 | Bound to grant, generation, identity and browser session; binding verified at exchange | Keyed hash of code, nonce hash, generation id, identity and session hash; the nonce is checked at R13; the session is re-proven at R4. Limit stated in Contracts §3.2A |
| CT-01-C05 | Eligibility re-checked at exchange | Role re-derived under the lock order; generation and channel re-read |
| CT-01-C06 | Hash stored, not the value | `rtc_join_grants.admission_hash` holds the keyed exchange hash, then sha256 of the cookie |
| CT-01-C07 | POST only; not in URL or logs; no-cache | JSON body only; `Cache-Control: no-store, private`; refusals log the code name only |
| CT-01-C08 | Secure, HttpOnly, SameSite=Strict, no Domain, suitable expiry and Path | `Path=/rtc`, expiry effective end + 15 min, no `Domain` |
| CT-01-C09 | CORS for the exact ANIS origin; Origin checked; no wildcard | Exact string comparison; `Vary: Origin`; other origins get `403` without CORS headers |
| CT-01-C10 | Codes and grants revoked when eligibility or generation changes | Existing revocation in RtcProvisioner; an unconsumed code dies with its grant |
| CT-01-C11 | Four tables; no new dependency | Existing `admission_hash` and `browser_session_hash` columns; no package |
| CT-01-C12 | Tests: expiry, reuse, concurrency, origins, eligibility change | `RtcJoinFlowTest` (SQLite) and `RtcConcurrencyTest` (MariaDB) |
| CT-01-C13 | Configurable ANIS, RTC and TURN host names, same registered domain; no final names; no DNS change | `RTC_HOST_ANIS`, `RTC_HOST_RTC`, `RTC_HOST_TURN`; distinct names under one parent, otherwise `404` |
| CT-01-C14 | REPLAY-02, SPK-17 and SPK-15 stay open | Unchanged; they need the real media server |

**Approval status:** approved by the owner 2026-12-11. It does not close any verification criterion; the media path and Caddy forwarding are unverified until a real LiveKit and Caddy run.

## 3. Decisions changed from the Readiness Review recommendation

| Decision | Readiness Review recommendation | Owner decision | Effect |
|---|---|---|---|
| D-02 | Check Oracle Always Free in Jeddah first | Option D: association-owned server in Saudi Arabia; no provider adopted automatically | Oracle and the shared server are dropped; the server is now an association deliverable on the critical path |
| D-07 | Per-booking enablement by an administrator | Automatic provisioning by central setting | More backend work (eligibility-derived provisioning, cut-off for existing bookings, channel resolution); RTC-DEC-01 revised |
| D-09 | Check at request time and warn the administrator | Reserve capacity; block conflicting bookings, including exceptional ones | Change to the engine's occupancy query and extension locking (ANIS-RTC-005-DATABASE §6) |
| D-11 | Defer RTC-OUT-10 and advanced monitoring | Also defer screen sharing and the full matrix; add device selection, device check and an Internet test before the demo | Smaller frontend for the demo; Internet test is mandatory |

D-01, D-03 to D-06, D-08, D-10, D-12, D-13 and D-14 follow the recommendation, with conditions added by the owner.

| Decision | ANIS-RTC-005 v0.1.0 recommendation | Owner decision | Effect |
|---|---|---|---|
| N-01 | Option A: configuration only, no admin screen | Option C: hybrid (kill switch + admin-panel setting) | Admin screen, audit and a durable store are needed. The existing settings system does not fit (conflict **C-01**, ANIS-RTC-005 §6.2) |
| N-02 | Cut-off by `confirmed_at` against one activation time, plus existing links | Option B modified: confirmation time and existing link, with per-booking pinning and concurrency handling | A single activation time cannot survive repeated toggling, so the channel is **pinned per booking at confirmation** (ANIS-RTC-005 §6.3) |
| N-03 | Full buffer after the extended end | Option C: the engine's existing policy applies after the extended end; no RTC value | Same mechanics; the engine stays the source of truth |
| N-04 | Booking stays on LNK for life | Option A modified: plus extension and capacity kept, verified termination, audit | LNK visibility until the effective end (ANIS-RTC-005 §11) |
| N-05 | One pair, separate deadline key | Option A modified: one pair **per environment**, plus conditions | Rotation plan and residual-risk record |
| N-06 | TURN/TLS 5349 first, decide later | Option A modified v2: one IPv4, 5349, a second IP must be possible, Saudi network tests, Palestine developer track | Test plan refocused on Saudi networks |
| N-07 | Register after acceptance | Option A | Entries prepared, not applied (v0.2.1). **Applied 2026-12-10** (DR-29) |
| C-01 (v0.2.0 §15) | Option A: latest `audit_logs` row as the value | Option B modified: fourth table `rtc_settings`; `audit_logs` records only | One more small migration and model; no audit-log-as-state risk; lock on the setting row instead of an `operation_locks` row |

## 4. Owner approvals versus external approvals

| Item | Owner | Association | Legal or privacy |
|---|---|---|---|
| D-01 to D-14 | Approved 2026-12-10 | — | — |
| ANIS-CR-004 (scope expansion) | Proposed | **Pending** | — |
| AQ-RTC-01 to 13 (including AQ-RTC-02, now automatic provisioning) | — | **Pending** | — |
| Server provision and funding (D-02) | Decided in principle | **Pending** | — |
| External demo with synthetic data (D-03) | Planning allowed | **Pending** | **Pending** (cross-border processing) |
| LQ-RTC-01 to 07 | — | — | **Pending** |
| Final sub-domain names (D-04) | Pending separate approval | Pending (association domains) | — |
| RTC activation (`RTC_ENABLED=true`) | Not approved | Pending | Pending |
| N-01 to N-07 | Approved 2026-12-10 | — | — |
| C-01 | Approved 2026-12-10 | — | — |
| Second public IP (N-06-C12) | Only after test results justify it | Provider capability required (N-06-C03) | — |
| Technical access from outside Saudi Arabia (development team in Palestine; N-06-C17) | Restricted by design | **Pending** | **Pending** (part of the cross-border review) |
| Formal registration in DOCUMENT-REGISTER (N-07) | After RTC-05 acceptance. **Done 2026-12-10** (DR-29) | — | — |
| RTC-05 final acceptance (architecture and design) | **Accepted 2026-12-10** (§4A) | — | — |
| Local commit of RTC-05 documents | Pending separate approval | — | — |
| RTC-06 start | Not authorized at RTC-05 acceptance; authorized later by the owner | — | — |
| RTC-06 final acceptance (backend) | **Accepted 2026-12-11 with documented limitations** (§4B) | — | — |
| Amendment V04-A1 to RTC05-V04 | **Approved 2026-12-11** (§4B) | — | — |
| RTC-07 start | Not authorized: after review of the RTC-06 closure report and approval of the F1 plan | — | — |

## 4A. Final acceptance of RTC-05 (owner, 2026-12-10)
**Source:** owner message «ANIS — RTC-05 Official Documentation Registration Authorization» (2026-12-10).

**Status: RTC-05 — Completed — Owner Accepted (Architecture & Design).**

The acceptance covers:
- the core decisions D-01 to D-14, the additional decisions N-01 to N-07 and the corrective decision C-01 (22 decisions);
- the four approved tables: `booking_rtc_sessions`, `rtc_join_grants`, `rtc_session_events`, `rtc_settings`;
- observations O-04 and O-05 ([completion report](RTC-05-COMPLETION-REPORT.md), Part One);
- verification conditions RTC05-V01 to V04 ([verification plan](ANIS-RTC-005-VERIFICATION.md) §4A), as future requirements for RTC-06 acceptance, not results;
- the estimate of 33–48 person-days, as a non-binding planning reference.

**It does not mean:** security, operational or production readiness; association approval of ANIS-CR-004; legal review; RTC activation; authorization to start RTC-06 or RTC-07; a commit. LB-01 to LB-10, F-01 to F-03, REPLAY-02 (FAIL), SPK-17 (FAIL), SPK-15 (PARTIAL), the incomplete dependency and security reviews, Linux and Internet operational verification, and the independent LNK requirements all stay open.

**Registration (N-07):** applied the same day as DR-29 in [DOCUMENT-REGISTER](../../00-governance/DOCUMENT-REGISTER.md), with the pointer note in [DECISION-LOG §10.17](../../00-governance/DECISION-LOG.md). The acceptance adds no decision ID; the count stays 22.

## 4B. Final acceptance of RTC-06 (owner, 2026-12-11)
**Status: RTC-06 — Completed — Accepted with Documented Limitations** (backend only).

Accepted results ([verification plan](ANIS-RTC-005-VERIFICATION.md) §4F):
- RTC05-V01 and V03 (accepted at group 5); RTC05-V02 **PASS**.
- RTC05-V04 **closed under amendment V04-A1**:
  - C03 **PARTIAL — Accepted Limitation**: the check runs before any drop, and the rollback as a whole is not atomic. Option B approved, Option A (`RENAME TABLE`) rejected. Conditions for a safe rollback, recovery per failure point and the limits of the evidence are recorded in §4F.
  - C07 to C09 **N/A for this release**.
  - C11 **PASS** on SQLite and MariaDB.
  - C12 met under V04-A1.
- RTC06-FA-01 (fixed, with its regression test), VER-DB-01 and VER-DB-11.
- The full MariaDB run on the final tree: 2053 tests, 2041 passed, 12 skipped (documented), 0 failed.
- IT-01 to IT-05 against real local LiveKit on the final tree (5 passed), within the limits of §4E.

**Amendment V04-A1 (approved 2026-12-11).** The original texts of C07 to C09 and C12 are kept unchanged in §4F.
- There is no exceptional rollback in this release, and the guard cannot be bypassed.
- C07 to C09 are not applicable to this release.
- C07 to C09 stay mandatory for any future exceptional rollback path, which needs its own decision and prior approval.
- C12 is evaluated over C01 to C06, C10 and C11, with C03 as an accepted limitation.

**Still open:**
- **Mandatory for RTC-07 F1 acceptance:** CT-01-C04 (binding to the original browser session) and media withheld before R4 from a real client.
- **Unchanged:** every other launch and production requirement: LB-01 to LB-10, VER-LNX, VER-NET, VER-FI, VER-BR and VER-FE, the load test, security acceptance (RTC-10), REPLAY-02 and SPK-17 (FAIL), and SPK-15 (PARTIAL), plus association and legal approvals.

**It does not mean:** operational, security or production acceptance, or RTC activation (`RTC_ENABLED` stays false). It does not authorize starting RTC-07.

## 4C. RTC-07 F1 authorization (owner, 2026-12-11)
**Source:** owner messages of 2026-12-11 reviewing [RTC-07-F1-PLAN.md](RTC-07-F1-PLAN.md) v0.2.0, the Q2 and Q3 clarification, and the final authorization. **Status: RTC-07 F1 authorized for execution** within the plan's scope. Not authorized: F2 or any later stage, merging into `main`, a commit or push before the owner reviews the F1 report.

| Item | Decision |
|---|---|
| Q1 | `livekit-client` **2.26.2 exactly**, after a compatibility and security check (D-05) |
| Q2 | **Option A: amendment CT-01-C04-A1** (below). The original texts of CT-01-C04 (§2D) and of the closure criterion ([Verification](ANIS-RTC-005-VERIFICATION.md) §4F) are kept unchanged |
| Q3 | The pre-R4 proof uses an independent test tool outside the repository. CSP is not relaxed for it; no test code enters the production build; if the tool cannot be used, work stops and the alternative is presented before use |
| Q4 | `RTC_ENABLED=true` only in the environment of the local test server process; no change to `.env` or production settings |
| Q5 | A dedicated meeting layout, with the existing visual identity, RTL and responsive design |
| Q6 | Node's built-in test runner; no new test framework |
| Q7 | A second browser with its own session and a dedicated test profile; personal browser sessions are not touched |
| Q8 | The in-call device switch moves to F2; the remaining part of VER-FE-02 stays open and is not recorded as a full PASS before it is met |

**Amendment CT-01-C04-A1 (approved 2026-12-11).**
> The binding is proven in two steps: the nonce at R13 and the ANIS browser session at R4. A browser test (VER-BR, run in F1 and repeated in F6) shows that:
> (a) a code already consumed, or presented with a wrong nonce, is refused at R13 with no cookie;
> (b) a different browser session holding the same code and nonce never receives media permission: R4 refuses it, its connection is removed by the sweep within the connect window, and R7 refuses its reconnection;
> (c) the original session is admitted and receives media, after a new join if its code was consumed first.
> Obtaining the nonce requires code inside the page (Contracts §3.2A Limit), covered by the page's CSP and output escaping.

Conditions set by the owner:
- CSP is **not** an absolute guarantee against XSS, and XSS is **not** the only possible path for leaking credentials (for example a compromised device, an extension, or a debugging tool on the user's machine).
- CT-01-C04-A1 is **not** recorded as PASS before (a), (b) and (c) are all proven in practice.
- Removal of the different session follows the grant's conditions (the activation grace and the connect window, RTC07-DEF-01 below).

**RTC07-DEF-01: activation grace from the connection time not implemented (defect; fix approved inside F1).**
- **Requirement:** [ANIS-RTC-005](ANIS-RTC-005.md) §8.3 item 4: a connection that does not activate within 5 s is removed by the sweep (PoC `JoinGate::ACTIVATION_GRACE_SECONDS`, counted from the participant's `joined_at`).
- **Deviation:** `RtcEnforcer::verdict` used only the grant's connect window (`connect_by`, about 60 s from R3, [Database](ANIS-RTC-005-DATABASE.md) §3.2) and had no grace from `joined_at`. Consequences: an unauthorized connection could stay, without media, up to about 60 s; and a legitimate full reconnection of an activated grant (new participant id) was judged `replayed_join` at once, so it could be removed before its new R4.
- **Fix scope:** `RtcEnforcer` only, with targeted tests. `connect_by` keeps its original scope (validity of the grant for R13, R7 and R4). No contract, table or architecture change; a need for one stops the work for a decision.
- **Not a full reopening of RTC-06.** Its acceptance stays as recorded in §4B.

**SH-01: join reference visible to the other participant (deferred security hardening, open).**
- **Finding:** the connect token sets the participant metadata `{"j": join_id}`. The media server sends every participant's metadata to everyone in the room, so the other participant (and any connection admitted by R7 before R4) sees it. Only ANIS needs it (R4 and the sweep).
- **Impact:** low. The join id alone opens nothing: R4 requires the grant's account and browser session, R13 requires the code and the nonce. It is still an unnecessary disclosure.
- **Proposed fix (not implemented):** carry a keyed hash of the join id in the metadata instead of the raw value, in the token builder, R7, R4 and the sweep.
- **Status:** **open**. Deferring it does not close the risk.

## 4D. RTC-07 F1 report review (owner, 2026-12-11)

The owner accepted the passing F1 browser results (evidence `F:\ANIS-TEST-EVIDENCE\RTC-07\F1`) and did **not** accept closing F1 until the items below are resolved. No acceptance criterion is changed to fit the current implementation.

**RTC07-F1-OBS-01: media before R4 after a full reconnection (open; solution study requested, no code yet).**
- **Finding (S5, S4):** after R4, the media server refreshes the client's token with the updated permissions. On a full reconnection (new participant id) the client joins with that refreshed token, so the new connection has publish and subscribe permission, and republishes its tracks, before any new R4. It keeps them until its R4 or its removal at the end of the activation grace (about 5 s). Data publishing stays off. A resume (same participant id) is not affected.
- **Owner decision:** a media window of 5 s, or of 1 s, before R4 is **not accepted**. A limited solution must withhold media on a full reconnection until R4 succeeds, distinguish resume from full reconnection, and keep host separation, the binding to the original browser session, replay protection, the activation grace, legitimate reconnection and the data ban. The solution, its scope and its cost are presented before any code change for this item.
- The `RtcEnforcer::verdict` note that the grace "grants nothing" does not hold for this case. It is corrected with the solution.

**CT-01-C04-A1 (b): R7 inside the connect window (option B approved in principle).**
- **Finding (S3):** a different browser session holding a leaked code and nonce never received media, and the sweep removed it within the grace. But R7 admitted its reconnection while the grant was unrevoked and inside `connect_by`, and refused it (`revoked`) only after the original session's new R3.
- **Owner decision:** option B in principle: revoke the grant when the sweep removes its connection as `not_activated`, so that R7 refuses its reuse. Its effect on activated grants, other legitimate sessions and races is analysed first, and a wider contract change is presented before implementation. (b) stays **not PASS** until proven.

**SEC-INC-F1-01: test secret shown in the session output (local security incident, contained).**
- **What:** while building the F1 evidence archive, the agent printed in its own session output the API secret of the local F1 LiveKit test instance.
- **Cause:** the redaction script deduplicated secret values by length (`Sort-Object Length -Unique`), so one of two values of equal length was dropped from the redaction list. The archive scan caught it, and the agent printed the check's output, which contained the value.
- **Scope:** a test-only key generated for F1, used only by a loopback LiveKit instance that was already stopped. No production, shared or ANIS `.env` secret. The value is not repeated anywhere.
- **Corrective actions:** script fixed (deduplication by value); archive rebuilt and rescanned: zero secret values. Test keys retired: their files deleted, never reused; new F1 runs generate new keys. Checked without printing the value: absent from the Git working tree, untracked files, history (no commit since the key was created) and stash; absent from `F:\ANIS-TEST-EVIDENCE` and from the session's scratch files. The only remaining copy is the agent session transcript.
- **Status:** **contained**.

**RTC07-F1-OBS-02: the beneficiary's video not shown to the guide after a reconnection (open).** Seen once in four runs, with the guide's window hidden. Not reproduced, cause not established; it stays open until its cause is known.

**Implementation authorized (owner, 2026-12-11, inside RTC-07 F1):**
- **OBS-01:** contract amendment R7-A1 ([Contracts](ANIS-RTC-005-CONTRACTS.md) §3.5): R7 issues a connect-only substitute token after all its checks, and Caddy replaces the client's token with it before the media server. Fail closed; a client-sent `X-Anis-Rtc-Token` is removed; no token in final headers, logs or evidence; host separation and LB-01 kept. The effect on resume is verified in practice. If resume needs more, it must not rest on the client's `reconnect`, `sid` or `join_request` alone. A substantial change to R4, or passing a token that carries media permissions, stops the work for a decision.
- **CT-01-C04-A1 (b):** option B. The grant is revoked conditionally, before the removal, when the sweep removes its connection as `not_activated`. No revocation for an activated grant, for `replayed_join`, for a grant activated concurrently with the sweep, or for a new grant or legitimate participant holding the same identity. One `grant_revoked` event. R7 refuses the revoked grant, and the legitimate user can join again. A limited page change shows an R4 `not_found` after a lost connection as a lost connection, with joining again possible.
- A new temporary Caddy local root in `CurrentUser\Root` only, with new test keys; removed after the tests.

**Rerun evidence (2026-12-11; `F:\ANIS-TEST-EVIDENCE\RTC-07\F1\R7-A1-rerun`; proposed for closure, not accepted):**

| Item | Result | Evidence |
|---|---|---|
| OBS-01 | Full reconnection without R4: no publish, subscribe or data permission and no track on the media server until removed (`replayed_join`); legitimate full reconnection: none until its R4, then media | S5; S4 runs 2 to 4; V0 second scenario |
| Resume | Same participant id keeps its permissions and tracks; no event, no removal. No resume handling added | V0 |
| Fail closed | Refusals carry no token; Caddy answers 401 when R7's 200 has none; a client-sent `X-Anis-Rtc-Token` is dropped; no token reaches the client | PHP tests; local Caddy test (`failclosed`) |
| CT-01-C04-A1 (b) | Grant revoked `not_activated` (one event), reconnection refused by R7 `revoked`, legitimate rejoin with media | S3 (b); S2; PHP tests |
| OBS-02 | Not reproduced in three S4 runs (hidden guide window still showed 320 px); stays open, no change made | S4 |

Targeted PHP tests passed on SQLite and MariaDB (join flow 22, enforcer 19, fallback 9). S4 run 1 failed at call setup before the outage, without diagnostics. A wrongly passed argument started the full MariaDB suite once; it was stopped within minutes, with no other effect. Passing F1 evidence is kept and not repeated without a reason.

## 4E. RTC-07 F1 closure (owner, 2026-12-11)

**Status: Completed — Accepted with Documented Open Items.** The texts of §4C and §4D are kept as written.

**Closed by the owner on the recorded evidence:**

| Item | Evidence |
|---|---|
| RTC07-F1-OBS-01 | Rerun: S5, S4 runs 2 to 4, V0 (`F:\ANIS-TEST-EVIDENCE\RTC-07\F1\R7-A1-rerun`) |
| CT-01-C04-A1, all of (a), (b), (c) | (a), (c): first run S3a, S3 (`F:\ANIS-TEST-EVIDENCE\RTC-07\F1`); (b): rerun S3 (b), S2 |
| RTC07-DEF-01 | First run S2, S4, S5; rerun S4, S5; `RtcEnforcerTest` |
| R7-A1 implementation and verification | `RtcAdmission`, `AdmissionController`, `RtcJoinFlowTest`; rerun `failclosed`, V0, S5 |

**SEC-INC-F1-01:** accepted as a contained local security incident. Its record and corrective actions (§4D) are kept.

**S4 result as it happened:** 3 of 4 runs PASS. Run 1 failed and is recorded as failed (RTC07-F1-OPEN-02); it is not counted as a pass.

**Open items (not closed):**

| ID | Description | Evidence | Phase | Closed when |
|---|---|---|---|---|
| RTC07-F1-OBS-02 | The beneficiary's video not shown to the guide after a reconnection | Seen once in the first run's S4 (guide window hidden); not reproduced in rerun S4 runs 2 to 4 (hidden window showed 320 px) | RTC-07 F2 | Cause established and either fixed or shown not to be a defect, in repeated real-browser runs with visible and hidden windows |
| RTC07-F1-OPEN-02 | S4 run 1 of the rerun failed at call setup, before the outage: the guide's page did not show the remote video within 30 s; no diagnostics kept | Rerun S4 run 1 (error line only; its record was overwritten by run 2) | RTC-07 F2 | Repeated call-setup runs with diagnostics recorded; any cause found is fixed and verified |
| RTC07-F1-OPEN-03 | Page race: an R4 `not_found` that lands between the sweep's revocation and the removal shows the end view instead of "connection lost" | Analysis of `room.js` and `RtcEnforcer::sweep`; not observed | RTC-07 F5 (VER-FE-05) | The page shows "lost" with joining again in that case, proven by a test |
| SH-01 | `join_id` visible in the participant metadata | §4C | RTC-10, before launch | Hardening decided and verified in the security acceptance |
| RTC07-F1-OPEN-05 | The R7-A1 Caddy configuration ([Contracts](ANIS-RTC-005-CONTRACTS.md) §3.5) applied on Linux, and LB-01 verified | F1 verified it locally only | Linux track (L1 to L3) | **Mandatory security condition for launch:** configuration applied as written and verified with fail-closed and substitution tests; LB-01 PASS |

**Procedural incident, unintended full MariaDB suite (2026-12-11):** `run-tests.ps1` takes `-Variant` as its first positional parameter, so a test path given without `-Variant` was bound to it and phpunit ran with no path: the full suite started on the isolated MariaDB. The agent stopped it within minutes; only the isolated test database was involved. **Prevention:** always call `run-tests.ps1 -Variant ok <path>`, and check the running phpunit command line before waiting for results.

## 4F. RTC-07 F2 authorization (owner, 2026-12-12)

The owner approved the [F2 plan](RTC-07-F2-PLAN.md) (0.2.0, §5A) and authorized implementation. Base: `d9a6bfb`; F1 is closed and is not reopened without a new engineering reason.

| # | Decision |
|---|---|
| F2-D1 | Local test environment again: a temporary Caddy root in `CurrentUser\Root` only, new test keys, all earlier controls |
| F2-D2 | Speaker picker by feature detection of `setSinkId`, not by browser name; an explanation for the user when it is not supported |
| F2-D3 | Option B: Firefox deferred to F6; no browser installed or downloaded now; its verification stays open |
| F2-D4 | Manual check with the two real cameras; no picture, video or audio is captured or kept; the owner is asked to take part only when actually needed |
| F2-D5 | OBS-02 and OPEN-02 are fixed in F2 only if their cause is proven |
| F2-D6 | Desktop in F2; mobile in F6; disconnection and OPEN-03 in F5 |

**Diagnostics for OBS-02 and OPEN-02:** start with 3 call-setup runs, 2 reconnection runs with the window visible, and 2 with it hidden. Each run's evidence is kept separately, and a failed run's evidence is never overwritten. Not reproducing the defect is not a PASS.

**Not changed without a separate approval:** PHP backend, contracts, CSP, Permissions-Policy, R7-A1. No commit or push before the final F2 report is approved.

## 4G. RTC-07 F2 results and the risk-based verification decision (owner, 2026-12-12)

**Owner decision ANIS-DEV-DEC-011 (risk-based verification)** is now the project's verification method ([DECISION-LOG](../../00-governance/DECISION-LOG.md) §10.18). Applied to F2, the owner:
- accepted the automated test results and the Chrome and Edge results;
- moved the manual check with real cameras (F2-D4) to F6, with the real-device criterion kept open;
- kept Firefox in F6 and OPEN-02 open;
- ordered no further tests, then cleanup, archiving and the F2 acceptance report.

**Tests run (F2 only; nothing from F1 or RTC-06 re-run, no full suite):**

| Level | Result |
|---|---|
| JS: `rtc-devices`, `rtc-room-options` (new), and the existing JS files | 43/43 |
| `RtcMeetingPageTest` on SQLite, then MariaDB (`-Variant ok`, command line checked) | 6/6 and 6/6 |
| Production build, Pint | pass |
| Browser checks F2-B1..B5, Chrome 158 (run 5) and Edge 156 (run 2), synthetic devices | 21/21 each |

**Acceptance criteria (F2 plan §6):**

| Criterion | Status | Evidence |
|---|---|---|
| VER-FE-01: preview on the chosen device, level meter, device change restarts the preview, permission help by browser, camera refused → audio only | Met on Chrome and Edge | B1.2 to B1.5, B2.1, B2.2 |
| VER-FE-01: "audio only" mode neither requests nor publishes the camera | Met by code review (the check asks for no video in audio mode; the camera source is outside the R4 grant, server-enforced since RTC-06/F1); no F2 browser run | review |
| VER-FE-01 on Firefox | **Deferred to F6 (F2-D3), open** | — |
| VER-FE-02 remainder: input switch in the call, local `deviceId` follows, track stays published on the server, the other side keeps receiving; speaker `sinkId` | Met on Chrome and Edge | B3.1 (106–107 new frames at the guide), B3.2, B4.1 |
| Mute and camera-off kept across a switch; failed switch keeps the meeting | Met | B4.2 (server: muted), B4.3, B3.3 |
| Saved choice: ids only | Met | B1.6, unit tests |
| Saved choice survives a reload; a missing saved device falls back to the default | Met by unit tests and code review; no dedicated browser reload step | `rtc-devices` tests |
| A device unplugged in the call falls back to the default | Code review only; **real-device check deferred to F6, open** | — |
| Speaker picker by feature detection, explained when unsupported (F2-D2) | Met (support simulated by removing `setSinkId`) | B1.2, B4.4 |
| Security: no media before R4; preview never sent; CSP, Permissions-Policy and R7-A1 unchanged; no data messages | Met | B5.1 (0 tracks before R4's answer, 0 preview tracks sent), page test, no PHP or Caddy change, review |
| Real cameras (Integrated Camera, Camo), F2-D4 | **Deferred to F6, open** | — |

**RTC07-F1-OBS-02: cause established, not a defect in ANIS code.**
- The client library's adaptive stream pauses incoming video while the viewer's window is hidden (minimized or covered).
- A hidden page received about 2 frames, then nothing.
- A picture "shown" while hidden was the last frozen frame. If the track arrived while hidden with at most one decoded frame, the element stayed black.
- Showing the window resumed the stream: 3 → 71 → 106 frames and the picture back at 640 px (`f2-reconnect-hiddenpatient-t50`; also `hidden-1`, 3 → 223 frames).
- **H1 is refuted for the tested reconnections:** in every run the server removed the old track (about 24 s after the cut) before the new one arrived.
- **H3 is refuted:** attaching always happened.
- **Match to the original incident:**
  - Same condition (the viewer's window hidden after the other side reconnected) and same symptom.
  - The original run kept no diagnostics, so it cannot be proven to be the same event. The match rests on condition and symptom only.
- **Closure criterion (§4E: cause established and fixed or shown not to be a defect, in repeated runs with visible and hidden windows) is met. Proposed for closure, for the owner's decision.**

**RTC07-F1-OPEN-02: open (owner).**
- 14 call setups in the diagnostic runs succeeded, including 3 with the beneficiary joining first.
- Three setup failures in the device-check tool (Chrome runs 1 and 3, Edge run 1) are **a test artifact, not OPEN-02.**
  - Chrome's second synthetic camera (`device-count`) produces frames that WebRTC does not encode: 0 frames in 4 loopback runs, against 66 to 158 for the others.
  - The media server logged `publish time out` for exactly those three video tracks.
  - The tool was then fixed (3 cameras, only encodable ones chosen, fresh profile per run). The failed runs' evidence is kept.
- The F1 occurrence used a single synthetic camera, so this does not explain it. Its cause is unknown.
- Both tools now record full state on a setup failure.
- **Target phase to be confirmed by the owner (proposed F6).**

**New observation RTC07-F2-OBS-01 (open, F6):**
- A camera whose frames cannot be encoded (seen with a synthetic camera; a real IR or depth camera may behave the same) publishes no video.
- The client shows the camera as on, and the user is not told.
- No change made. It is to be verified with real devices in F6.

**Other test-environment notes:** windows covered by other desktop windows were reported hidden by the browser. The device checks used `--disable-features=CalculateNativeWinOcclusion` in the test profiles, because their subject is devices, not visibility. The visibility state is recorded per check.

**Cleanup (2026-12-12):**
- Stopped this session's processes: ANIS 8098, the enforcer, LiveKit 7980, Caddy 9443, test browsers and MariaDB. Data was kept.
- Test root SHA1 `90E5B9FF…3855` removed from `CurrentUser\Root` and verified absent. It was never in LocalMachine.
- Deleted: test keys, LiveKit configuration with keys, Caddy CA and data, session cookies, browser profiles and run logs.
- Evidence: `F:\ANIS-TEST-EVIDENCE\RTC-07\F2`, 60 files with `MANIFEST.sha256`; 9 secret values checked, 0 hits.

**Proposed status: Completed — Accepted with Deferred Verification Items**, pending the owner's approval of the report. No commit or push before that.

| Deferred or open item | Phase |
|---|---|
| Firefox, VER-FE-01 and VER-FE-02 | F6 |
| Real cameras, real device removal (F2-D4) | F6 |
| RTC07-F2-OBS-01 (non-encodable camera) | F6 |
| RTC07-F1-OPEN-02 | to be confirmed (proposed F6) |
| RTC07-F1-OBS-02 | proposed for closure (owner) |
| Mobile | F6 (F2-D6) |
| Disconnection, OPEN-03 | F5 (F2-D6) |
## 4H. RTC-07 F2 owner acceptance (2026-12-12)

**F2: Completed — Accepted with Deferred Verification Items** (owner, 2026-12-12). The owner also accepted the recording of ANIS-DEV-DEC-011 in DECISION-LOG §10.18, `CLAUDE.md` and the project memory. The §4G results, evidence and criteria stand as recorded, unchanged.

**How each criterion is proven** (from §4G):
- **In the browser (Chrome and Edge):**
  - device check; permission help and camera-refused audio-only;
  - in-call input switch with the server read and the other side receiving; speaker `sinkId`;
  - mute and camera-off kept; failed switch; ids-only storage;
  - speaker picker by feature detection; no media before R4.
- **By code review and automated tests only:**
  - "audio only" mode does not request the camera (its publication is also outside the R4 grant, server-enforced);
  - the saved choice after a reload, and the fallback when a saved device is missing;
  - the in-call fallback when a device is unplugged (code review only).
- **Deferred, not PASS:**
  - Firefox; real cameras (F2-D4); real device removal; mobile;
  - RTC07-F2-OBS-01.

**Final decisions:**

| Item | Decision |
|---|---|
| RTC07-F1-OBS-02 | **Closed — Expected Library Behavior.** The client library's adaptive stream pausing incoming video while the viewer's window is hidden is proven in practice (§4G). The match with the original F1 incident is likely, not conclusively proven (that run kept no diagnostics). **Reopen** if video disappears while the window is visible, or does not return when the window is shown |
| RTC07-F1-OPEN-02 | **Moved to F6, open,** with its evidence (§4G) and its closure criterion (§4E: repeated call-setup runs with diagnostics recorded; any cause found is fixed and verified) |
| RTC07-F2-OBS-01 | F6, open |
| Real cameras (F2-D4), real device removal, Firefox, mobile | F6, open; no PASS recorded for them |
| RTC07-F1-OPEN-03 | F5 |

This supersedes the "phase" and "proposed" entries for these items in §4E and §4G; their original text is kept as history. Commit and push of the F2 changes and ANIS-DEV-DEC-011 to `feature/rtc-integration` only are authorized. No merge into main, no pull request, no further tests, and no start of F3 or F4 without a separate authorization. `RTC_ENABLED` stays off by default.
## 4I. RTC-07 F3: limited contract amendment for RTC07-F3-OBS-01 (owner, 2026-12-12)

**Finding (code review):**
- R5 commits the claimed extension (`pending`: new `effective_ends_at`, `extended_seconds`) before the deadline record is written and confirmed. The media server's metadata event therefore reaches the pages before the confirmation.
- R2 did not report `extension_state`, so a pending extension looked the same as a confirmed one.
- The effect is on display only: the meeting end is decided by the server (enforcer on the database's effective end, signed deadline record).

**Owner decision:** a limited fix inside F3, approved with these controls:
- Only a confirmed extension moves the countdown or shows the beneficiary's notice.
- While pending, the last confirmed end stays; a first join during pending uses the original end.
- Reverted shows the earlier end, with no notice.
- R2 is read once a second while pending, at most 15 s per cycle, one read and one cycle at a time.
- A timeout decides nothing; a late answer never replaces a newer state; timers are released on leave and on end.

**Amendment:** [CONTRACTS](ANIS-RTC-005-CONTRACTS.md) 0.4.1, R2 `meeting.extension_state` (`null`, `pending`, `confirmed`, `reverted`).
- Additive; no other contract change.
- R5, its transactions, locks and capacity hold are unchanged.
- Backend change: one field in `RtcMeetingState`.

The integrated check of the extension stays in F6, not PASS.
## 4J. RTC-07 F3 owner acceptance (2026-12-12)

**F3: Completed — Accepted with Deferred Verification Items** (owner, 2026-12-12). The results stand as recorded in the [F3 plan](RTC-07-F3-PLAN.md) §11, unchanged.

**Accepted:**
- RTC07-F3-OBS-01 closed by the fix (§4I).
- The limited R2 amendment, [CONTRACTS](ANIS-RTC-005-CONTRACTS.md) 0.4.1 (`meeting.extension_state`).
- Criteria A1, A2, A4, A5 and A7, proven by code review and automated tests.

**Deferred, not PASS:** the integrated check of A3 (countdown after an extension and after reconnection) and A6 (the beneficiary's notice), from two real parties. It goes to F6 (F3-D1).

**Kept open from earlier phases:**
- F6: RTC07-F1-OPEN-02, RTC07-F2-OBS-01, real cameras and real device removal (F2-D4), Firefox, mobile.
- F5: RTC07-F1-OPEN-03.
- Outside RTC-07: SH-01 (RTC-10); OPEN-05, the R7-A1 Caddy configuration and LB-01 on Linux (launch conditions).

**Authorized:** commit and push of F3 and the R2 amendment to `feature/rtc-integration` only. No merge into main, no pull request, no start of F4 without a separate authorization. `RTC_ENABLED` stays off by default.

## 4K. RTC-07 F4 authorization and the batch channel resolution (owner, 2026-12-12)

**Plan approved:** the [F4 plan](RTC-07-F4-PLAN.md) 0.1.0 with its three decisions, and implementation authorized from `ad29a89`:
- **Q1-A:** the controllers pass the channel resolved by `RtcChannel` to the views; it is read only.
- **Q2-A:** the meeting-setting card goes on the existing readiness page.
- **Q3-A:** the card state is computed when the page renders, with no timer.

**Controls set by the owner:**
- Use the existing resolver; no channel logic in Blade.
- No N+1 queries in the lists.
- The LNK behaviour is unchanged.
- Permissions and privacy are kept; hiding an element is not a security control.
- No secret or token reaches HTML or JavaScript.
- Sensitive actions keep their confirmation, and a request is never sent twice.
- Visual identity, RTL and responsive layout are kept.
- No periodic refresh of the cards and no new dependencies.

**Not allowed:**
- No change to R9 to R12, the LNK guard, contracts, routes, transactions, CSP, Permissions-Policy or R7-A1.

**Obstacle and decision (RTC07-F4-OBS-01):**
- **Obstacle:** `RtcChannel::resolve()` ran two queries per booking, even with the relations loaded. The two controls "do not modify the resolver" and "no N+1" could not both hold in the dashboard lists (up to 50 and 100 rows).
- **Owner decision, 2026-12-12:** a batch method in the resolver. `resolveLoaded()` applies the same rules to the loaded relations (`latestRtcSession`, plus `meetingLink` or `withExists('meetingLink')`). `resolve()` now loads the data, then calls the same private rule function. The rules stay in one place and behave as before.
- **Regression check:** `RtcChannelPinningTest` must pass. Callers that act on the channel keep using `resolve()`.

## 4L. RTC-07 F4 owner acceptance (2026-12-12)

**F4: Completed — Accepted with Deferred Verification Items** (owner, 2026-12-12). The results stand as recorded in the [F4 plan](RTC-07-F4-PLAN.md) §10, unchanged.

**Accepted:**
- RTC07-F4-OBS-01 closed by the fix.
- `RtcChannel::resolveLoaded()` and `forList()`. The channel rules stay as they were.
- `withExists('meetingLink')` in the provider's list, to prevent N+1 queries.
- `timeZone` passed to the readiness page, for display only.
- The bounded follow-up of R11 after a `202` from R10.
- The 173 test results (9 + 17 + 9 + 93 + 23 + 18 + 4), the production build and Pint.

**Display note, not blocking:** the "دون رابط" pill on the link card of RTC bookings stays as it is, with no code change now. Whether it fits is reviewed in F6.

**A8:**
- **Proven:** the programmatic part, by code review and build (existing identity classes and tokens, RTL from the layout, responsive `dl.kv`).
- **Deferred to F6, not PASS:** the visual check in a real browser.

**Deferred to F6, not PASS:**
- Actual rendering for every role.
- The permanent switch to the link with real LiveKit.
- The integrated check of end states (VER-FE-06).

**Kept open from earlier phases:**
- F6: RTC07-F1-OPEN-02; RTC07-F2-OBS-01; real cameras and real device removal (F2-D4); Firefox; mobile; the integrated A3 and A6 of F3.
- F5: RTC07-F1-OPEN-03.
- Outside RTC-07: SH-01 (RTC-10); OPEN-05, the R7-A1 Caddy configuration and LB-01 on Linux (launch conditions).

**Authorized:** commit and push of F4 to `feature/rtc-integration` only. No merge into main, no pull request, no start of F5 or F6 without a separate authorization. `RTC_ENABLED` stays off by default.

## 4M. RTC-07 F5 approval and owner acceptance (2026-12-12)

**Plan approved:** [F5 plan](RTC-07-F5-PLAN.md) 0.1.0, with Q1-A, Q2-A and Q3-A and the owner's implementation controls. The scope was G1 to G4, frontend only, with no change to the PHP backend, the contracts, R4, R7-A1, CSP or Permissions-Policy.

**F5: Completed — Accepted with Deferred Verification Items** (owner, 2026-12-12). The results stand as recorded in the [F5 plan](RTC-07-F5-PLAN.md) §11.

**Accepted:**
- G1 to G4 as implemented: OPEN-03 fix, the second tab (`DUPLICATE_IDENTITY`), the device choice on rejoining, and one rejoin at a time.
- The 42 test results (`rtc-state` 26, `rtc-devices` 16) and the production build.
- The fix of the defect found by the tests in `singleFlight`, which dropped its arguments, before the build.
- The changed F1 test expectation: `activationRefusal('not_found', false) === 'refused'` proved the faulty behaviour. It is replaced by an expectation that proves the corrected one. No other F1 text or test changed.

**RTC07-F1-OPEN-03: Closed** against its closure criterion (§4E). R4 `not_found` closes the refused connection, and R2 then decides between "connection lost" with joining again and the end state. Proven by tests and by code and theory review only. The race was never observed in a browser, and no browser proof is recorded. The §4E row is kept as written.

**Deferred to F6, not PASS:**
- Real network loss and recovery.
- Page reload.
- A second tab against a real LiveKit.
- Devices, mute and camera after a real Full Reconnect.
- The OPEN-03 race observed in practice.

**Kept open from earlier phases:**
- F6: RTC07-F1-OPEN-02; RTC07-F2-OBS-01; real cameras and real device removal (F2-D4); Firefox; mobile; the integrated A3 and A6 of F3; F4's deferred items (rendering for every role, R10 with real LiveKit, VER-FE-06, the A8 visual check, the "دون رابط" pill).
- Outside RTC-07: SH-01 (RTC-10); OPEN-05, the R7-A1 Caddy configuration and LB-01 on Linux (launch conditions).

**Authorized:** commit and push of F5 to `feature/rtc-integration` only. No merge into main, no pull request, and no start of F6 without a separate authorization. `RTC_ENABLED` stays off by default.

## 4N. RTC-07 F6 decisions, results and owner acceptance (2026-12-12 to 2026-12-13)

**Plan approved:** [F6 plan](RTC-07-F6-PLAN.md) 0.2.0 with Q1 to Q8 (§8A).

**Owner decisions during F6:**
- **RTC07-F6-D01:** fix approved and made (deadline message only with R2 `none`, a known confirmed end and the server clock past it).
- **RTC07-F6-OBS-01:** keep the current behaviour. No `ParticipantPermissionsChanged` path, no polling, no change to the 5 s grace. Stays open; stability work before launch. One Full Reconnect attempt in the owner session, which does not close it.
- **RTC07-F6-OBS-02:** `#0e846e` for the primary button in `rtc.css`, light mode only; `--spirit` unchanged platform-wide.
- **Q6:** hide the "دون رابط" pill on the staff booking page when the meeting is held in ANIS, from the existing channel state, with no extra queries.
- **LAN and mobile:** the owner refused stopping Apache (Laragon holds `0.0.0.0:443`, and `RtcHosts` needs 443). No safe isolated LAN option was found. Android, iOS and Firefox in call are deferred as DVI-F6-01 to 03, without PASS.
- **Environment constraints:** no change to Apache, Laragon, Kaspersky, security policies, `.env` or ANIS code to get around test-environment limits. No USB debugging or session-cookie injection. No personal media in evidence.
- **Test-environment notes accepted:** the continuous tone came from the guide's synthetic microphone; the echo came from shared laptop speakers.

**Results:** [F6 plan](RTC-07-F6-PLAN.md) §11; [VERIFICATION](ANIS-RTC-005-VERIFICATION.md) §4K.
- **Final status of the criteria:**
  - VER-FE-03 and 04: met on desktop Chrome.
  - VER-FE-06: met within the proven scenarios only; ENV-F6-01 is not PASS.
  - VER-FE-01, 02, 05 and 07: partial.
  - RTC-06 non-regression: met.
- **The RTC-07 phase criterion is not fully met** (Firefox in call, Safari, Android, iOS).

**F6: Completed — Accepted with Deferred Verification Items** (owner, 2026-12-13). The owner removed the three RTC04-LAN-TEST firewall rules as Administrator, and their absence was verified. The owner also set the following:
- **RTC07-F1-OPEN-03:** stays closed on the earlier programmatic proof (F5), not on the race failing to reproduce in practice.
- **RTC07-F6-OBS-01:** stays open, and must be assessed and treated before launch.
- **To resolve before launch:**
  - DVI-F6-01, 02, 03 and 07;
  - RTC07-F6-OBS-01;
  - ENV-F6-01 (cancellation from the browser form);
  - DVI-F6-05 (real device removal);
  - the existing launch conditions.

  None of these is deferred without an explicit owner decision.
- **Deferrable by owner decision:**
  - DVI-F6-04;
  - DVI-F6-06;
  - OPEN-02 (Q4-A);
  - the sslip.io limitation;
  - the list-page pill.
- **All deferred items stay without PASS.**
- **Launch status:** HOLD. `RTC_ENABLED` stays off by default.

**Authorized:** commit and push of F6 to `feature/rtc-integration` only. No merge into main, no pull request, and no start of RTC-08.
## 5. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version: D-01 to D-14 with all conditions; changed decisions; approval separation; D-13 execution record |
| 0.2.0 | 2026-12-10 | N-01 to N-07 with all conditions (§2A); geographic scope clarification and the D-10-C03 / RTC-DEC-17 relation (§2B); D-11 correction note; conflict C-01 referenced; approvals table extended |
| 0.2.1 | 2026-12-10 | C-01 decided, Option B modified, with C-01-C01 to C15 (§2C); amendment notes on D-06, N-01-C03, N-01-C04, N-01-C05, N-02-C08, N-02-C09 and N-04-C12, with the original texts kept; changed-decision and approvals rows. 22 decisions |
| 0.2.2 | 2026-12-10 | Final acceptance recorded (§4A): RTC-05 — Completed — Owner Accepted (Architecture & Design); RTC05-V01 to V04 referenced; N-07-C01, C05 and the N-07 rows marked applied (DR-29); approvals rows for acceptance, commit and RTC-06. No decision text changed |
| 0.3.0 | 2026-12-11 | CT-01 recorded as an owner-approved limited change, option B, with CT-01-C01 to C14 (§2D). No earlier decision text changed |
| 0.4.0 | 2026-12-11 | §4B: RTC-06 final acceptance (Completed — Accepted with Documented Limitations), amendment V04-A1 and the C03 accepted limitation; approvals rows for RTC-06, V04-A1 and RTC-07. No earlier decision text changed |
| 0.5.0 | 2026-12-11 | §4C: RTC-07 F1 authorized; Q1 to Q8; amendment CT-01-C04-A1 with the owner's conditions; defect RTC07-DEF-01 (fix approved inside F1); deferred hardening item SH-01 (open). No earlier decision text changed |
| 0.16.0 | 2026-12-13 | §4N: F6 plan approval (Q1 to Q8), owner decisions during F6 (D01, OBS-01 kept open with current behaviour, OBS-02 colour, Q6 pill, LAN and mobile deferred, environment constraints), results, and the owner's acceptance of F6 (Completed — Accepted with Deferred Verification Items): OPEN-03 closure basis, OBS-01, ENV-F6-01 and DVI-F6-05 to resolve before launch, launch HOLD, commit and push authorized on feature/rtc-integration only |
| 0.15.0 | 2026-12-12 | §4M: F5 plan 0.1.0 approved (Q1-A, Q2-A, Q3-A); owner acceptance of F5 (Completed — Accepted with Deferred Verification Items); RTC07-F1-OPEN-03 closed against its criterion, proven by tests and review only; the F1 test expectation that proved the defect replaced; practical checks deferred to F6; commit and push authorized on feature/rtc-integration only |
| 0.14.0 | 2026-12-12 | §4L: owner acceptance of F4 (Completed — Accepted with Deferred Verification Items); OBS-01 closed by the fix; the "دون رابط" pill recorded as a non-blocking display note for F6; A8 split into proven and deferred parts; commit and push authorized on feature/rtc-integration only |
| 0.13.0 | 2026-12-12 | §4K: F4 plan 0.1.0 approved (Q1-A, Q2-A, Q3-A) with the owner's controls; RTC07-F4-OBS-01 and the owner-approved batch channel resolution (`RtcChannel::resolveLoaded`) |
| 0.12.0 | 2026-12-12 | §4J: owner acceptance of F3 (Completed — Accepted with Deferred Verification Items); A3 and A6 integration deferred to F6; commit and push authorized on feature/rtc-integration only |
| 0.11.0 | 2026-12-12 | §4I: owner-approved limited amendment for RTC07-F3-OBS-01 (R2 `meeting.extension_state`, CONTRACTS 0.4.1) and its controls |
| 0.10.0 | 2026-12-12 | §4H: owner acceptance of F2 (Completed — Accepted with Deferred Verification Items); OBS-02 Closed — Expected Library Behavior with its reopen condition; OPEN-02 moved to F6; deferred items kept open; commit and push authorized on feature/rtc-integration only |
| 0.9.0 | 2026-12-12 | §4G: ANIS-DEV-DEC-011 applied to F2; F2 results, criteria, OBS-02 analysis (proposed for closure), OPEN-02 kept open, new RTC07-F2-OBS-01, deferred items with phases, cleanup and evidence; proposed status pending owner approval |
| 0.8.0 | 2026-12-12 | §4F: RTC-07 F2 plan approved and implementation authorized; decisions F2-D1 to D6; diagnostic run limits |
| 0.7.0 | 2026-12-11 | §4D: R7-A1 and option B authorized, rerun evidence. §4E: F1 closed by the owner (Completed — Accepted with Documented Open Items); five open items with phases and closure criteria; S4 3 of 4 kept; unintended full-suite incident and its prevention |
| 0.6.0 | 2026-12-11 | §4D: owner review of the F1 report: RTC07-F1-OBS-01 open (media window before R4 not accepted; solution study), CT-01-C04-A1 (b) option B approved in principle, incident SEC-INC-F1-01 (contained), RTC07-F1-OBS-02 open. No earlier decision text changed |
