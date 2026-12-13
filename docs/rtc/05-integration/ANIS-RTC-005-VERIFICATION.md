# ANIS-RTC-005 — Verification and Acceptance Plan (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005-VERIFICATION.md` |
| Version | 0.3.9 |
| Date | 2026-12-11 |
| Basis | D-06-C08, D-09-C09, D-12-C04/C05/C09, D-14-C10, N-01 to N-06, geographic clarification (2026-12-10); LB-01 to LB-10 (RTC-DEC-23); RTC-04 test matrix (140 tests: 126 PASS, 12 PARTIAL, 2 FAIL); ANIS testing policy (targeted tests first; full MariaDB at major closures; no parallel suites) |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; 0.2.2 records the acceptance and 0.2.3 adds the open observations of §4B. Nothing in §1 to §4A has changed |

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
## 4B. Open observations from the RTC-06 group reviews (owner, 2026-12-11)
Recorded by the owner with the conditional acceptance of the second implementation group («ANIS — RTC-06 Group 2 Acceptance & Group 3 Authorization»). **Open requirements, not results:** none is closed without verification evidence, and RTC-06 is not accepted while any is open.

| ID | Requirement (owner) | Context | Evidence expected |
|---|---|---|---|
| RTC-G2-OBS-01 | Prove that the original provider's capacity cannot be lost on a reschedule or reassignment while a meeting is active or its end is unverified, including concurrent cases and time boundaries | The hook of a reschedule or reassignment claims the generation's end, and its hold counts against the booking's current time and provider. Both operations refuse a booking whose start has passed, and a room is created only from the start time | Tests on the boundary minutes around the start and in parallel on MariaDB, showing that no reschedule or reassignment releases or moves the original provider's capacity while a room may exist |
| RTC-G2-OBS-02 | Assess the effect of bookings that hold capacity on the least-busy provider choice, within the completion of B7 | `leastBusy()` counts active bookings only; a booking closed or cancelled during a meeting that still holds capacity (F-01) blocks time but is not counted | A decision with its reasoning, and tests of the chosen behaviour |
| RTC-G2-OBS-03 | Verify the lifecycle of the rollback named lock: its release on failure or on a lost connection, and the recovery procedure after a partial rollback | `RtcRollbackGuard` holds a MariaDB named lock across the four `down()` calls; DDL is not atomic (V04-C03, C04 PARTIAL) | Tests for release on refusal, on an exception and on a closed connection; a written recovery procedure for a partial rollback, verified on the test database |

## 4C. Evidence from RTC-06 group 3 (2026-12-11; not yet accepted by the owner)
**Scope of this evidence:** ANIS code with an in-memory media server (`tests/Support/FakeRtcProvider.php`) whose tokens are signed and checked by the real `LiveKitProvider` code. **No real LiveKit, Caddy or TURN was run.** Nothing below closes a criterion that needs the media path (REPLAY-02 FAIL, SPK-17 FAIL, SPK-15 PARTIAL, LB-01 to LB-10, VER-INT, VER-LNX, VER-NET stay as they were).

| Item | Status after group 3 | Evidence |
|---|---|---|
| CT-01-C01 to C12 | Implemented; tested at code level | `RtcJoinFlowTest` (SQLite): cookie attributes and no `Domain`, single use, 31 s → `410`, wrong origins incl. `null` and look-alike hosts, wrong host, preflight, GET `405`, code in URL ignored, wrong nonce, another grant's code, another browser session, eligibility change and booking close between issue and exchange. `RtcConcurrencyTest` (MariaDB): one code in three parallel processes → exactly one cookie |
| CT-01-C13 | Implemented | Three configured host names, distinct and under one parent, else every RTC route `404`. No name adopted; no DNS change |
| F-01 (real service) | Tested at code level | Close during an extended meeting keeps the extended time and buffer held (SQLite); extend vs close in parallel, three rounds (MariaDB): either extended and held, or ended and not extended |
| F-03 | Tested at code level | Capacity races (hold, staff booking vs extension) now run the real `RtcExtension` on MariaDB: no double booking, no deadlock |
| VER-DB-02 | Tested (MariaDB) | Two parallel extensions → one `extended`, one `already_extended`, one accepted event |
| VER-DB-08 | Tested (MariaDB) | Two activations of the same role → one `live_key` |
| RTC05-V02 | Extended, still **PARTIAL** | Mixed extension, staff booking, hold and close in parallel, three rounds: no deadlock reported. Not a load test; V02 needs the owner's review |
| RTC05-V04 | **Open** (unchanged) | No change in group 3 |
| Room name and the deadline agent | Checked | `room_name` is 32 hex characters, so `room_name-g<n>` has one suffix, at most 44 characters, and matches the agent's `/-g(\d+)$/`. Test: `^[0-9a-f]{32}-g1$` |
| `request_id` in event detail | Contract conflict resolved | Contracts §3.4 needs it; Database §3.3 allow-list did not list it. Added to the allow-list (Database 0.3.0) |

**RTC-G2-OBS-01 — evidence, proposed for closure by the owner:**
- `BookingAdmin` refuses reschedule, reassignment and cancellation with `started` from `starts_at`, under the booking lock; a room is created only by a join at or after `starts_at` (join refuses `too_early` before).
- Test at 1 s before the start: join refused; reassignment ends the generation immediately with no room (`room_created_at` null).
- Test after the start, joined and extended: reschedule, reassign and cancel all refused `started`; time, provider, generation and held capacity unchanged.
- The parallel case is the existing MariaDB test of a reschedule racing a confirmation (group 2) plus extend vs close above. A reschedule racing a join at exactly `starts_at` was not run in parallel; both decide under the booking row lock.

**RTC-G2-OBS-02 — decision and evidence:** `leastBusy()` keeps counting active bookings only. Reason: it orders providers who are already free; whether a provider is free is decided only by `freeProviders()`, which does see held capacity. Counting a held booking would change the fairness order for a meeting that no longer exists as a booking. Test: a provider with only a held (closed, extended) meeting is blocked over the held time and still counts zero bookings in `leastBusy()`. The reasoning is in the method's PHPDoc. **For the owner to accept or change.**

**RTC-G2-OBS-03 — evidence and recovery procedure:**
- Tested on MariaDB in a separate process holding the named lock: (a) the process ends after an exception → lock free; (b) the process is killed (lost connection) → lock free within 10 s; afterwards the setting can change again. Release on a refused rollback is covered by the group 2 rollback tests.
- **Recovery after a partial rollback** (a failure between two drops): 1. confirm no rollback runs (`SELECT IS_USED_LOCK('anis_rtc_rollback:<database>')` is null); 2. `php artisan migrate:status` shows which RTC migrations are still applied; 3. run `php artisan migrate` to re-create the dropped tables (they were empty, because the guard refused any rollback with data); 4. check the `rtc_settings` row is `link`. **Not yet verified by an injected failure between two drops**, so OBS-03 stays **PARTIAL**.

**Owner review of group 3 (2026-12-11, «ANIS — RTC-06 Group 3 Acceptance & Group 4 Authorization"):** accepted at the level of code and tests (B2, B6, B7, CT-01 staged, F-01 and F-03 with the simulated media server, room name, the amend, `request_id`). Status after the review:
- OBS-01 **PARTIAL** until a join racing a reschedule or reassignment at the start boundary is tested.
- OBS-02 **closed** within its scope (the `leastBusy` / `freeProviders` separation is accepted).
- OBS-03 **PARTIAL** until recovery after a real failure during a rollback is tested.
- V02 and V04 **PARTIAL**.
- CT-01-C04 final verification **open**: holding the code and the nonce together is not by itself independent proof of the original browser session.
- **New requirement:** verify that no media can be published or received before R4 succeeds (needs the real media server).
- `admission_hash` accepted on condition that the exchange state and the admission state are kept apart. Evidence: `test_the_exchange_state_and_the_admission_state_never_stand_for_each_other` (the code, join id or nonce never admit before the exchange; after it the cookie is not accepted as a code and the spent code is not accepted as a cookie). The separation is cryptographic: the exchange form is an HMAC with the application key that no cookie hash can equal without a SHA-256 preimage.

**Amendment of the group 2 commit (documented at the owner's request):** the commit message of group 2 was corrected once with `git commit --amend` (reflog: `9476b5a` → `85dbc24`). Both commits have the same tree `ec8a445ae7870cf300f78af851a0f7d3251d3b72` and the same parent `a444ff5`, so the content did not change. No further amend was made.

## 4D. Evidence from RTC-06 group 4, B8 and B9 (2026-12-11; not yet accepted by the owner)
**Scope:** ANIS code with the simulated media server and webhooks signed in the tests with the test key pair. **No real LiveKit, Caddy, deadline agent or TURN was run**; every criterion that needs the media path stays open.

| Item | Status after group 4 | Evidence |
|---|---|---|
| VER-BE-25, F-02 (B8) | Implemented; tested at code level | `MeetingDisplayEndTest`: after a switch to the external link with an accepted extension, the provider dashboard and both beneficiary pages show the link until `effective_ends_at` and hide it from that second; without an extension, after a time change, or for other end reasons the end stays `ends_at`; the list scopes follow the same end; cancellation still removes the link. `ends_at` never changes. The switch itself (R10) is B10 |
| VER-BE-16, enforcer (B9) | Implemented; tested at code level | `RtcEnforcerTest`: claim exactly at the effective end (extended end when extended); end only after the room is verified absent; unverified → stays `ending`, capacity held, `end_unverified` with attempt and overrun, critical log at most every 10 s, ended once the media server answers; booking-change ends closed by the enforcer with early release; a switch to the link needs two absent reads ≥ 2 s apart and keeps capacity until its effective end; `RTC_ENABLED=false` ends live meetings and keeps every pin; deadline record reconciled with a higher sequence; an extension left `pending` by a crash is confirmed after 30 s, one in flight is left alone (VER-FI-05 at code level); the sweep removes unknown identities, copied joins and connections not activated in time |
| No revival after the end | Implemented; tested | A join after a deadline end returns `ended` and creates no generation; only a reschedule or reassignment provisions a new one (`RtcJoin::REPROVISIONED_AFTER`) |
| VER-BE-13, webhooks (B9) | Implemented; tested at code level | `RtcWebhookTest`: wrong key, wrong issuer, expired, wrong body hash, no signature → `401` and nothing stored; malformed → `422`; duplicate id stored once; loopback only; off with the switch; an event of an earlier generation or older than its generation has no effect; `room_finished` ends an `ending` meeting only through the verified close |
| VER-BE-14 | Tested | Enforcer and webhooks change no booking row and record no session result |
| VER-UN-06 | Implemented; tested | Unknown keys dropped; e-mail, JWT-shaped and secret-length values dropped |
| Real row locks (MariaDB) | Tested | Three enforcers at once → one claim, one verified end; enforcer vs closing the booking at the deadline, three rounds → one claim, no deadlock; one webhook delivered three times in parallel → stored once |
| RTC-G2-OBS-01 | Boundary race tested; proposed for closure by the owner | MariaDB, eight rounds of a provider join racing a reschedule or a reassignment with each process's clock crossing `starts_at` during the race. Observed both orders: the change first (join `too_early` or `not_found`, no grant, no room) and the join first (change refused `started`, time and provider unchanged). Never both. The interleaving "join phase 1, then the change, then join phase 2" was not observed; by design phase 2 refuses it (`media_unavailable`) and the room it may have created has no grant and carries the old deadline record |
| Full SQLite suite | Ran | One failure found and fixed: the CSRF guard test listing the routes allowed to skip CSRF did not include the RTC routes added in group 3 (already committed in `6c4f70f`), and the R13 preflight route had no name. Now named and listed |

**Still open:** CT-01-C04 final verification; media blocked before R4 (needs the real media server); OBS-03 recovery after a real failure during a rollback; V02 and V04 PARTIAL; REPLAY-02, SPK-17, SPK-15; LB-01 to LB-10; the enforcer's timing against a real deadline agent and LiveKit (VER-FI-01 to 05 on Linux).

## 4E. Evidence from RTC-06 group 5, B10 and B11 (2026-12-11; not yet accepted by the owner)
**Two kinds of evidence, kept apart:**
- **(S) Simulated:** ANIS code with the in-memory media server, on SQLite and on the isolated MariaDB.
- **(L) Real local:** `RtcLiveKitIntegrationTest` against a real LiveKit 1.13.11 (`auto_create: false`, loopback only), the RTC-04 Caddy and deadline-agent binaries run **unchanged** from their folder with **new test keys** in a separate folder, and the isolated MariaDB.

**Limits of (L):**
- Windows only.
- No browser, no media track, no TURN, no Internet path.
- Participants connect over the real signalling WebSocket but do not complete ICE.

(L) does not replace VER-LNX, VER-NET or VER-BR. The test is skipped unless the `RTC_IT_*` variables and MariaDB are present.

| Item | Kind | Status | Evidence |
|---|---|---|---|
| B10, R10 permanent switch (N-04) | S | Implemented; tested | `RtcFallbackTest`: <ul><li>the link form opens only after two absent reads ≥ 2 s apart;</li><li>a repeated R10 never ends or audits twice;</li><li>`end_unverified` blocks the link (`409`);</li><li>after the switch, R3 and R7 refuse `switched_to_link`, and no return to RTC is possible;</li><li>with RTC off, a pinned booking can still be switched;</li><li>`already_link` and `meeting_over` are refused;</li><li>the R11 card carries no identity.</li></ul> |
| VER-BE-08 | S + L | **PASS** (code); real media path at local level | (S) as above. (L) `it05`: <ul><li>the switch claims the meeting;</li><li>the real room is deleted and the real connection closed;</li><li>`verified` is set only after the second absent read on the real server;</li><li>a later join is refused.</li></ul> |
| F-02, final through the real switch path | S | **PASS** at code level | `RtcFallbackTest`: <ul><li>an accepted extension, then R10 at 07:05;</li><li>the link is shown until 07:15 and hidden from 07:15;</li><li>capacity is held until 07:15 and released then;</li><li>`ends_at` is unchanged.</li></ul> |
| VER-DB-11, switch vs join (N-04-C04) | S (MariaDB) | **PASS** after a fix | <ul><li>Six rounds of R10 and R3 in parallel: never a grant left unrevoked after the claim, and each meeting ended `switched_to_link`.</li><li>**Defect found and fixed:** the latest generation was read without a lock inside the join's transaction, so under REPEATABLE READ a join waiting behind the switch wrote over its claim, leaving `live` with `switched_to_link` (a lost update).</li><li>Fixed with `FOR UPDATE` in `RtcJoin::admitted()` and in the switch (DATABASE 0.3.2 §5.4).</li><li>The same exposure existed for a cancel or reschedule racing a join (group 3 code).</li><li>There is no deterministic reproduction without a production hook; the race failed before the fix and passes after it.</li></ul> |
| R1, R2, R6, R9, R11 (B11) | S | Implemented; tested | <ul><li>`RtcMeetingStateTest`: R2 per role and channel, with the extension offer for the provider only, and `404` while off or for a stranger;</li><li>R6 revokes only the caller's grants (`left`), and a second call returns `left: false`;</li><li>R1 sends `no-store` and `no-referrer`.</li><li>R9 is in `RtcFallbackTest`.</li></ul> |
| VER-IT-01, media withheld before R4 | L | **PASS** at the media-server permission level | <ul><li>Room created with no auto-create.</li><li>After connecting with the R3 token, the real server lists the participant with `canPublish`, `canSubscribe` and `canPublishData` all false.</li><li>After R4 with the real connection id, publish and subscribe are granted.</li><li>An administrative end is verified absent on the real server, and the real WebSocket is closed by the server.</li><li>The same token cannot bring the room back.</li></ul>A real browser attempting to publish before R4 is **not run** (VER-BR, RTC-07) |
| VER-IT-02, deadline record and agent | L | **PASS** locally | <ul><li>The signed record is read back from the real room metadata and checked by `DeadlineRecord::verify`.</li><li>The RTC-04 agent, unchanged and with only its own test keys, deleted the room at its deadline, not before it.</li><li>ANIS's enforcer then recorded `ended` / `deadline` without a further delete.</li></ul>Agent supervision as a service is **not verified** (VER-LNX-07) |
| VER-IT-03, real webhooks | L | **PASS** (two event kinds) | <ul><li>`room_started` and `room_finished`, signed by the real server, are verified and stored.</li><li>The same delivery a second time is `duplicate`.</li><li>One changed body byte is `invalid`.</li><li>No identity reaches the stored rows.</li></ul>`participant_joined` is not sent without ICE completing (needs a real client) |
| VER-IT-04, Caddy `forward_auth`, token reuse | L | **PASS** locally (plain HTTP on loopback) | <ul><li>R13 over real HTTP through Caddy: a wrong nonce gives `404` with no cookie; the right one sets the admission cookie; the same code a second time gives `404`.</li><li>Signalling without the cookie gives `401`; from a foreign Origin, `403`. Nothing reaches the room.</li><li>With the cookie the connection is admitted, still without media.</li><li>After R6, the same token and cookie are refused (`403`, `revoked`).</li><li>`/twirp`, `/internal` and `/webhooks` give `404` through Caddy.</li><li>Refusals are logged as `exchange_mismatch`, `admission_cookie_missing`, `origin_mismatch` and `revoked`.</li></ul>TLS, the public host names and LB-01 are **not verified** |
| RTC-G2-OBS-03, recovery after a partial rollback | S (MariaDB) | Tested; **proposed for closure** | <ul><li>A real failure between two drops: an open transaction holds a metadata lock on `rtc_join_grants` while `migrate:rollback --step 4` runs with `lock_wait_timeout = 5`.</li><li>The rollback, allowed by the guard (RTC off, no generation, grant or event), dropped `rtc_session_events` and then failed on `rtc_join_grants` with the database's own lock-wait timeout, leaving events [absent], grants, sessions and settings [present].</li><li>The named rollback lock was released, and the setting row (value and `updated_at`) was unchanged.</li><li>`migrate` restored the schema; a full rollback and `migrate` then gave the default setting `link`.</li><li>The guard was not bypassed: the failure came from the database itself.</li></ul> |
| RTC05-V04 | S (MariaDB + SQLite) | **PARTIAL** (recovery evidence added) | <ul><li>Rollback `--step=4` and re-apply (group 2), plus recovery after a failed rollback (above).</li><li>No pin can be lost: `RtcRollbackGuard` refuses the rollback before any drop while a generation (pin), grant or event exists, the default is `rtc`, or RTC is on (group 2 tests).</li><li>Still open from the guard's own limits: the four drops are not one atomic step (V04-C03, C04), and there is no exceptional-rollback path (V04-C07 to C09, by the owner's instruction).</li></ul> |
| RTC05-V02 | S (MariaDB) | **PARTIAL** (evidence extended) | <ul><li>New races (switch vs join, rollback vs open transaction) report no deadlock.</li><li>One lost update was found and fixed (VER-DB-11).</li><li>Not a load test.</li></ul> |
| CT-01-C04 | L | **Open** | <ul><li>Through Caddy: the code works once only, with the right nonce, and from the ANIS origin.</li><li>Independent proof of the original browser session still needs a real browser (VER-BR).</li></ul> |

**Regression (VER-REG-01, group 5 tree):**
- **Full suite on MariaDB:** 2049 tests, 2036 passed, 12 skipped, 1 failed.
  - The failure was the staff route inventory in `BookingAdminHttpTest`, which expects 20 routes and now found 23 (R9 to R11 added).
  - The middleware and refusal checks of the same test already passed for the three new routes.
  - The count was updated, and the test then passed on MariaDB and SQLite.
- **Full suite on SQLite after the fix:** 2049 tests, 1899 passed, 150 skipped, 0 failed.
- **Real local integration** (`RtcLiveKitIntegrationTest`, MariaDB): 5/5 passed, 93 assertions.
- Pint passed.

**Unchanged:** REPLAY-02 and SPK-17 **FAIL**, SPK-15 **PARTIAL** (RTC-04, Linux and real devices); LB-01 to LB-10; VER-LNX, VER-NET, VER-FI-01 to 05 on Linux.

## 4F. RTC-06 final acceptance (2026-12-11; accepted by the owner with documented limitations)
The owner accepted group 5 at implementation level («ANIS — RTC-06 Final Acceptance Preparation»): B10, B11, the full SQLite run, the five real local LiveKit tests within their limits, F-01 to F-03 at backend level, V01, V03, OBS-03 closed within the tested recovery (not a closure of V04), OBS-01 and OBS-02 closed, and `switched_to_link` as the response for a booking switched permanently (CONTRACTS §3.6 unified). This section records the limited final verification. **A successful recovery after a partial rollback is not evidence that the rollback is atomic.**

### VER-DB-11, focused evidence
| Evidence | Result |
|---|---|
| Deterministic interleaving (`test_a_join_whose_second_transaction_waits_behind_the_switch_sees_its_claim`, MariaDB) | <ul><li>The join's first transaction passes, then the join waits inside the media call of the **fake** media server (a pause file in `FakeRtcProvider`; no ANIS code changed).</li><li>The real switch (`BookingAdmin::switchToLink`) claims the meeting in a transaction the test holds open.</li><li>The join's second transaction takes its snapshot (the plain read of the booking) and waits on the rows the switch holds; the claim then commits.</li><li>Result: the join is refused `switched_to_link`, the generation stays `ending` / `switched_to_link`, no grant exists, one audit entry.</li></ul> |
| Negative control | With `lockForUpdate()` removed from the generation read in `RtcJoin::admitted()` (local, temporary, restored and checked by `git diff`), the same test fails: the join returns `ok` after the claim, the lost update. With the fix it passes |
| Parallel rounds | Six rounds of R10 and R3 in parallel, all `switched_to_link` (§4E) |

**Status: PASS** (MariaDB, simulated media server).

### Defect found during the final verification: RTC06-FA-01 (fixed, for the owner's review)
- **Found by:** VER-DB-01 on MariaDB (`test_two_first_joins_after_a_reschedule_provision_one_new_generation`, new: provider and beneficiary make their first joins in parallel after a reschedule, three rounds).
- **Defect:** the first join after a reschedule, reassignment or other change that provisions a new generation failed with a `TypeError` (HTTP 500). `RtcProvisioner::ensure()` returned the newly saved generation without the column defaults (`extended_seconds`, `deadline_seq`), and the join wrote the deadline record from that same instance. Not a concurrency defect: one join alone failed, on SQLite too. No test covered a join through a new generation.
- **Fix:** the new generation sets both column defaults (0) explicitly. No schema change.
- **Tests:**
  - new SQLite test `test_the_first_join_after_a_reschedule_opens_the_next_generation`: failed before the fix (the same `TypeError`), passes after it;
  - VER-DB-01 on MariaDB: passes, one new generation and two grants in each of three rounds.

### Regression runs (2026-12-11)
| Run | Tree | Result |
|---|---|---|
| Full suite, MariaDB | After the route-count fix, the VER-DB-11 deterministic test and the fake-server pause; before the RTC06-FA-01 fix and the VER-DB-01 and deadlock tests | 2050 tests: 2038 passed, 12 skipped, 0 failed (159,513 assertions) |
| VER-DB-01 and the real-deadlock test, MariaDB | Final | 2 passed |
| `tests/Feature/Rtc`, MariaDB | Final | 157 tests: 152 passed, 5 skipped, 0 failed |
| `tests/Feature/Rtc` and `tests/Feature/Booking`, SQLite | Final | 429 tests: 344 passed, 85 skipped (MariaDB-only and real LiveKit), 0 failed |

| **Full suite, MariaDB (owner's evidence of record)** | **Final: after the RTC06-FA-01 fix and the three new tests** | **2053 tests: 2041 passed, 12 skipped, 0 failed (159,558 assertions)** |

The first full run is not evidence for the final tree (owner, 2026-12-11).

**Targeted runs after the owner's decisions (2026-12-11; tests only, no production code changed since the run of record):**
| Run | Engine | Result |
|---|---|---|
| New V02 test `MeetingSettingsTest::test_a_deadlock_on_every_attempt_rolls_back_whole_and_is_reported_not_hidden` | SQLite and MariaDB | Passed on both |
| New C11 test `RtcMigrationTest::test_a_rollback_that_fails_after_a_drop_is_recovered_with_nothing_lost` | SQLite and MariaDB | Passed on both |
| `MeetingSettingsTest`, whole file | SQLite / MariaDB | 13 passed / 13 passed (75 assertions each) |
| `RtcMigrationTest`, whole file | SQLite / MariaDB | 11 passed / 11 passed (80 assertions each) |
| **`RtcLiveKitIntegrationTest` IT-01 to IT-05, rerun on the final tree** (owner: the earlier run is not relied on) | MariaDB with the real local LiveKit 1.13.11, Caddy and the RTC-04 agent (same setup and limits as §4E) | **5 passed, 0 skipped, 90 assertions** |

The full MariaDB suite was not rerun (owner, 2026-12-11): production code is unchanged since the run of record; only two tests were added.

**The 12 skipped tests of the final MariaDB run** (listed by JUnit over the files that skip on MariaDB):
| Test | Reason | Origin |
|---|---|---|
| `CatalogLockWaitTest::test_nothing_is_set_on_sqlite` | SQLite only | Earlier phase, accepted before RTC |
| `LockWaitTest::test_nothing_is_set_on_sqlite` | SQLite only | Earlier phase, accepted before RTC |
| `CatalogFailureTest::test_an_integrity_error_raised_by_the_engine_stays_a_server_error` | Uses an SQLite trigger; on MariaDB a trigger (DDL) would commit the test transaction | Earlier phase, accepted before RTC |
| `CatalogFailureTest::test_errors_in_the_data_or_the_code_stay_server_errors`, three SQLite data sets | SQLite error codes | Earlier phase, accepted before RTC |
| `DemoSeedGuardTest::test_refuses_a_link_to_another_file` | This Windows account cannot create symbolic links | Earlier phase, accepted before RTC |
| `RtcLiveKitIntegrationTest`, IT-01 to IT-05 | Need the local LiveKit stack (`RTC_IT_*`), not started in the full run | New in group 5. Run separately against real local LiveKit: accepted by the owner (§4E), then rerun on the final tree, 5 passed (above) |

On SQLite, the other skips are the MariaDB-only concurrency files (whole files, by design) and the same LiveKit tests.

### RTC05-V02 evidence matrix (owner, 2026-12-11: before any final PASS)
Requirement (§4A, verbatim): «Verify the lock order and the safety of concurrent transactions, especially on MariaDB, and handle possible deadlocks». Expected evidence (verbatim): «Parallel confirmations and setting changes on MariaDB with real row locks: no deadlock in the documented order; each confirmation pins the value valid at its commit order; if MariaDB still reports a deadlock, the transaction rolls back whole and the outcome is recorded, not hidden». Every test below is in `RtcConcurrencyTest`, runs on the isolated MariaDB (InnoDB, REPEATABLE READ) with separate worker processes, and fails on any worker error, deadlocks included.

| # | Clause | Test(s) | What the test asserts | Limits | Proposed |
|---|---|---|---|---|---|
| 1 | The lock order (database §5.1, step 6a: the setting row before the pin) | `test_a_change_waits_for_a_confirmation_holding_the_row`; `test_a_confirmation_waiting_on_a_change_pins_the_value_that_change_commits` | Each waits on the named resource, checked in `information_schema.PROCESSLIST` (`waitForQuery`), so the order is observed in the database, not inferred from the result | Only the setting and pin step. The order of the other locks is covered by the capacity, extension, join and switch races (groups 3 to 5) | PASS |
| 2 | Parallel confirmations and setting changes, real row locks | `test_confirmations_racing_a_change_never_deadlock_and_each_is_confirmed_once`; `test_many_confirmations_and_two_changes_in_parallel_stay_consistent` (five confirmations and two changes) | Every confirmation is confirmed once; audit entries equal the changes; one setting row; the final value is the last audited | Parallel on one machine; not a load test | PASS |
| 3 | No deadlock in the documented order | The tests of rows 1 and 2, and every other MariaDB race in the file | No worker reports an error; a deadlock would fail the test | Within the tested combinations; not exhaustive | PASS (within the tested combinations) |
| 4 | Each confirmation pins the value valid at its commit order | `test_a_confirmation_waiting_on_a_change_pins_the_value_that_change_commits` (both ways: to `rtc` pins, to `link` does not); `test_a_change_waits_for_a_confirmation_holding_the_row` (the confirmation reads the earlier value) | The pin equals the value committed before the confirmation's lock was granted | — | PASS |
| 5 | A deadlock that MariaDB still reports rolls back whole | `test_a_real_deadlock_rolls_the_change_back_whole_and_its_retry_records_one_outcome` | `Innodb_deadlocks` rises by exactly 1; the waiting session gets its lock in under 5 s (from the rollback, not a timeout); no change and no audit entry of the victim remains while the other transaction is open | One deadlock shape, made on purpose; the victim is a setting change | PASS |
| 6 | The outcome is recorded, not hidden | Same test; and `MeetingSettingsTest::test_a_deadlock_on_every_attempt_rolls_back_whole_and_is_reported_not_hidden` (SQLite and MariaDB) | Retry succeeds: one change and one audit entry; the setting is `rtc`. Deadlock on every attempt: exactly three attempts; the setting is unchanged and no audit entry exists (the entry written before the failing update was rolled back with it); the `QueryException` (1213) is reported to the exception handler; the response is HTTP 500 | The persistent failure is **simulated**: each attempt's update raises MariaDB error 1213 through a hook on the test connection; three real deadlocks in a row cannot be produced deterministically. The real deadlock and its rollback are row 5 | PASS |

**Resolution of the two notes of row 6 (owner, 2026-12-11):**
- **The deadlock is not logged when the retry succeeds:** not required. The criterion asks that «the outcome» be recorded; the outcome is the transaction's result, recorded as one change and one audit entry. MariaDB itself counts the deadlock (`Innodb_deadlocks`). No production code was changed.
- **Failure after three attempts:** part of the criterion, because then the outcome is the failure. Proven by the new test above, on the current code; no production code was changed.

**Overall status: PASS for RTC-06** (evidence complete for every clause; final acceptance is the owner's). A load test is not part of V02's criterion; it belongs to production readiness (§4).

#### Earlier summary (superseded by the matrix above)
| Part of the criterion | Evidence | Status |
|---|---|---|
| Parallel confirmations and setting changes on MariaDB with real row locks | `RtcConcurrencyTest`: a confirmation waiting on a change; a change waiting on a confirmation; confirmations racing a change; five confirmations and two changes in parallel | PASS |
| No deadlock in the documented order | Every MariaDB race fails on any worker error, deadlocks included: the setting races above, and the capacity, extension, enforcer, webhook, switch and rollback races of groups 3 to 5. None reported a deadlock | PASS (within the tested combinations) |
| Each confirmation pins the value valid at its commit order | Deterministic both ways: a confirmation that waited on a change to `rtc` pins, one that waited on a change to `link` does not; a change waits for a confirmation holding the row, which reads the earlier value | PASS |
| A deadlock, if MariaDB still reports one, rolls back whole and the outcome is recorded, not hidden | `test_a_real_deadlock_rolls_the_change_back_whole_and_its_retry_records_one_outcome`: a real deadlock is made against a setting change (MariaDB's `Innodb_deadlocks` rises by one). The change is the victim: no change or audit entry of it remains, and the waiting session gets its lock from the rollback, not from a timeout. The change's transaction is retried whole (`DB::transaction(..., 3)`) and records one change and one audit entry | PASS, with a note |

**Note:** when the retry succeeds, the deadlock itself is not logged. Only the final outcome is recorded. After three failed attempts the exception reaches the error handler, which reports it; that path was not injected. A load test is not part of V02's criterion: it belongs to production readiness (§4). **Proposed status: PASS for RTC-06**, for the owner to decide.

### RTC05-V04, conditions V04-C01 to C12 (owner, «Option C modified»)
| Condition | Evidence | Status |
|---|---|---|
| C01 Refuse the default rollback while RTC data must be kept | `RtcRollbackGuard`: refused while any generation, grant or event exists. `RtcMigrationTest` (SQLite and MariaDB) | PASS |
| C02 Refuse with an active meeting or an unverified end | Refused while a generation is not `ended` or has no `end_verified_at` | PASS |
| C03 Check before dropping any table, to prevent a partial rollback | The first `down()` checks all four tables, so a **refused** rollback drops nothing (tested). A rollback that passes the check and then fails (each drop is committed on its own, on SQLite as on MariaDB) is still partial: tested on both engines, recovered with nothing lost (C11) | **PARTIAL — Accepted Limitation** (owner decision, 2026-12-11; Option B; see below). Not PASS |
| C04 Protect the check from concurrency with new bookings or sessions | MariaDB: the check waits for a pin being written and then refuses; during a rollback the setting cannot change, a second rollback is refused, and a process with an older `RTC_ENABLED=true` pins nothing; a rollback waiting on a change to `rtc` refuses; the named lock is released on failure or a killed process. SQLite has no named locks: the per-drop check only (SQLite is not the production engine) | PASS (MariaDB) |
| C05 No booking loses its meeting-channel pin | Refused while any generation row (pin) exists | PASS |
| C06 Disable with `RTC_ENABLED`, not by dropping tables | Refused while `RTC_ENABLED` is true; with the switch off, live meetings end and every pin is kept (`RtcEnforcerTest`) | PASS |
| C07 Independent approval for an exceptional rollback | No exceptional path exists (owner: no exceptional rollback). No flag or option bypasses the guard | **Not applicable to this release under amendment V04-A1** (owner, 2026-12-11). Not implemented, not PASS; binding on any future exceptional path |
| C08 Safe export of data and relations before an exceptional rollback | As C07 | **Not applicable to this release under V04-A1**. Not implemented, not PASS |
| C09 Restore and integrity verified before an exceptional rollback | As C07 | **Not applicable to this release under V04-A1**. Not implemented, not PASS |
| C10 RTC bookings never become LNK through data loss | Pins cannot be dropped while they exist (C05) | PASS |
| C11 Rollback, failure and recovery tested on SQLite and MariaDB | Rollback and re-apply: both engines (group 2). Failure and recovery: <ul><li>MariaDB, a real failure from the database before a drop (lock-wait timeout, `RtcConcurrencyTest`), recovered by `migrate`;</li><li>SQLite and MariaDB, an injected failure right after a drop and before its migration record is removed (`RtcMigrationTest::test_a_rollback_that_fails_after_a_drop_is_recovered_with_nothing_lost`), recovered by running the rollback again to its end, then `migrate`.</li></ul>Each time: the setting row unchanged, the guard not bypassed, and a full rollback and `migrate` afterwards succeed | **PASS on both engines** (owner, 2026-12-11) |
| C12 V04 stays open until every condition is proven | Under V04-A1, evaluated over C01 to C06, C10 and C11, with C03 as the owner's accepted limitation. Original text kept below | **Met under V04-A1** (owner, 2026-12-11) |

**V04 status: CLOSED under amendment V04-A1** (owner, 2026-12-11), with C03 **PARTIAL — Accepted Limitation** and C07 to C09 **N/A for this release**. It was OPEN until that decision. C03 is not PASS, and C07 to C09 are not PASS: they are classified by the owner's decision, not by evidence.

#### Amendment V04-A1 (owner, 2026-12-11)
**Original texts, kept unchanged (owner, «Option C modified»):**
- C07: «اشتراط موافقة مستقلة على التراجع الاستثنائي.»
- C08: «نسخ البيانات والعلاقات اللازمة بصورة آمنة قبل التراجع الاستثنائي.»
- C09: «التحقق من إمكانية الاستعادة وسلامة البيانات قبل السماح بالتراجع الاستثنائي.»
- C12: «إبقاء RTC05-V04 مفتوحة حتى إثبات تحقق جميع شروطها.»

**History:**
- The owner first kept C07 to C09 open «until the safe exceptional rollback procedure is completed», and instructed no exceptional rollback.
- 2026-12-11: the review showed that marking them not applicable changes the criterion itself (C12 asks for all conditions and has no «not applicable» category), so it needs a formal amendment.
- The owner approved V04-A1 on the same day.

**The amendment:**
- There is no exceptional rollback in this release, and the guard cannot be bypassed: no flag, option or environment value does it (tested: every refusal case in `RtcMigrationTest`).
- C07 to C09 are not applicable to this release under the amended criterion.
- C07 to C09 stay mandatory for any future exceptional rollback path. Such a path needs its own decision and prior approval before it is built.
- C12 is evaluated for this release over C01 to C06, C10 and C11, with C03 accepted as a documented limitation.

#### C03, accepted limitation (owner, 2026-12-11)
- **Decision:** Option B is approved. Option A (`RENAME TABLE` quarantine) is rejected, given the risks and complexity shown by the probe below.
- **What stays as it is:** `RtcRollbackGuard` is unchanged. The migrations and their `down()` methods are unchanged, and no `RENAME TABLE` is introduced.
- **What holds:** the check runs before any table is dropped. A refused rollback drops nothing (tested on both engines).
- **What does not hold:** the rollback as a whole is not atomic. Laravel runs the four `down()` methods one after another and removes each migration record after its own `down()`. It wraps a `down()` in a transaction only on PostgreSQL and SQL Server, so on SQLite and MariaDB each drop is committed on its own.
  - **Correction:** the earlier C03 proposal stated that «on SQLite, DDL is transactional, so the drops run in one transaction». That is not what Laravel does. The C11 test showed it.

**Why Option A was rejected** (probe on the isolated MariaDB 11.4.14 with throwaway `zz_probe_*` tables, removed afterwards):
- A multi-table `RENAME TABLE` is atomic, but a multi-table `DROP TABLE` is not.
- Foreign keys follow the renamed tables, and their constraint names do not change. Creating the tables again while the moved tables exist fails with error 121 (duplicate foreign key name), so `migrate` would be blocked.
- `RENAME TABLE` commits an open transaction implicitly.
- The approach would couple the four migrations, so `--step` below 4 would break.
- The rollback as a whole would still not be atomic.

**Conditions for a safe rollback** (all are enforced by the guard, which refuses otherwise):
- `RTC_ENABLED` is false.
- The default channel is `link`.
- No generation (pin), grant or event exists.
- No other rollback is running (MariaDB named lock).

So a rollback the guard allows only ever drops empty tables, plus the single `link` setting row, which `migrate` creates again (O-05). A partial rollback therefore loses no data.

**Recovery after a partial rollback:**
| Failure point | State left | Recovery | Evidence |
|---|---|---|---|
| Before a drop (for example a lock-wait timeout on the next table) | The tables already rolled back are gone, together with their records; the rest are in place | `php artisan migrate --force` | `RtcConcurrencyTest` (MariaDB, a real failure) |
| After a drop, before its migration record is removed | That table is gone, but its record remains; the later tables are in place | Run `php artisan migrate:rollback` again for the remaining RTC steps (`dropIfExists` passes over the missing table), then `php artisan migrate --force`. `migrate` alone would skip the table whose record remains | `RtcMigrationTest` (SQLite and MariaDB, an injected failure) |

In both cases the guard checks again on the retry. A full rollback and `migrate` afterwards succeed (tested).

**Limits of the evidence:**
- The failure after a drop is injected through a hook on the test connection, not caused by the database.
- A crash of the database server in the middle of a rollback was not tested.
- The class comment of `RtcRollbackGuard` named only `migrate` as the recovery. With the owner's approval (2026-12-11), the comment alone was corrected to give the recovery for each failure point as in the table above. No logic, protection or migration changed.

#### Proposal for the remaining V04 conditions (history; decided by the owner on 2026-12-11)
Decisions: C03 Option B (Option A rejected); C07 to C09 by V04-A1; C11 SQLite failure injection added; C12 updated under V04-A1 (all above). The SQLite statement in Option A below is corrected under «C03, accepted limitation».
| Condition | Proposal | Change | Effort |
|---|---|---|---|
| C03 | **Option A, make the removal atomic on MariaDB.** One `RENAME TABLE` statement moves the four tables aside, then they are dropped. MariaDB applies a multi-table `RENAME TABLE` atomically. A failure after the rename leaves every row in the renamed tables, restored by one reverse `RENAME`. On SQLite, DDL is transactional, so the drops run in one transaction. **Option B, accept the documented limit.** The check runs before any drop; a failure between drops is recovered by `migrate` with nothing lost (verified, OBS-03). | Option A: the `down()` of the four RTC migrations, with tests on both engines. Option B: none | A: about 0.5 day. B: none |
| C07 to C09 | Record that this release has no exceptional rollback path (owner: «no exceptional rollback»), and that the guard cannot be bypassed (tested). Any future exceptional path is a new change that must bring its own independent approval, export and verified restore. The three conditions stay NOT IMPLEMENTED and are marked not applicable to this release only if the owner accepts this, as a separate decision | Documentation only | — |
| C11 | Add the missing SQLite case: a failure between two drops, then recovery by `migrate`, with nothing lost. With Option A of C03, the same test also shows the atomic behaviour on each engine | One test (tests only) | About 0.25 day |
| C12 | V04 closes only when C03, C07 to C09 and C11 are each decided or proven | — | — |

### Requirements for the final acceptance of RTC-06
**Final acceptance (owner, 2026-12-11): RTC-06 — Completed — Accepted with Documented Limitations.**
- **RTC05-V02:** PASS (accepted).
- **RTC05-V04:** closed under V04-A1; C03 PARTIAL — Accepted Limitation; C07 to C09 N/A for this release, mandatory for any future exceptional rollback.
- **V04-C11:** PASS on SQLite and MariaDB. **V04-C12:** met under V04-A1.
- **IT-01 to IT-05** on the final tree: accepted, within the limits of §4E.
- This is backend acceptance only (D-12-C10): not operational, security or production acceptance, and not RTC activation.

**Moved to RTC-07 F1 by owner decision (2026-12-11), still open verification requirements:**
| Requirement | Why it cannot close in RTC-06 | Depends on | Closes when |
|---|---|---|---|
| **CT-01-C04**, final verification of the binding to the browser session | Holding the code and the nonce together does not by itself prove the original browser session. That proof needs a real browser running the page | RTC-07 F1 (the meeting page with `livekit-client`); the local LiveKit stack and Caddy (VER-IT setup); a real browser | A browser test (VER-BR, run in F1 and repeated in F6) shows that a different browser session holding the same code and nonce is refused, and the original one is admitted |
| **Media withheld before R4, from a real client** | Shown so far at the media-server permission level only (VER-IT-01) | As above | A real browser connected before activation (R4) cannot publish or receive media; after R4 it can |

**Amendment CT-01-C04-A1 (owner, 2026-12-11; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4C).** The closure text above is kept as written. CT-01-C04 closes in F1 when a real-browser test proves all of:
- **(a)** a consumed code, or a wrong nonce, is refused at R13 with no cookie;
- **(b)** a different browser session holding the same code and nonce never receives media permission: R4 refuses it, the sweep removes its connection within the grant's conditions (activation grace of RTC07-DEF-01, connect window), and R7 refuses its reconnection;
- **(c)** the original session is admitted and receives media, after a new join if its code was consumed first.

Not PASS before (a), (b) and (c) are all proven in practice. CSP is not treated as an absolute guarantee against XSS, nor XSS as the only path for leaking the code and the nonce.

**Media withheld before R4, method (owner decision Q3):** a real publish, subscribe and data attempt made before R4 by an independent test tool outside the repository, read back from the media server, then the expected permissions after R4. Blocking the R4 request in DevTools is not evidence on its own.

**Added for F1 by RTC07-DEF-01:** a full reconnection of an activated grant from a real client is kept through its new R4 (not removed as a replay), and an unactivated connection is removed about 5 s after it joined (ANIS-RTC-005 §8.3). Simulated-server tests alone do not close it.

**Added for F1 by RTC07-F1-OBS-01 (owner, 2026-12-11; amendment R7-A1, [Contracts](ANIS-RTC-005-CONTRACTS.md) §3.5).** Read from the media server, not from the page:
- **No media before R4 on a full reconnection:** a full reconnection that runs no new R4 has no publish, subscribe or data permission and no track at any point until it is removed (S5). A legitimate one has none until its new R4, then has media again (S4).
- **Resume:** a resumed connection (same participant id) keeps its permissions and tracks, and is not removed (V0). If it does not, the remedy must not rest on the client's `reconnect`, `sid` or `join_request` alone.
- **Fail closed:** R7's refusals carry no substitute token; Caddy refuses a request when R7's 200 carries none; a client-sent `X-Anis-Rtc-Token` never reaches R7's decision or the media server; no token appears in a response to the client, a log or the evidence.

**RTC-07 F1 closure (owner, 2026-12-11; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4E): Completed — Accepted with Documented Open Items.** The criteria above are kept as written.
- **PASS:** CT-01-C04-A1 (a), (b), (c); media withheld before R4 from a real client; RTC07-DEF-01; RTC07-F1-OBS-01 (R7-A1: no media before R4 on a full reconnection, resume, fail closed).
- **Evidence:** first run `F:\ANIS-TEST-EVIDENCE\RTC-07\F1`; rerun after R7-A1 and option B `F:\ANIS-TEST-EVIDENCE\RTC-07\F1\R7-A1-rerun`. Targeted PHP tests on SQLite and the isolated MariaDB; JS tests.
- **S4 as it happened:** 3 of 4 runs PASS; run 1 failed at call setup, recorded as RTC07-F1-OPEN-02.
- **Partial or open:** VER-FE-02 partial (Q8, device switch to F2); RTC07-F1-OBS-02 and OPEN-02 (F2); OPEN-03 (F5); SH-01 (RTC-10); OPEN-05, the R7-A1 Caddy configuration and LB-01 on Linux (mandatory for launch).

**VER-FE-02 in F1 (owner decision Q8):** recorded as partial; the in-call device switch moves to F2 and stays open.

Neither is PASS. Both stay in this document's open list, and RTC-07 F1 is not accepted without them.

**Assigned to later work by the approved plan (RTC-05-IMPLEMENTATION-PLAN §2.3 to 2.5, this document §4):**
- RTC-07: VER-FE-01 to 07, browser tests.
- Linux track L1 to L7: LB-01 to LB-10, VER-LNX (including agent supervision, VER-LNX-07), VER-NET-01 to 07 from Saudi Arabia, VER-FI-01 to 05, TLS and public host names.
- Production readiness (§4): load test, security acceptance (RTC-10), LB-08 to LB-10, legal and association approvals.
- RTC-04 items REPLAY-02 and SPK-17 (**FAIL**) and SPK-15 (**PARTIAL**) need Linux and real devices; they are unchanged and not closed.

## 4G. RTC-07 F2 evidence (2026-12-12; accepted by the owner: Completed — Accepted with Deferred Verification Items)
- **Verification method:** risk-based (owner decision ANIS-DEV-DEC-011, DECISION-LOG §10.18).
- **VER-FE-01:** met on Chrome and Edge. Firefox deferred to F6 (F2-D3), open.
- **VER-FE-02:** the in-call device switch (the Q8 remainder) is met on Chrome and Edge, with a server read and the other side receiving. Real cameras and real device removal deferred to F6 (F2-D4), open.
- **RTC07-F1-OBS-02:** Closed — Expected Library Behavior (owner). The library behaviour is proven; the match with the original incident is likely, not conclusive. Reopen if video disappears while the window is visible, or does not return when it is shown.
- **RTC07-F1-OPEN-02:** moved to F6, open, with its evidence and closure criterion.
- **New:** RTC07-F2-OBS-01 (F6, open).
- **How each criterion is proven:** in the browser, by code review and automated tests only, or deferred. No deferred criterion is recorded as PASS.
- Criteria, results and evidence: [register](RTC-05-OWNER-DECISION-REGISTER.md) §4G; owner acceptance §4H. No acceptance criterion text changed. (Restored 2026-12-12: this line was lost in an editing error in 0.3.4.)

## 4H. RTC-07 F3 evidence (2026-12-12; accepted by the owner: Completed — Accepted with Deferred Verification Items)
- **Verification method:** risk-based (ANIS-DEV-DEC-011). No browser test in F3.
- **VER-FE-03 (countdown from server time; 5- and 1-minute warnings):** met by code review and unit tests. The integrated check after an extension and a reconnection (A3) is deferred to F6, not PASS.
- **VER-FE-04 (extension UI and banner):** met by code review, unit tests and the page test.
  - The provider-only extension with one request at a time and a stable `request_id` is met.
  - The beneficiary's notice is met in logic, shown after `confirmed` only. Its integration from two real parties (A6) is deferred to F6, not PASS.
- **RTC07-F3-OBS-01:** closed by the limited R2 amendment (CONTRACTS 0.4.1, `meeting.extension_state`).
- **Tests:**
  - `rtc-countdown` 18/18;
  - `rtc-api` 9/9;
  - `RtcMeetingPageTest` 7/7 and `RtcMeetingStateTest` 5/5 on SQLite;
  - build and Pint.
- No acceptance criterion text changed. Details: [F3 plan](RTC-07-F3-PLAN.md) §11; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4I and §4J.

## 4I. RTC-07 F4 evidence (2026-12-12; accepted by the owner: Completed — Accepted with Deferred Verification Items)
- **Verification method:** risk-based (ANIS-DEV-DEC-011). No browser test in F4.
- **VER-BE-27 (interface part):**
  - **Met by the page tests:**
    - the setting card is only on the administrator's readiness page; a provider gets 403;
    - the technical switch is shown read-only;
    - no key, secret or server address appears in the HTML of the card pages.
  - **Met by the JS unit tests:**
    - the reason is required;
    - `expected_current` is sent;
    - `409`, `503`, `422` and the notices are handled.
  - The R12 backend rules were already accepted in RTC-06 and are not re-run.
- **VER-FE-06 (card level):** no join button after the effective end, after a switch or after a cancellation, met by the page tests. The integrated check of end states is deferred to F6, not PASS.
- **RTC07-F4-OBS-01:** closed. `RtcChannel::resolveLoaded()` and `forList()` make the lists resolve their channel with no query per booking; this is proven by a query-count test. The resolver rules are unchanged; `RtcChannelPinningTest` passes.
- **A8 (identity, RTL, responsive):**
  - The programmatic part is met by code review and build.
  - The visual check in a real browser is deferred to F6, not PASS.
- **Display note for F6, not blocking:** the "دون رابط" pill on the link card of RTC bookings.
- **Tests, 173 in total:**
  - `RtcDashboardCardsTest` 9/9 and `staff-meeting.test.mjs` 17/17 (new);
  - `RtcChannelPinningTest` 9/9, `MeetingLinkHttpTest` 93/93, `DashboardControllerTest` 23/23, `BookingAdminHttpTest` 18/18 and `MeetingDisplayEndTest` 4/4, all on SQLite (directly affected);
  - build and Pint.
- **Deferred to F6, not PASS:** rendering for every role; R10 with real LiveKit; the integrated check of VER-FE-06.
- No acceptance criterion text changed. Details: [F4 plan](RTC-07-F4-PLAN.md) §10; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4K and §4L.

## 4J. RTC-07 F5 evidence (2026-12-12; accepted by the owner: Completed — Accepted with Deferred Verification Items)
- **Verification method:** risk-based (ANIS-DEV-DEC-011). No browser test in F5. Frontend only: no PHP, contract, R4, R7-A1, CSP or Permissions-Policy change.
- **VER-FE-05 (programmatic part), proven by JS unit tests and code review:**
  - **RTC07-F1-OPEN-03:** R4 `not_found` is treated as a lost connection whatever the local connection state. The refused connection is closed and R2 decides. While the meeting is live, "connection lost" is shown with joining again; when it is over, the end state. R3 `not_found` stays final.
  - **Second tab (`DUPLICATE_IDENTITY`):** its own text, and a button that takes the meeting back by the user's click only. There is no automatic rejoin.
  - **R2 unreadable:** nothing is concluded about the meeting; trying again is offered.
  - **Devices on rejoining:** the last choice made in the call, else the device check's; a device that is gone falls back to the default.
  - **One rejoin at a time:** the guard is released on success and on failure.
- **Proven earlier, not re-run (unchanged by F5):**
  - Resume, Full Reconnect and R7-A1: F1 V0, S4 and S5.
  - The 5 s grace and grant revocation: RTC07-DEF-01 and CT-01-C04-A1 (b).
  - Countdown and extension sync after `Reconnected`: F3.
  - Mute and camera state, through `#wanted`: code review.
- **RTC07-F1-OPEN-03:** closed against its criterion. The proof is programmatic and theoretical, not observed in a browser.
- **Test expectation changed:** the F1 expectation `activationRefusal('not_found', false) === 'refused'` proved the defect. It is replaced by the corrected behaviour.
- **Defect found by the tests and fixed before the build:** `singleFlight` dropped its arguments.
- **Tests, 42 in total:** `rtc-state.test.mjs` 26/26 and `rtc-devices.test.mjs` 16/16, plus the production build.
- **Deferred to F6, not PASS:**
  - real network loss and recovery;
  - page reload;
  - a second tab against a real LiveKit;
  - devices, mute and camera after a real Full Reconnect;
  - the OPEN-03 race in practice.
- No acceptance criterion text changed. Details: [F5 plan](RTC-07-F5-PLAN.md) §11; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4M.

## 4K. RTC-07 F6 evidence (2026-12-13; accepted by the owner: Completed — Accepted with Deferred Verification Items)
- **Verification method:** risk-based (ANIS-DEV-DEC-011), on a local loopback stack. Disconnections are simulated (test Caddy stopped, browser processes suspended); this is not real network loss.
- **No acceptance criterion text changed.** Scope is stated per criterion; no general browser or device pass is claimed from a partial check.

| Criterion | Proven (scope) | Not proven | Status |
|---|---|---|---|
| VER-FE-01 | Chrome and Edge, synthetic devices (F2); Chrome, real devices; Firefox 162 device check; audio-only by code review (F2) | Safari, Android, iOS | **Partial** |
| VER-FE-02 | Chrome and Edge (F2); Chrome with a real camera and microphone: join, mute, camera, real camera switch, measured at the far end | two real microphones (DVI-F6-04), real unplug (DVI-F6-05), Firefox in call (DVI-F6-03), mobile, Safari | **Partial** |
| VER-FE-03 | Chrome integration: countdown from R2 after an extension, a reload and a reconnection (A3); both warnings | other browsers, mobile | **Met on desktop Chrome** |
| VER-FE-04 | Chrome, two parties: R5 `confirmed`, beneficiary banner only after it (A6) | other browsers, mobile | **Met on desktop Chrome** |
| VER-FE-05 | Chrome (Edge for the second device), simulated cuts: resume, Full Reconnect (3 of 4 runs; 1 owner run with real devices kept devices, mute and camera), give-up, reload, second tab and device, the OPEN-03 race (2 tries) | real network loss (VER-NET-02, Linux), mobile background, Full Reconnect stability (RTC07-F6-OBS-01) | **Partial** |
| VER-FE-06 | Chrome: R9, R10 with real LiveKit, cancellation (through the domain service), the end at an extended deadline; no rejoin; cards (F4) | cancellation from the browser form (ENV-F6-01, not PASS), other browsers, mobile | **Met within the proven scenarios only** (desktop Chrome); ENV-F6-01 is not PASS |
| VER-FE-07 | Chrome: RTL and responsive at 360, 768 and 1280 px (emulated widths), keyboard, reduced motion, contrast after OBS-02; Narrator on the devices dialog | real phone and tablet, VoiceOver, Firefox, Safari | **Partial** |
| RTC-06 non-regression | Full Suite on SQLite 2091 (1938 passed, 153 skipped, 0 failed); `tests/Feature/Rtc` on the isolated MariaDB 189 (184 passed, 5 skipped: live LiveKit integration, proven in F1); `BookingAdminHttpTest` 18/18, `MeetingLinkHttpTest` 93/93, `SessionResultHttpTest` 7/7 on MariaDB; JS 93/93; build and Pint | — | **Met** |

- **RTC-07 phase criterion (§4): not fully met.** Firefox in call, Safari, Android and iOS are deferred without PASS.
- **Code changed in F6 (owner-approved):** RTC07-F6-D01 (deadline message only with R2 `none`, a known confirmed end and the server clock past it); R10 checkbox label alignment; RTC07-F6-OBS-02 (`#0e846e`, 4.62:1, in `rtc.css` only); Q6 (no "دون رابط" pill on a booking page whose meeting is held in ANIS). No backend, contract, R4, R7-A1, CSP, Permissions-Policy or 5 s grace change.
- **To resolve before launch (none deferred without an explicit owner decision):**
  - DVI-F6-01 (Android);
  - DVI-F6-02 (iOS);
  - DVI-F6-03 (Firefox in call, with the unexplained CSP `style-src-elem` blocks);
  - DVI-F6-07 (Safari; Q2 lets the owner move it to the compatibility matrix by explicit decision);
  - RTC07-F6-OBS-01 (to be assessed and treated);
  - ENV-F6-01 (cancellation from the browser form);
  - DVI-F6-05 (real device removal);
  - the unchanged launch conditions (OPEN-05, R7-A1 Caddy on Linux, LB-01, SH-01, VER-NET).
- **Deferrable by owner decision:**
  - DVI-F6-04;
  - DVI-F6-06 (RTC07-F2-OBS-01);
  - RTC07-F1-OPEN-02 (Not Reproduced — Monitored, Q4-A);
  - the sslip.io SameSite limitation;
  - the list-page pill.
- **Open items:**
  - **RTC07-F6-OBS-01:** open, and required to be assessed and treated before launch. The current behaviour is kept by owner decision; one passing Full Reconnect does not close it.
  - **RTC07-F6-OBS-02:** resolved.
  - **RTC07-F1-OPEN-03:** stays closed on the earlier programmatic proof of F5 (unit tests and code review), not on the race failing to reproduce in practice.
- **Skipped tests (no rerun):**
  - **MariaDB `tests/Feature/Rtc`:** the 5 skips are IT-01 to IT-05 (`RTC_IT_*` and the live stack), the same exception as RTC-06 (§4F).
  - **SQLite Full Suite:** 153 against 150 in RTC-06 (§4F). No skip condition was added after `8d7d526`, and the three last RTC-06 tests are MariaDB-only. The difference is consistent with that, but was not listed test by test.
- **Secret-scan scope:**
  - **Values:** only the known F6 values (the LiveKit key and secret, five session cookies, the test-database credentials).
  - **Files:** 915 working-tree files, excluding `vendor`, `node_modules`, `.git` and files over 20 MB.
  - **History:** `git log -p --all` (the 93 commits reachable from local refs). This is not a scan of the full repository history: unreachable objects, reflog-only commits and remote-only history were not scanned.
  - **Result:** no hit.
- **Evidence:** `F:\ANIS-TEST-EVIDENCE\RTC-07\F6` with `MANIFEST.sha256`; secrets, tokens and the owner's name redacted before hashing; no personal media.
- Details: [F6 plan](RTC-07-F6-PLAN.md) §11; [register](RTC-05-OWNER-DECISION-REGISTER.md) §4N.
## 5. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | VER-BE-18 to 27 (pinning, toggles, emergency disable, buffer exactness, F-01, permanent fallback, F-02, tokens, settings card); VER-DB-09 to 11; VER-LNX-10, 11; VER-FI-06; Internet tests refocused on Saudi ↔ Saudi with VER-NET-06 (route) and VER-NET-07 (developer track) |
| 0.2.1 | 2026-12-10 | C-01: VER-BE-28 to 30 (`rtc_settings`, read and failure rules, history is not state); VER-DB-07 four migrations; VER-DB-09 on the setting row and two administrators. Nothing run |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change; new §4A records RTC05-V01 to V04 as RTC-06 acceptance requirements (not run); the RTC-06 row in §4 now names VER-BE 01 to 30 (it still said 01 to 27 after C-01 added 28 to 30) and §4A |
| 0.2.3 | 2026-12-11 | §4B: open observations RTC-G2-OBS-01 to 03 recorded from the owner's group 2 review; no change to §1 to §4A |
| 0.2.6 | 2026-12-11 | §4E: group 5 evidence (B10, B11): simulated (S) kept apart from real local LiveKit (L); VER-BE-08, F-02 final, VER-DB-11 with the lost-update fix, VER-IT-01 to 04 locally, OBS-03 recovery after a real failed rollback, V02 and V04 still PARTIAL, CT-01-C04 open. No criterion closed by the simulated server |
| 0.2.7 | 2026-12-11 | §4F: final acceptance preparation. VER-DB-11 deterministic evidence and negative control (PASS); V02 checked against its criterion, with a real deadlock test (proposed PASS); V04-C01 to C12 one by one (V04 open); defect RTC06-FA-01 found by VER-DB-01 and fixed; regression runs; blocking and later-assigned requirements. After the owner's review: the V02 evidence matrix, V04 kept OPEN with a proposal for C03, C07 to C09 and C11 (nothing implemented), CT-01-C04 and media withheld before R4 moved to RTC-07 F1 as open requirements |
| 0.2.9 | 2026-12-11 | §4F: owner's final acceptance recorded. RTC-06 — Completed — Accepted with Documented Limitations; V02 PASS; V04 closed under V04-A1 (C03 PARTIAL — Accepted Limitation, C07 to C09 N/A for this release); C11 PASS on both engines; C12 met; IT-01 to IT-05 accepted. CT-01-C04 and media withheld before R4 stay open for RTC-07 F1; all other launch requirements unchanged |
| 0.3.9 | 2026-12-13 | §4K: owner acceptance of F6. VER-FE-06 met within the proven scenarios only; OPEN-03 closure basis stated; OBS-01, ENV-F6-01 and DVI-F6-05 to resolve before launch; skipped-test reasons; secret-scan scope. No criterion text changed |
| 0.3.8 | 2026-12-13 | §4K: RTC-07 F6 evidence, pending owner acceptance: final status of VER-FE-01 to 07 with scope (four partial, three met on desktop Chrome), non-regression met, the RTC-07 phase criterion not fully met, deferred items classified. No criterion text changed |
| 0.3.7 | 2026-12-12 | §4J: RTC-07 F5 evidence and owner acceptance (VER-FE-05 programmatic part; OPEN-03 closed by tests and review, not in a browser; practical reconnection checks deferred to F6). No criterion text changed |
| 0.3.6 | 2026-12-12 | §4I: RTC-07 F4 evidence and owner acceptance (VER-BE-27 interface part; VER-FE-06 at card level, integrated check to F6; OBS-01 closed by the batch resolution; A8 visual check to F6). No criterion text changed |
| 0.3.5 | 2026-12-12 | §4H: RTC-07 F3 evidence and owner acceptance (VER-FE-03 and 04; A3 and A6 integration deferred to F6; OBS-01 closed by the R2 amendment). No criterion text changed. §4G: restored its lost reference line |
| 0.3.4 | 2026-12-12 | §4G: F2 accepted by the owner; OBS-02 closed (expected library behaviour, with its reopen condition); OPEN-02 moved to F6; how each criterion is proven. No criterion text changed |
| 0.3.3 | 2026-12-12 | §4G: RTC-07 F2 evidence summary (VER-FE-01 and the VER-FE-02 remainder on Chrome and Edge; Firefox and real devices deferred to F6; OBS-02 proposed for closure; OPEN-02 open; RTC07-F2-OBS-01). No criterion text changed |
| 0.3.2 | 2026-12-11 | §4F: RTC-07 F1 closure by the owner (Completed — Accepted with Documented Open Items): PASS items, evidence paths, S4 3 of 4, open items and phases. No criterion changed |
| 0.3.1 | 2026-12-11 | §4F: F1 acceptance criteria for RTC07-F1-OBS-01 (amendment R7-A1): no media before R4 on a full reconnection, resume, fail closed; read from the media server. No earlier criterion changed |
| 0.3.0 | 2026-12-11 | §4F: amendment CT-01-C04-A1 (owner, Q2-A) with the original closure text kept; pre-R4 method (Q3); RTC07-DEF-01 real-client reconnection requirement; VER-FE-02 partial in F1 (Q8). No earlier criterion text changed |
| 0.2.8 | 2026-12-11 | §4F, after the owner's decisions:<ul><li>C03 PARTIAL — Accepted Limitation (Option B; Option A rejected), with the conditions for a safe rollback, recovery for each failure point, and the limits of the evidence.</li><li>Amendment V04-A1: C07 to C09 not applicable to this release, original texts and history kept; C12 updated.</li><li>C11 completed with an SQLite and MariaDB failure-injection test; the earlier statement that SQLite drops run in one transaction is corrected.</li><li>V02 row 6 completed with a simulated persistent-deadlock test; both notes resolved; V02 PASS.</li><li>IT-01 to IT-05 rerun on the final tree, 5 passed.</li></ul>Tests only; no production code changed |
| 0.2.5 | 2026-12-11 | §4C: owner review of group 3 recorded (OBS-02 closed; admission_hash separation evidence). §4D: group 4 evidence (B8, B9, OBS-01 boundary race, CSRF guard fix). Simulated media server only; no criterion closed on simulation |
| 0.2.4 | 2026-12-11 | §4C: group 3 evidence (CT-01, F-01, F-03, VER-DB-02, 08, V02 extension, OBS-01 to 03, room name, amend record). Simulated media server only; no criterion closed |
