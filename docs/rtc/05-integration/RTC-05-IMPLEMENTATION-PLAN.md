# ANIS-RTC — Revised Implementation Plan after D-01 to D-14, N-01 to N-07 and C-01 (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/RTC-05-IMPLEMENTATION-PLAN.md` |
| Version | 0.2.8 |
| Date | 2026-12-10 |
| Basis | D-07, D-09 to D-14, N-01 to N-06, C-01, geographic clarification; [ANIS-RTC-005](ANIS-RTC-005.md) set; Readiness Review §9 (first estimate 18–29 days); v0.1.0 of this plan (31–45 days) |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; this version only records the acceptance. These are estimates, not commitments. **The estimate is not approved** (owner, 2026-12-10); with the final acceptance (2026-12-10), the owner accepted 33–48 person-days as a non-binding planning reference only. No delivery date is given, because server and approval dates are unknown |

## 1. Estimating basis
- **Unit:** person-days of one PalGoals engineer, including the unit and feature tests written with the code.
- **Calendar time** is separate (§4). It adds review gates and waiting for the server, the association, the legal review and testers.
- **Ranges:**
  - the low end assumes the PoC code ports cleanly;
  - the high end allows one redesign loop in the riskiest item, capacity and locking.
- **Not re-done:** accepted RTC-04 and LNK tests are not repeated without reason (Verification §2).
  - The PoC is **not** re-verified "as is" on Linux. The Readiness Review plan had this step (P2, 3–5 days). The integrated system is verified **once**, on the association server.
- **Safety and acceptance work is not cut to shorten the path.** No security control, launch-blocker check or acceptance condition was dropped or deferred.

## 2. Task table

**Columns:**
- **Effort:** person-days, minimum–maximum.
- **Parallel:** whether the task can run while the engineer waits for a review gate or for the server. With one engineer, coding tasks are sequential.
- **CP:** on the critical path to the Integrated Demo.

### 2.1 RTC-05 (remaining)
| ID | Task | Reused | New work | Effort | Depends on | Parallel | CP | Accepted when |
|---|---|---|---|---|---|---|---|---|
| T05-1 | Fixes from the owner's final review | This document set | Review fixes only | 0.5–1 | Owner review | No | Yes | Owner accepts RTC-05 |
| T05-2 | DOCUMENT-REGISTER entries and commit (N-07) | Prepared entries (completion report appendix) | Apply after approval | 0.25 | T05-1; separate commit approval | Yes | No | Registered; links checked. **Registration done 2026-12-10 (DR-29); commit pending separate approval** |

### 2.2 RTC-06 Backend
| ID | Task | Reused | New work | Effort | Depends on | Parallel | CP | Accepted when |
|---|---|---|---|---|---|---|---|---|
| B1 | Four migrations (`rtc_settings` with its single `link` row, then the three D-06 tables), models, factories, `config/anis_rtc.php` | PoC schema ideas; `whatsapp_settings` singleton pattern | ANIS schema, down() paths | 1–1.75 | T05-1 | No | Yes | VER-DB-07 |
| B2 | `LiveKitProvider` (Twirp via `Http`, HS256 tokens, webhook JWT) and `DeadlineRecord` | PoC PHP classes (port) | Laravel adaptation, no SDK | 1–1.5 | B1 | No | Yes | VER-UN-03 to 05 |
| B3 | `RtcChannelSetting` on `rtc_settings` (C-01), R12 backend (`409 stale`, `503`), gate, audit row in the same transaction, readiness-page checks (N-01) | `audit_logs`, existing gate style, readiness page | New service and route | 1.25–2 | B1 | No | Yes | VER-BE-27 to 30 |
| B4 | Pinning at confirmation (two paths) under the shared setting-row lock, channel resolver, kill-switch semantics (N-02, C-01-C09) | — | New | 1–1.5 | B1, B3 | No | Yes | VER-UN-01; VER-BE-18 to 21; VER-DB-09 |
| B5 | Provisioner and invalidation hooks (four call sites), re-provisioning | Existing `dropMeetingLink()` sites | New | 1–1.5 | B4 | No | Yes | VER-BE-06, 07 |
| B6 | Join, grants, activation, admission endpoint, Caddy contract | PoC `JoinGate`, `Admission` (port) | Eligibility from ANIS accounts | 2–2.5 | B2, B5 | No | Yes | VER-BE-01, 03 to 05; VER-DB-08 |
| B7 | Capacity: `occupancy()`, `freeProviders()`, F-01, F-03, interval availability; extension T1/T2 | PoC `SessionExtension` (port) | Engine integration, lock order | 3–4 | B6 | No | Yes | VER-BE-10 to 12, 22, 23; VER-DB-02 to 06, 10 |
| B8 | Display filters by effective end (F-02) | — | Small | 0.5 | B7 | No | Yes | VER-BE-25 |
| B9 | Enforcer worker, webhooks, events allow-list | PoC `Enforcer` (port) | Worker as a command, allow-list | 1.5–2 | B6 | No | Yes | VER-BE-13, 16; VER-UN-06 |
| B10 | Permanent fallback, LNK guard, audit actions (N-04) | Existing LNK path | Guard, verification rule | 1–1.5 | B9 | No | Yes | VER-BE-08, 09, 24; VER-DB-11 |
| B11 | MariaDB concurrency suite, local LiveKit integration, regression, stage report | RTC-04 test ideas | ANIS tests | 2–3 | B1 to B10 | No | Yes | VER-DB all; VER-IT-01 to 04; VER-REG-01; D-12-C04 report |
| | **RTC-06 total** | | | **15.25–21.75** (v0.2.0: 15–21) | | | | Owner accepts RTC-06 |

### 2.3 RTC-07 Frontend
| ID | Task | Reused | New work | Effort | Depends on | Parallel | CP | Accepted when |
|---|---|---|---|---|---|---|---|---|
| F1 | Meeting page shell, states A to D, `livekit-client` integration | PoC participant page behaviour | Blade + Vanilla JS module | 2–3 | RTC-06 accepted | No | Yes | VER-FE-02 |
| F2 | Device check, preview, level meter, device selection | — | New | 1.5–2 | F1 | No | Yes | VER-FE-01 |
| F3 | Countdown, extension panel and banner | PoC UI logic | Port | 1–1.5 | F1 | No | Yes | VER-FE-03, 04 |
| F4 | Dashboard cards, admin card, **settings card (N-01)** with stale and unavailable states (C-01), `rtc_unavailable` state | Existing panels and `staff-layout` | Cards | 1.5–2.25 | F1 | No | Yes | VER-BE-27 UI; VER-FE-06 |
| F5 | Reconnection and error states | PoC reconnection handling | Port | 0.5–1 | F1 | No | Yes | VER-FE-05 |
| F6 | RTL, responsive and accessibility pass; browser tests | Existing ANIS styles | Pass | 1–1.5 | F1 to F5 | No | Yes | VER-FE-07 |
| | **RTC-07 total** | | | **7.5–11.25** (v0.2.0: 7.5–11) | | | | Owner accepts RTC-07 |

**Progress (recorded 2026-12-11, updated 2026-12-12; the table above is unchanged):**
- **F1:** Completed — Accepted with Documented Open Items (owner, 2026-12-11; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4E).
- **Carried forward:** to F2, RTC07-F1-OBS-02, RTC07-F1-OPEN-02 and the device switch of VER-FE-02; to F5, RTC07-F1-OPEN-03.
- **Outside RTC-07:** SH-01 to RTC-10. OPEN-05, the R7-A1 Caddy configuration and LB-01 on Linux, goes to the Linux track and is a launch condition.
- **F2:** Completed — Accepted with Deferred Verification Items (owner, 2026-12-12; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4H). RTC07-F1-OBS-02 closed (expected library behaviour).
- **Carried to F6:** RTC07-F1-OPEN-02, RTC07-F2-OBS-01, real cameras and real device removal (F2-D4), Firefox, mobile. **To F5:** RTC07-F1-OPEN-03.
- **Verification method:** risk-based, ANIS-DEV-DEC-011 (DECISION-LOG §10.18).
- **F3:** Completed — Accepted with Deferred Verification Items (owner, 2026-12-12; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4J). R2 contract amendment 0.4.1 (`meeting.extension_state`, RTC07-F3-OBS-01). The integrated extension check (A3, A6) goes to F6.
- **F4:** Completed — Accepted with Deferred Verification Items (owner, 2026-12-12; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4L).
  - Covers the dashboard cards, the "جلسة أنيس" card and the "وسيلة الاجتماع" card on the readiness page.
  - Includes the batch channel resolution (`RtcChannel::resolveLoaded`, RTC07-F4-OBS-01).
  - **Goes to F6:** rendering for every role; R10 with real LiveKit; the integrated check of VER-FE-06; the A8 visual check; the "دون رابط" display note.
- **F5:** Completed — Accepted with Deferred Verification Items (owner, 2026-12-12; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4M).
  - Frontend only: the OPEN-03 fix, the second tab, the device choice on rejoining, and one rejoin at a time.
  - RTC07-F1-OPEN-03 closed by tests and review, not in a browser.
  - **Goes to F6:** real network loss and recovery, page reload, a second tab against real LiveKit, and devices and mute after a real Full Reconnect.
- **F6:** Completed — Accepted with Deferred Verification Items (owner, 2026-12-13; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4N; [F6 plan](RTC-07-F6-PLAN.md) §11).
  - Integrated checks on desktop Chrome and Edge on a local loopback stack, with simulated disconnections. Real devices were used on Chrome in one owner session.
  - Code changes approved by the owner: RTC07-F6-D01 (the deadline message), the R10 label, RTC07-F6-OBS-02 (button contrast) and Q6 (the "دون رابط" pill on the staff booking page). No backend or contract change.
  - Non-regression: the Full Suite on SQLite and `tests/Feature/Rtc` with the affected tests on MariaDB, run once.
  - **The RTC-07 phase criterion is not fully met.** Android, iOS, Firefox in call and Safari are deferred without PASS (DVI-F6-01, 02, 03, 07).
  - **To resolve before launch:**
    - those four items;
    - RTC07-F6-OBS-01 (Full Reconnect stability; to be assessed and treated);
    - ENV-F6-01 (cancellation from the browser form);
    - DVI-F6-05 (real device removal);
    - the existing launch conditions.
- **RTC-07:** F1 to F6 closed. Phase acceptance stays conditional on the deferred items above. Launch status: **HOLD**. `RTC_ENABLED` stays off by default. RTC-08 not started.

### 2.4 Linux operational verification (association server)
| ID | Task | Reused | New work | Effort | Depends on | Parallel | CP | Accepted when |
|---|---|---|---|---|---|---|---|---|
| L1 | Server hardening: SSH, accounts, firewall, NTP, backups, basic monitoring | — (new server) | All | 2–3 | Server and access (association) | **Yes**, during gates | Only if the server is late | Infrastructure §7, §9 checklist |
| L2 | Install pinned Caddy, LiveKit and Node agent; systemd; secret files per purpose (N-05) | PoC configuration and agent | Linux units, file modes | 1–1.5 | L1; DNS names (D-04) | **Yes** | Same | VER-LNX-02, 10 |
| L3 | Component checks LB-01, 02, 05, 06, 07 | PoC test procedures | Linux runs | 1–1.5 | L2 | **Yes** | Same | VER-LNX-01, 05 to 07 |
| L6 | Development-team access track from Palestine | — | Accounts, allow-list, logging | 0.25–0.5 | L1; association and legal access approval | **Yes** | No | VER-LNX-11; VER-NET-07 |
| L4 | Deploy the integrated ANIS demo instance | — | Deploy | 1–1.5 | RTC-07 accepted; L3 | No | Yes | Smoke tests |
| L5 | Internet tests **Saudi ↔ Saudi**: two-device session, reconnection, forced TURN/UDP and TURN/TLS, measurements, route observation | RTC-04 LAN procedure | Saudi networks | 1.5–2 | L4; **testers in Saudi Arabia** | No | Yes | VER-NET-01 to 06 |
| L7 | Failure injection, backup and restore, runbook (LB-10 draft) | PoC failure cases | Linux runs, procedures | 1–1.5 | L4 | No | Yes | VER-FI; VER-LNX-09; VER-OPS-01 draft |
| | **Linux total** | | | **7.75–11.5**, of which **4.25–6.5 can run in parallel** | | | | LB-01 to 07 evidence for owner acceptance |

### 2.5 Integrated Demo
| ID | Task | Reused | New work | Effort | Depends on | Parallel | CP | Accepted when |
|---|---|---|---|---|---|---|---|---|
| D1 | Synthetic data, demo configuration, rehearsal | ANIS-DEMO practice | Demo instance | 1–1.5 | L5, L7 | No | Yes | VER-MAN-01 |
| D2 | Demo report and handover notes | — | Writing | 0.5–1 | D1 | No | Yes | Owner acceptance |
| | **Demo total** | | | **1.5–2.5** | | | | Association demo approval (D-03) |

## 3. Totals and the separations the owner asked for
| # | Measure | Value | Notes |
|---|---|---|---|
| 1 | Engineering effort to the Integrated Demo, from today | **32–47 person-days** (planning reference, not binding) **+ C-01: +0.25–1** → 32.75–48.25, about **33–48** | RTC-05 remaining 0.75–1.25 + RTC-06 15.25–21.75 + RTC-07 7.5–11.25 + Linux 7.75–11.5 + Demo 1.5–2.5. RTC-05 effort already spent (about 2–3 days) is not included. Re-estimate after the first RTC-06 task group (owner, 2026-12-10) |
| 2 | Elapsed working days to the demo, best case | **about 30–45** | The critical path is 28.25–42 days (v0.2.0: 28–41), plus review gates not absorbed by parallel infrastructure work. Assumes server access by the end of RTC-06 and approvals in time. Still about **6 to 9 calendar weeks** |
| 3 | Waiting for the server | Not estimable by PalGoals | It stays **off the critical path** if the server and access are ready by the end of RTC-06 (about 15–21 working days after RTC-06 starts). Every day later moves the demo by a day |
| 4 | Waiting for association approvals | Not estimable | Needed before L5 and the demo: DNS names, demo approval with synthetic data, access approval, testers in Saudi Arabia |
| 5 | Waiting for the legal review | Not estimable | Required before the external demo (D-03) and for cross-border technical access (N-06-C17). Must start now to stay off the critical path |
| 6 | Local work (no server needed) | **23.5–34.25 person-days** (v0.2.0: 23–33) | RTC-05 remaining + RTC-06 + RTC-07 |
| 7 | Linux operational verification | **7.75–11.5 person-days** | 4.25–6.5 of them in parallel with RTC-06/07 gates; 3.5–5 on the critical path after deployment |
| 8 | Time to the Integrated Demo | Rows 2 to 5 | Best case about 6–9 weeks. Otherwise the later of that and the server, approval and tester dates |
| 9 | Extra effort to the RTC MVP | **+8–13 person-days** | Screen sharing 2–3, RTC-OUT-10 1–2, operational monitoring 2–3, compatibility matrix 2–3, regression and review 1–2 |
| 10 | Extra effort to production readiness | **+9–16 person-days** | Load and capacity tests and sizing 3–5; security acceptance (RTC-10) with independent review 3–5; procedures and key-compromise exercise 2–3; backup, restore and retention 1–2; second IP or SNI path if measurement requires it 0–1. Approvals not included |

## 4. Why the estimate grew

### 4.1 From 18–29 (Readiness Review) to 31–45 (v0.1.0): +13 to +16 days
| Stage | 18–29 basis | 31–45 basis | Change (low/high) | Reason | Repeats earlier work or tests? |
|---|---|---|---|---|---|
| Design | P1 1–2 | RTC-05 2–3 | +1 / +1 | The owner asked for a full design set: ten documents, a threat model and an infrastructure document | No. It is now mostly spent |
| Backend | P3 8–12 | RTC-06 13–19 | +5 / +7 | D-07 automatic provisioning (+2–3); D-09 capacity reservation across all engine paths with locking (+3–4); explicit MariaDB concurrency tests (+1–2), offset by reuse | No. New requirements. PoC code reuse was already priced in |
| Frontend | P4 5–8 | RTC-07 7–10 | +2 / +2 | Device check and selection added by D-11 (+1.5–2); a fuller page and state set; screen sharing moved to the MVP (−2–3) | No |
| Linux | P2 3–5 | 7–10 | +4 / +5 | D-02: a **new association server to harden** (the earlier plan assumed a ready host); D-11 makes the Internet test mandatory before the demo. Re-verifying the PoC "as is" was **dropped**, so it is not done twice | No. LAN results are not re-run; Linux and Internet evidence is new by definition (D-14-C10) |
| Demo | P5 1–2 | 2–3 | +1 / +1 | Deployment on the association server with synthetic data and a rehearsal | No |
| **Total** | **18–29** | **31–45** | **+13 / +16** | | |

**Duplicates found in 31–45:**
- it counted all of RTC-05 (2–3 days), which is now mostly spent;
- Linux days that run in parallel were added to the calendar as if sequential.

Both are corrected here by separating effort (§3 row 1) from elapsed time (§3 row 2).

### 4.2 From 31–45 (v0.1.0) to 32–47 remaining (this version)
- **Like for like:** 31–45 included the whole of RTC-05. Without RTC-05, the remaining work was 28.5–42.
- **Increase:** the remaining work is now 32.5–47 (rounded 32–47), an increase of about **+4 to +5**. The causes below add up to +3.5–5.5:

| Cause | Effort |
|---|---|
| N-01 Option C: admin settings card, audit, gate (backend and UI) | +1.5–2 |
| N-02: per-booking pinning, kill-switch behaviour, toggle and re-enable tests | +0.5–1 |
| F-01 to F-03 (found while checking N-03): status filter, display filters, locking read | +1–1.5 |
| N-04: verification rule, permanent channel, extension kept after fallback | +0.25–0.5 |
| N-06: Saudi route observation, developer-access track | +0.25–0.5 |

### 4.3 Effect of C-01 only (2026-12-10)
The rest of the estimate is not redone. The v0.2.0 tasks priced B3 without a chosen storage. The table below is the difference made by Option B modified.

| Task | v0.2.0 | Now | Δ | Cause |
|---|---|---|---|---|
| B1 | 1–1.5 | 1–1.75 | +0–0.25 | Fourth migration with its single row, model and factory. The `rtc_channel` lock-row insert is removed, which offsets part of it |
| B3 | 1–1.5 | 1.25–2 | +0.25–0.5 | `409 stale`, `503 setting_unavailable`, readiness checks, and tests VER-BE-28 to 30 (authorization, atomic audit, no-op, rollback, unreadable row, history not state) |
| B4 | 1–1.5 | 1–1.5 | 0 | Same lock pattern on a different row. VER-DB-09 was already planned |
| F4 | 1.5–2 | 1.5–2.25 | +0–0.25 | Stale and unavailable states of the settings card |
| **Total** | | | **+0.25–1** | All on the critical path |

- **Not added:** a general settings system, a scheduled check, or any dependency (C-01-C13).
- **Removed risk:** the audit log is no longer the source of a setting. So no "never purge this action" rule is needed.
- **Elapsed time:** about 0–1 working day more. It stays inside the 6–9 week best case.

## 5. Critical path and the shortest safe path

```text
Owner accepts RTC-05 ─► RTC-06 (15.25–21.75) ─► gate ─► RTC-07 (7.5–11.25) ─► gate ─► L4 deploy ─► L5 Saudi tests ─► L7 ─► D1/D2 ─► association demo approval ─► demo
                                     ▲                         ▲
Association (start now): quotes ─ purchase ─ access ─ DNS names ─ testers in Saudi ─ demo approval ─ legal review
PalGoals during gates:  L1 hardening ─ L2 components ─ L3 LB checks ─ L6 developer access
```

**Shortest safe path (no control removed):**
1. **This week:**
   - the owner accepts RTC-05 (C-01 is decided);
   - the infrastructure document goes to the association, which requests quotes, approves names, requests the legal review and the demo approval, and names testers in Saudi Arabia.
   - These are the long poles, and none needs code.
2. **RTC-06 order by risk:** B7 (capacity and locks) is scheduled as early as its dependencies allow, and its MariaDB tests run first. A redesign there is the main schedule risk.
3. **Gates as parallel windows:** while the owner reviews RTC-06 and RTC-07, the engineer does L1, L2, L3 and L6 on the server.
4. **Integrated verification once:** deploy, then Saudi ↔ Saudi Internet tests, then failure injection, then the rehearsal.
5. **Optional, owner decision:** a second engineer for RTC-07 could cut about 1–2 calendar weeks. That is a cost decision, and it brings parallel-coding risk. It is not assumed here.

## 6. External dependencies
| Dependency | Holder | Needed by |
|---|---|---|
| RTC-05 acceptance (C-01 decided 2026-12-10) and RTC-06 authorization | Owner | RTC-06 start |
| RTC-06 acceptance | Owner | RTC-07 start |
| Server provision and funding (D-02), minimum specification | Association | L1; latest by the end of RTC-06 to stay off the critical path |
| DNS names (D-04) | Owner + association | L2 (TLS, TURN) |
| **Testers inside Saudi Arabia** on independent networks (carriers, mobile and fixed) | Association | L5 (VER-NET-01 to 06) |
| Development-team access approval (N-06-C17) | Association + legal | L6 |
| Demo approval with synthetic data (D-03) | Association + legal | Demo |
| CR-004, AQ, LQ | Association, legal | MVP launch |

## 7. Risks
| Risk | Effect | Mitigation |
|---|---|---|
| Capacity change in the engine (`occupancy()`, `freeProviders()`, F-01) | Regression in the core engine | Smallest change; full booking suite; MariaDB concurrency tests first (VER-DB-03, 04, 06, 10) |
| Deadlocks from the extension or the `rtc_settings` row lock | Failed bookings or extensions | Same total order as the engine (step 6a); VER-DB-06, 09 |
| Setting row missing or invalid in an environment | New bookings fall back to `link` | Migration inserts the row; readiness check; alert; runbook restore (C-01-C11) |
| TURN/TLS on 5349 blocked on some Saudi networks | Failures on restrictive networks | Measure early (VER-NET-04, 05). Second IP or SNI path only with evidence and owner approval |
| Server or tester delay | Demo moves day for day | Start procurement now; local verification continues |
| Cookie scope across `anis.*` and `rtc.*` (CT-01) | Admission design change | Settle with the D-04 names at RTC-06 start |
| Open PoC findings (REPLAY-02 / SPK-17 FAIL, SPK-15 PARTIAL) | Security acceptance delayed | Proxy-only signalling proven by LB-01; the findings stay open until re-tested |
| Single engineer | Calendar risk | Gates double as infrastructure windows; no parallel coding streams |

## 8. Assumptions
- One engineer. The owner reviews each gate within 2–3 working days.
- PoC code (PHP, Node, configuration) is reused under the same licence and ownership.
- Candidate versions stay free of known vulnerabilities, or a reviewed patch release is approved (D-05).
- The association server meets the minimum specification (Infrastructure §4).

## 9. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05): 31–45 days to the demo |
| 0.2.0 | 2026-12-10 | Task-level table with reuse, dependencies, parallelism, critical path and acceptance. Effort separated from elapsed time and from waiting for the server, approvals and legal review. Increase from 18–29 explained line by line, and the RTC-05 and parallel-Linux double counting removed. New remaining estimate 32–47 person-days (about +4–5 for N-01, N-02, N-04, N-06 and F-01 to F-03). About 6–9 weeks elapsed in the best case. Saudi testers and the developer-access track added |
| 0.2.1 | 2026-12-10 | C-01 effect only (§4.3): B1, B3 and F4 widened, +0.25–1 person-day, all on the critical path. 32–47 kept as the planning reference. C-01 removed from the external dependencies; risks updated. Re-estimate after the first RTC-06 task group |
| 0.2.3 | 2026-12-11 | §2.3: RTC-07 progress recorded (F1 closed with documented open items; items carried to F2, F5, RTC-10 and the Linux track). Estimates and accepted content unchanged |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change; T05-2 applied; the 33–48 estimate accepted as a non-binding planning reference |
| 0.2.4 | 2026-12-12 | §2.3: RTC-07 F2 accepted with deferred verification items; items carried to F5 and F6; ANIS-DEV-DEC-011 noted. Estimates and accepted content unchanged |
| 0.2.5 | 2026-12-12 | §2.3: RTC-07 F3 accepted with deferred verification items; R2 amendment noted; A3 and A6 integration to F6. Restored the F2 lines lost in 0.2.4 (carried items, verification method). Estimates and accepted content unchanged |
| 0.2.6 | 2026-12-12 | §2.3: RTC-07 F4 accepted with deferred verification items; batch channel resolution noted; items carried to F6. Estimates and accepted content unchanged |
| 0.2.7 | 2026-12-12 | §2.3: RTC-07 F5 accepted with deferred verification items; RTC07-F1-OPEN-03 closed; practical reconnection checks carried to F6. Estimates and accepted content unchanged |
| 0.2.8 | 2026-12-13 | §2.3: RTC-07 F6 accepted with deferred verification items; RTC-07 phase criterion not fully met; items to resolve before launch; launch HOLD. Estimates and accepted content unchanged |
