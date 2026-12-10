# ANIS-RTC-005 — Scope and Traceability (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005-SCOPE-TRACEABILITY.md` |
| Version | 0.2.2 |
| Date | 2026-12-10 |
| Basis | D-01 to D-14, N-01 to N-07, C-01, geographic clarification (2026-12-10); RTC-DEC-22 (final), RTC-DEC-23, RTC-DEC-24; ANIS-RTC-001 revision 0.2.2 with Addenda A and B; ANIS-RTC-004 |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; this version only records the acceptance. Requirements keep their recorded statuses. Nothing is closed here |

**Requirement sources:** the generated documents ([ANIS-RTC-001](../01-requirements/ANIS-RTC-001.md), [ANIS-RTC-004](../01-requirements/ANIS-RTC-004-TRACEABILITY.md)) changed only by the generator.

**Addendum B** (2026-12-10) adds:
- RTC-FR-21 (revised);
- RTC-EXT-16;
- RTC-PRV-09;
- the D-11 scope notes.

Its revision of the same day refines the RTC-FR-21 wording for N-01, N-02 and N-04, and adds notes on the geographic scope and on N-01 to N-07.

The body, Addendum A and Owner Requirements Baseline v1.1 are byte-unchanged.

## 1. Scope levels
| Capability | Integrated Demo | RTC MVP | Production Readiness |
|---|---|---|---|
| Automatic provisioning, per-booking channel pin, hybrid control with technical switch and admin setting (RTC-FR-21 rev.; N-01, N-02) | ✓ | ✓ | ✓ |
| Booking and assigned-provider binding; eligibility (RTC-SEC-01, BR-01) | ✓ | ✓ | ✓ |
| Joining inside ANIS; no link to copy | ✓ | ✓ | ✓ |
| Audio and video; audio-only enforced on the server (RTC-DEC-02) | ✓ | ✓ | ✓ |
| Camera and microphone toggles; device selection; pre-session device check | ✓ | ✓ | ✓ |
| Server-authoritative countdown; warnings | ✓ | ✓ | ✓ |
| Extension with capacity protection (RTC-EXT-01 to 16) | ✓ | ✓ | ✓ |
| Automatic termination (four layers) | ✓ | ✓ | ✓ |
| Revocation on booking changes | ✓ | ✓ | ✓ |
| Reconnection | ✓ | ✓ | ✓ |
| Manual, permanent fallback to LNK (RTC-FR-13; N-04) | ✓ | ✓ | ✓ |
| Internet test **Saudi Arabia ↔ Saudi Arabia** on independent Saudi networks before the association demo (D-11 as corrected; N-06-C09) | ✓ | ✓ | ✓ |
| Development-team access from Palestine (separate track; N-06-C16) | ✓ | ✓ | ✓ |
| Provider-only screen sharing (RTC-FR-22) | Deferred (D-11) | ✓ | ✓ |
| Administrative connection summary (RTC-OUT-10) | Deferred | ✓ | ✓ |
| Advanced operational monitoring | Basic only | ✓ | ✓ |
| Full device and browser compatibility matrix (RTC-DEC-10) | Partial | ✓ | ✓ |
| Load and capacity tests; production specification (D-10-C10) | — | Light | ✓ |
| Security acceptance (RTC-10) | — | — | ✓ |
| LB-01 to LB-10 closed with evidence | LB-01 to 07 for the demo host | LB-01 to 08 | All |
| Association approval (CR-004) and legal review (LQ-RTC-01 to 07) | Demo approval (D-03) | Required before launch | Required |

**Out of scope (approved):**
- recording;
- group meetings and additional participants;
- remote control;
- chat, files and whiteboard;
- transcription and AI;
- mobile apps;
- high availability and load balancing;
- multiple providers;
- E2EE (deferred, RTC-DEC-12).

## 2. Owner decisions → design → verification
| Decision | Design | Verification |
|---|---|---|
| D-01 | This document set | Owner review of RTC-05 |
| D-02 | [Infrastructure](ANIS-RTC-005-INFRASTRUCTURE.md) §2 | Association provision (external) |
| D-03 | Infrastructure §2; Threat T-16 | Association and legal approvals (LB-09) |
| D-04 | Architecture §5.2, §9; Infrastructure §5 | VER-LNX-01; certificate check |
| D-05 | Architecture §13 | Re-check at RTC-06 start; lock files |
| D-06 | [Database](ANIS-RTC-005-DATABASE.md) §3 to §8 | VER-DB-01, 07, 08; VER-BE-13, 14, 17 |
| D-07 | Architecture §6; Decision Matrix §9; RTC-FR-21 (rev.) | VER-UN-01; VER-BE-02, 06 to 09 |
| D-08 | Architecture §5.3; RTC-PRV-09 | VER-BE-17; review of LiveKit logs |
| D-09 | Architecture §7; Database §6; RTC-EXT-16 | VER-BE-10 to 12; VER-DB-02 to 05 |
| D-10 | Architecture §5; Infrastructure §4 | VER-LNX-01, 02, 08 |
| D-11 | §1 above | Stage acceptance (Verification §4) |
| D-12 | [Contracts](ANIS-RTC-005-CONTRACTS.md); [Implementation plan](RTC-05-IMPLEMENTATION-PLAN.md) gates | Stage reports |
| D-13 | Decision Register D-13 table | Git state checks at each stage |
| D-14 | Implementation plan §3 | — |
| N-01 | Architecture §6.2; Contracts R12; Frontend §2.7; storage by C-01 | VER-BE-02, 27 |
| C-01 | Register §2C; Architecture §6.2, §6.3, §12, §14, §15; Database §3.4, §5, §7, §8; Contracts §3.7; Frontend §2.7; Threat T-21, T-26 | VER-BE-28 to 30; VER-DB-07, 09 |
| N-02 | Architecture §6.3, §6.4; Database §3.1, §5 | VER-UN-01; VER-BE-18 to 21; VER-DB-09 |
| N-03 | Architecture §7.3; Database §6.1, §6.2 | VER-BE-11, 22, 23; VER-DB-03, 04, 10 |
| N-04 | Architecture §11; Contracts R10; Frontend §2.6 | VER-BE-08, 24, 25; VER-DB-11; VER-FI-06 |
| N-05 | Threat T-06 and §6; Infrastructure §7 | VER-UN-04; VER-BE-26; VER-LNX-02, 10; VER-OPS-01 |
| N-06 | Architecture §9; Infrastructure §5, §6, §8 | VER-NET-01 to 07; VER-LNX-01, 11 |
| N-07 | Register §2A; completion report appendix | Owner acceptance, then registration. **Done 2026-12-10:** RTC-05 accepted; registered as DR-29 |
| RTC05-V01 to V04 (owner, with the final acceptance) | Verification §4A; Database §3.4, §5.1, §7; Contracts R12 | V01: VER-BE-28; V02: VER-DB-09; V03: VER-DB-09, VER-BE-28; V04: VER-DB-07. Future requirements for RTC-06 acceptance, not run. V04 carries an open point on pin loss at rollback |
| Geographic clarification | Architecture §3, §5.1 (TB-9); Infrastructure §1, §2, §8; Threat T-24, T-25 | VER-NET-01 to 07 |

## 3. Requirements touched by the integration (status unchanged)
| Requirement | Design section | Tests |
|---|---|---|
| RTC-FR-10, 11, 12 (timing, admin end, expiry) | Architecture §8, §10 | VER-BE-03, 16; VER-FE-03, 06 |
| RTC-FR-13 (manual fallback) | Architecture §11 | VER-BE-08, 24, 25 |
| RTC-FR-21 (revised) | Architecture §6 | VER-UN-01; VER-BE-02, 18 to 21, 27 to 30 |
| RTC-FR-22 (screen sharing; MVP) | Architecture §8.3 (permission slot) | MVP tests (to be written in RTC-07) |
| RTC-BR-03 (no grace) | Architecture §8.4, §10 | VER-BE-03, 05 |
| RTC-BR-04 (one channel) | Architecture §6.3, §11 | VER-BE-08, 09 |
| RTC-EXT-01 to 15 | Architecture §7.2 | VER-UN-02; VER-BE-10 |
| RTC-EXT-16 | Architecture §7.3; Database §6 | VER-BE-11, 12, 22, 23; VER-DB-03, 04, 10 |
| RTC-SEC-16 (credentials) | Threat T-06 | VER-LNX-02; VER-OPS-01 |
| RTC-OPS-14 (API unavailable) | Architecture §12 | VER-FI-03 |
| RTC-PRV-01, PRV-09 | Architecture §5.3 | VER-BE-17 |

## 4. Launch blockers
| LB | Subject | Stage | Tests | Status |
|---|---|---|---|---|
| LB-01 | Signalling and admin ports only via the proxy, from outside | Linux verification | VER-LNX-01 | Open |
| LB-02 | Linux key storage | Linux verification | VER-LNX-02 | Open |
| LB-03 | TURN / TURN-TLS (Saudi networks) | Linux verification | VER-NET-03, 04, 05 | Open |
| LB-04 | Internet two-device session with reconnection (Saudi ↔ Saudi) | Linux verification | VER-NET-01, 02 | Open |
| LB-05 | Clock synchronisation and monitoring | Linux verification | VER-LNX-05 | Open |
| LB-06 | Auto-create off with guard | Linux verification | VER-LNX-06 | Open |
| LB-07 | Agent and supervisor as services | Linux verification | VER-LNX-07 | Open |
| LB-08 | Booking-engine integration and authorization | RTC-06 | VER-BE, VER-DB | Open |
| LB-09 | Privacy, legal and association approvals, including cross-border technical access | Outside the technical track | VER-NET-06 (evidence only) | Open |
| LB-10 | Written operator procedures | Operations | VER-OPS-01 | Open |

**RTC-04 results kept as recorded (N-07-C08):**
- REPLAY-02 / SPK-17: **FAIL**;
- SPK-15: **PARTIAL**;
- DLA-06, DLA-07: **PARTIAL**;
- R-11: TURN untested;
- R-12, R-13, R-14: as recorded.

Architecture acceptance closes none of them (N-07-C07).

## 5. Acceptance criteria → tests
| AC | Tests |
|---|---|
| RTC-AC-01 (session for the booked duration) | VER-NET-01; VER-MAN-01 |
| RTC-AC-02 (exactly two authorized participants) | VER-BE-01, 05; VER-DB-08 |
| RTC-AC-03 (preflight, start, warnings, end) | VER-BE-03; VER-FE-01, 03, 06 |
| RTC-AC-04 (revocation on booking changes) | VER-BE-06, 16; VER-IT-01 |
| RTC-AC-05 (provider API unavailable during booking operations) | VER-BE-06 (durable claim); VER-FI-03, 05 |
| RTC-AC-06 (reconnection, network switch, backgrounding) | VER-FE-05; VER-NET-02 |
| RTC-AC-07 (one entry point; LNK unaffected) — wording to be read with RTC-FR-21 revised | VER-BE-08, 09; VER-REG-01 |
| RTC-AC-08 (transport encryption, no secrets) | VER-LNX-01, 02; VER-BE-17; VER-NET-04 |
| RTC-AC-09 (RTL, WCAG 2.2 AA) | VER-FE-07 |
| RTC-AC-10 (load tests) | Production readiness |
| RTC-AC-11 (recording, future) | Out of scope |
| RTC-AC-12 (audio-only) | VER-BE-03; VER-FE-01 |
| RTC-AC-13 (second device or tab) | VER-BE-04; VER-DB-08; VER-FE-05 |
| RTC-AC-14 (webhooks) | VER-UN-05; VER-BE-13; VER-IT-03 |
| RTC-AC-15 (demo vs live separation) | VER-BE-01 (demo and live bookings never share a generation; eligibility per booking) |
| RTC-AC-16 (rate limits) | VER-BE-03 (throttle) |
| RTC-AC-17 (quality statistics) | VER-NET-05 |
| RTC-AC-18 (state separation) | VER-BE-14 |
| RTC-AC-19 (monitoring, incidents) | VER-LNX-07, 08; VER-OPS-01; MVP monitoring |
| RTC-AC-20 (admin authorization; no silent observation) | VER-BE-01, 15 |
| RTC-AC-21 (controlled extension) | VER-UN-02; VER-BE-10 to 12; VER-DB-02 to 05 |

## 6. Approvals still pending
| Approval | Holder | Blocks |
|---|---|---|
| ANIS-CR-004 | Association | Launch; contractual scope |
| AQ-RTC-01 to 13 (AQ-RTC-02 now asks about automatic provisioning) | Association | Launch; some demo items |
| Server provision and funding (D-02) | Association | Linux verification, Internet tests, demo |
| External demo with synthetic data (D-03) | Association + legal | Association demo |
| LQ-RTC-01 to 07 | Legal | Launch |
| Final sub-domain names (D-04) | Owner + association | DNS, TLS, Internet tests |
| Production activation (`RTC_ENABLED=true`) | Owner + association | Production |
| ~~Conflict C-01: setting storage (N-01)~~ **Decided 2026-12-10** (Option B modified, Register §2C) | Owner | No longer blocks |
| Technical access from outside Saudi Arabia (N-06-C17) | Association + legal | Development-team access to the association server |
| Second public IP or SNI router (N-06-C12) | Owner, after measurement | TURN/TLS on 443 |
| Final purchase specification (minimum or recommended) | Owner, then association | Purchase |

## 7. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | N-01 to N-07 traceability; Saudi ↔ Saudi Internet test and developer track; RTC-04 FAIL and PARTIAL results restated; new pending approvals (C-01, cross-border access, second IP, purchase specification) |
| 0.2.1 | 2026-12-10 | C-01 traceability row; RTC-FR-21 tests extended; C-01 marked decided in pending approvals. Requirement statuses, launch blockers and RTC-04 results unchanged |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change; RTC05-V01 to V04 traced |
