# ANIS-RTC-005 — Verification and Acceptance Plan (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005-VERIFICATION.md` |
| Version | 0.2.2 |
| Date | 2026-12-10 |
| Basis | D-06-C08, D-09-C09, D-12-C04/C05/C09, D-14-C10, N-01 to N-06, geographic clarification (2026-12-10); LB-01 to LB-10 (RTC-DEC-23); RTC-04 test matrix (140 tests: 126 PASS, 12 PARTIAL, 2 FAIL); ANIS testing policy (targeted tests first; full MariaDB at major closures; no parallel suites) |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; this version only records the acceptance. Nothing here has been run |

## 1. Principles
- **No repeats without reason.** Accepted RTC-04 and LNK tests are not re-run unless the integration changes what they cover, or independent verification is needed (D-12-C09).
- **Evidence chain:** the PoC proves a mechanism on Windows; ANIS tests prove the integration; Linux and Internet tests prove operation. **None substitutes for the next** (D-14-C10).
- **No hidden results:** failing or partial results are reported as they are (D-12-C05).
- **Synthetic data only** (D-03, D-14-C07).
- **Engine split:**
  - **SQLite** (default suite) runs logic and constraints.
  - **MariaDB** runs locking, races and migration round-trips, run in a targeted way, one suite at a time.

## 2. Reuse of earlier evidence
| Earlier evidence | Reused for | Re-test needed? |
|---|---|---|
| RTC-04 extension rules (EXT-01 to EXT-19) | Policy logic of RTC-EXT-01 to 15 | **Yes, as ANIS unit tests.** The code is ported into ANIS, and the PoC tests ran on a harness |
| RTC-04 admission and replay (SPK, REPLAY, GATE) | Design of admission and activation | Yes, in ANIS feature tests; external parts on Linux (LB-01). REPLAY-02 / SPK-17 FAIL and SPK-15 PARTIAL stay recorded until re-tested |
| RTC-04 deadline layers (DLA, WD) | Agent unchanged; enforcer ported | Agent: no re-test on Windows; re-test as a Linux service (LB-07). Enforcer: ANIS tests |
| RTC-04 keys (KEY-01 to 05) | Key handling | Linux storage only (LB-02) |
| RTC04-LAN two-device test | Media path on LAN | **No.** Internet test replaces it (LB-04) |
| LNK final verification | LNK unchanged except four guard points (ANIS-RTC-005 §11) | Only the LNK tests touching `setMeetingLink` and the card, plus the full booking suite once (regression) |
| Booking engine tests (E0 to E5, BKE) | Engine behaviour | Re-run the booking suite, because `occupancy()` changes. MariaDB concurrency tests on the booking paths |

## 3. Test catalogue (new tests caused by the integration)

### 3.1 Unit (SQLite)
| ID | Covers |
|---|---|
| VER-UN-01 | `RtcChannel` resolution table (ANIS-RTC-005 §6.3), all six rows, including `rtc_unavailable` |
| VER-UN-02 | Extension policy: window, durations, one use, maximum, final 2 s, `ending` refusal |
| VER-UN-03 | `DeadlineRecord` encode, MAC, sequence; tampered record refused |
| VER-UN-04 | LiveKit token minting: claims, connect-only grants, expiry |
| VER-UN-05 | Webhook JWT and body-hash verification: valid, wrong key, wrong hash, expired |
| VER-UN-06 | Event detail allow-list: unknown keys dropped; token-like and e-mail-like values rejected |

### 3.2 Feature (SQLite; LiveKit faked through `Http::fake`)
| ID | Covers |
|---|---|
| VER-BE-01 | Eligibility: owner, assigned provider, ineligible provider (M-1), admin, companion, other user, unclaimed booking |
| VER-BE-02 | `RTC_ENABLED=false`: every RTC route 404; pages identical to LNK behaviour |
| VER-BE-03 | Join: time window, channel, mode (beneficiary only, first join), error codes |
| VER-BE-04 | Grant lifecycle: superseded, activation binding to the browser session, foreign session refused, connect window |
| VER-BE-05 | Admission: cookie, token, origin, revoked grant, ended generation, loopback-only |
| VER-BE-06 | Revocation hooks: cancel, reschedule, reassign, close → generation `ending`, grants revoked, same transaction |
| VER-BE-07 | Re-provisioning after reschedule and reassign (new generation; old one ended) |
| VER-BE-08 | Fallback: R10 blocked until verified; LNK accepts the link only after it; sticky `link` (N-04) |
| VER-BE-09 | LNK guard: `setMeetingLink` refused while the channel is `rtc` |
| VER-BE-10 | Extension end-to-end with the media server faked: confirmed, `not_confirmed` with revert, idempotent `request_id` |
| VER-BE-11 | Capacity: an extension blocks a later hold, confirm, admin create, reschedule and assign that overlap `effective_ends_at + buffer` (D-09-C03, C10) |
| VER-BE-12 | Capacity release: verified early end, revert, unverified end keeps the reservation (D-09-C07) |
| VER-BE-13 | Webhooks: signature failure stores nothing; duplicate id ignored; no booking or result change |
| VER-BE-14 | Independence: meeting events never change booking status or session results (D-06-C09) |
| VER-BE-15 | Audit: admin end and fallback write `audit_logs` without URLs or tokens |
| VER-BE-16 | Enforcer: claims due generations, verifies deletion, retries on failure, keeps `ending` when unverified |
| VER-BE-17 | No secrets: assert no raw token, join id or cookie in DB tables or logs after a full flow |
| VER-BE-18 | **Pinning (N-02):** confirmation with effective default `rtc` creates generation 1 in the same transaction; with `link`, or with the switch off, creates none; both booking paths (`confirm`, `createForBeneficiary`) |
| VER-BE-19 | **Setting toggles (N-02-C06):** link → rtc → link → rtc; each existing booking keeps the channel of its confirmation; external links are never deleted (C07) |
| VER-BE-20 | **Emergency disable and re-enable (N-02, §6.4):** live meeting ended with `rtc_disabled`; pinned bookings show `rtc_unavailable`; bookings confirmed during the outage stay `link` after re-enable; pinned bookings resume `rtc` |
| VER-BE-21 | **Reschedule and reassign under pins:** an `rtc`-pinned booking stays `rtc`; a `link`-pinned booking stays `link`, whatever the current setting |
| VER-BE-22 | **Buffer exactness (N-03):** with a 10-minute buffer and a 15-minute extension, a slot at `effective_end + 9 min` is refused and at `+10 min` allowed; the buffer is not counted twice; extension refused on conflict (`conflict`) |
| VER-BE-23 | **F-01:** a booking closed or cancelled during an extended meeting still blocks capacity until release |
| VER-BE-24 | **Permanent fallback (N-04):** no grant after the claim; link form locked until verified; verification needs two absent reads; no return to RTC after reschedule, reassign or setting change; status, result and `ends_at` unchanged; audit row with actor and reason |
| VER-BE-25 | **F-02:** after a fallback with an accepted extension, both panels show the link until `effective_ends_at`, then hide it; LNK removal hooks unchanged |
| VER-BE-26 | **Tokens (N-05-C11):** no `roomAdmin`, `roomCreate`, `roomList` or recording grants; publish and subscribe absent before activation; TTL bound |
| VER-BE-27 | **Settings card (N-01):** only an active administrator can change it; change audited with reason; switch state read-only; no key, secret or server address in the response or the HTML |
| VER-BE-28 | **`rtc_settings` (C-01-C05 to C08, C10, C12):** the migration creates exactly one row with `link`; a second row is refused (`unique(singleton)`); a non-administrator gets 403/404; a change writes the row and exactly one audit row; a no-op and a `409 stale` write nothing; a forced failure after the update rolls back both writes; no existing booking's channel changes; the table and the response hold no secret |
| VER-BE-29 | **Setting read and failure rules (C-01-C04, C11):** with `RTC_ENABLED` false the setting is not read (a missing table or row does not affect confirmation); with the row missing or invalid, a confirmation is pinned to `link`, logs `rtc_setting_unreadable` with the booking id, and pinned bookings keep their channel; R12 `PUT` gives `503`; a database error on the read, or a failing pin insert, rolls back the whole confirmation (booking stays `held`, no row) |
| VER-BE-30 | **History is not state (C-01-C07):** deleting or editing `meeting_channel_changed` audit rows in a test does not change the effective default; the readiness-page mismatch check (T-26) warns and changes nothing |

### 3.3 Concurrency (MariaDB only, targeted)
| ID | Covers |
|---|---|
| VER-DB-01 | Two parallel `ensure()` calls → one generation (unique `active_booking_id`) |
| VER-DB-02 | Two parallel extensions → one success |
| VER-DB-03 | Extension vs booking hold for the same provider and overlapping time → exactly one succeeds, never both (D-09-C04, C09) |
| VER-DB-04 | Extension vs admin exceptional booking → same as DB-03 (D-09-C10) |
| VER-DB-05 | Extension vs termination → never both |
| VER-DB-06 | Lock-order check: no deadlock across hold, confirm, reschedule and extension under repeated parallel runs |
| VER-DB-07 | Migrations: migrate, rollback, migrate (D-06-C10). **Four migrations** with `--step=4`; re-applying recreates `rtc_settings` with `link` (C-01-C14). On SQLite and MariaDB |
| VER-DB-08 | Two parallel activations of grants for the same role → one live connection (`live_key`) |
| VER-DB-09 | **Confirmation vs setting change (N-02-C08, C-01-C09):** parallel runs on the `rtc_settings` row (shared versus exclusive); each confirmation pins exactly the value valid at its commit order; no deadlock. Also two administrators changing at once: one succeeds, the other gets `409`. Real row locks: MariaDB only; the SQLite run checks the serialized outcome |
| VER-DB-10 | **F-03 locking read:** an extension committed while a confirmation waits on the provider lock is seen by that confirmation |
| VER-DB-11 | **Fallback vs join (N-04-C04):** parallel R10 and R3 → never a grant after the claim |

### 3.4 Integration (local LiveKit, loopback; developer machine)
| ID | Covers |
|---|---|
| VER-IT-01 | Real LiveKit 1.13.11 with `auto_create: false`: create room, join, activate, delete, verify |
| VER-IT-02 | Deadline record write and read-back; agent ends the room at the deadline without ANIS |
| VER-IT-03 | Webhook signatures from the real server verified by ANIS |
| VER-IT-04 | Caddy `forward_auth` to ANIS admission; `/twirp` and admin paths return 404 |

### 3.5 Browser (manual, local; two browsers on one machine, and a phone on LAN where needed)
| ID | Covers |
|---|---|
| VER-FE-01 | Device check: preview, level meter, device switching, permission denial, audio-only |
| VER-FE-02 | Join, audio and video, mute and camera toggles, in-call device switch |
| VER-FE-03 | Countdown from server time; 5- and 1-minute warnings |
| VER-FE-04 | Extension UI (provider) and banner (beneficiary) |
| VER-FE-05 | Reconnection: network off and on, page reload, second tab of the same user |
| VER-FE-06 | End states by reason; no rejoin after the end |
| VER-FE-07 | RTL, responsive (phone, tablet, desktop), keyboard and screen reader basics, reduced motion |

### 3.6 Linux operational (association server; RTC-DEC-21; nine areas)
| ID | LB | Covers |
|---|---|---|
| VER-LNX-01 | LB-01 | From an outside network: 7880, 3306 and the admin paths are unreachable; only the listed ports are open |
| VER-LNX-02 | LB-02 | `key_file` and env file ownership and modes; secrets absent from process lists and logs |
| VER-LNX-05 | LB-05 | NTP synchronised; skew alert fires when forced |
| VER-LNX-06 | LB-06 | Auto-create off; the guard refuses service when it is turned on |
| VER-LNX-07 | LB-07 | Agent and supervisor as systemd services; restart on failure; heartbeat alert (OBS-01 pattern) |
| VER-LNX-08 | — | Resource limits per service; monitoring of CPU, memory and network (D-10-C05, C08) |
| VER-LNX-09 | — | Backup and restore of the database; no resurrection of ended generations; pins preserved |
| VER-LNX-10 | — | Separate secrets per purpose and environment (N-05-C01 to C09); leak-response drill on a test pair |
| VER-LNX-11 | — | Development-team access path from Palestine (N-06-C16, C17): named accounts, allow-listed sources, logging; no access to beneficiary data. **Separate track; not a user test** |

### 3.7 Internet connectivity and TURN
**Primary scenario: Saudi Arabia ↔ Saudi Arabia (N-06-C09, C18).** The earlier v0.1.0 wording "Palestine ↔ Saudi Arabia or two Palestinian ISPs" is corrected by the owner's geographic clarification.

| ID | LB | Covers |
|---|---|---|
| VER-NET-01 | LB-04 | Beneficiary and provider **inside Saudi Arabia** on two independent networks (different carriers, mobile and fixed), audio and video, 30 minutes |
| VER-NET-02 | LB-04 | Reconnection after network loss and a network switch (Wi-Fi ↔ mobile data) on Saudi networks (N-06-C11) |
| VER-NET-03 | LB-03 | Forced relay over TURN/UDP on Saudi networks; relay use confirmed in the ICE statistics (N-06-C10) |
| VER-NET-04 | LB-03 | UDP blocked → TURN/TLS on 5349; relay confirmed. If it fails while 443 is reachable, the result is the trigger for the 443 decision (N-06-C12) |
| VER-NET-05 | — | Measurement record per network: carrier, ICE type chosen (host, srflx or relay), RTT, packet loss and bitrate. **Turns the TURN-TLS inference into evidence** |
| VER-NET-06 | LB-09 | Route observation (traceroute and ICE candidate addresses) for each Saudi test network: whether media and signalling paths stay inside Saudi Arabia. **Evidence for the legal review, not a guarantee** |
| VER-NET-07 | — | **Separate track:** development team in Palestine → association server, for development and authorized demos (N-06-C16). Never counted for VER-NET-01 to 04 |

### 3.8 Failure injection
| ID | Covers |
|---|---|
| VER-FI-01 | ANIS stopped during a session → agent ends it at the deadline; no new joins |
| VER-FI-02 | Agent stopped → ANIS enforcer ends it; alert |
| VER-FI-03 | LiveKit API blocked at the deadline → retry, alert, capacity kept, overrun recorded (RTC-DEC-19) |
| VER-FI-04 | Media-server write fails during extension → revert; session ends at the earlier time |
| VER-FI-05 | Crash between commit and room deletion → enforcer completes on restart |
| VER-FI-06 | Fallback with the media server unreachable → stays blocked, reason shown; reschedule possible (N-04-C11, O-02) |

### 3.9 Operations and manual acceptance
| ID | Covers |
|---|---|
| VER-OPS-01 | LB-10: written procedures; key-compromise exercise (KEY-03 behaviour known and accepted) |
| VER-MAN-01 | Integrated Demo walkthrough with synthetic accounts, on the association server, before any association demo |
| VER-REG-01 | Full regression: booking, LNK and session-result suites on SQLite, then MariaDB once at the RTC-06 closure (testing policy) |

## 4. Acceptance criteria per stage
| Stage | Accepted when |
|---|---|
| RTC-06 Backend | VER-UN, VER-BE (01 to 30) and VER-DB (01 to 11) all pass; RTC05-V01 to V04 (§4A) each shown with evidence; VER-IT-01 to 04 pass locally; VER-REG-01 passes; `RTC_ENABLED=false` default verified; implementation and test report delivered (D-12-C04) |
| RTC-07 Frontend | VER-FE-01 to 07 pass on the supported desktop browsers and one Android and one iOS device; no regression in RTC-06 tests |
| Linux verification | VER-LNX, VER-NET-01 to 04 (Saudi networks) and VER-FI pass on the association server; VER-NET-05 and 06 recorded; VER-NET-07 and VER-LNX-11 recorded separately; LB-01 to LB-07 closed only with this evidence and owner acceptance |
| Integrated Demo | All of the above; VER-MAN-01 passes; association approval for the demo recorded (D-03) |
| RTC MVP | Integrated Demo plus screen sharing (RTC-FR-22) tests, RTC-OUT-10, monitoring, and the compatibility matrix (RTC-DEC-10) |
| Production readiness | MVP plus load test, security acceptance (RTC-10), LB-08 to LB-10 closed, legal and association approvals |

The existing acceptance criteria RTC-AC-01 to 21 map to these tests in [ANIS-RTC-005-SCOPE-TRACEABILITY.md](ANIS-RTC-005-SCOPE-TRACEABILITY.md) §5.

## 4A. Mandatory verification requirements for RTC-06 acceptance (owner, 2026-12-10)
Set by the owner with the final acceptance of RTC-05 («ANIS — RTC-05 Official Documentation Registration Authorization»). **These are future verification requirements, not results:** nothing here has been run, and none is PASS. RTC-06 is not accepted until each is shown with evidence.

| ID | Requirement (owner) | Covered by | Evidence expected at RTC-06 |
|---|---|---|---|
| RTC05-V01 | Prove that the `singleton` constraint prevents more than one valid setting row | VER-BE-28; [database](ANIS-RTC-005-DATABASE.md) §3.4 | A second insert, through the model and as a raw insert, is refused by `unique(singleton)` on SQLite and MariaDB; the table holds exactly one row after migrate, rollback and migrate |
| RTC05-V02 | Verify the lock order and the safety of concurrent transactions, especially on MariaDB, and handle possible deadlocks | VER-DB-09; database §5.1 (step 6a) | Parallel confirmations and setting changes on MariaDB with real row locks: no deadlock in the documented order; each confirmation pins the value valid at its commit order; if MariaDB still reports a deadlock, the transaction rolls back whole and the outcome is recorded, not hidden |
| RTC05-V03 | Prove that the second concurrent administrative request is refused with `409`, and that the lock alone is not taken as enough for this | VER-DB-09, VER-BE-28; [contracts](ANIS-RTC-005-CONTRACTS.md) R12 | Two administrators submit the same `expected_current`: one succeeds and the other gets `409 stale` with no row and no audit write. The test shows the refusal comes from the `expected_current` comparison made under the lock; a run without that comparison must fail the test |
| RTC05-V04 | Verify that migration rollback is safe and that existing meeting-channel pins are not lost | VER-DB-07; database §7 | Rollback `--step=4` and re-apply on SQLite and MariaDB, with the setting reset (O-05) shown. **Open point for RTC-06:** the rollback in database §7 drops `booking_rtc_sessions`, which holds the pins, so as written a rollback loses them. RTC-06 must show how V04 is met before acceptance (for example a pre-rollback check or export of pins), and bring that choice to the owner; this document does not decide it. No pin may be lost or changed silently |

## 5. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | VER-BE-18 to 27 (pinning, toggles, emergency disable, buffer exactness, F-01, permanent fallback, F-02, tokens, settings card); VER-DB-09 to 11; VER-LNX-10, 11; VER-FI-06; Internet tests refocused on Saudi ↔ Saudi with VER-NET-06 (route) and VER-NET-07 (developer track) |
| 0.2.1 | 2026-12-10 | C-01: VER-BE-28 to 30 (`rtc_settings`, read and failure rules, history is not state); VER-DB-07 four migrations; VER-DB-09 on the setting row and two administrators. Nothing run |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change; new §4A records RTC05-V01 to V04 as RTC-06 acceptance requirements (not run); the RTC-06 row in §4 now names VER-BE 01 to 30 (it still said 01 to 27 after C-01 added 28 to 30) and §4A |
