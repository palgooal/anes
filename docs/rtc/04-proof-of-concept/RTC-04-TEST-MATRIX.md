# ANIS-RTC — RTC-04 Proof of Concept: Test Matrix and Evidence Index

| Field | Value |
|---|---|
| Document | RTC-04 PoC Test Matrix and Evidence Index (no formal document ID assigned) |
| Version | 0.3 (2026-12-07: security remediation tests §6B, regression after remediation, owner manual acceptance of the extension workflow) |
| Status | **PoC Verification Partial — Specific Limitations Remain.** Pending owner review |
| Date | 2026-12-07 (first issue 2026-12-06) |
| Evidence location | `F:\ANIS-RTC-04-POC\evidence\` (outside the ANIS repository): `INDEX.json`, `results-*.json`, `screens\*.png` |
| Related | [Setup guide](RTC-04-POC-SETUP-GUIDE.md); [Technical report](RTC-04-TECHNICAL-REPORT.md); [security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md) |

## 1. Reading rules
- Statuses: **PASS**, **FAIL**, **PARTIAL**, **BLOCKED**, **NOT RUN**, **NOT APPLICABLE**.
- Every PASS below comes from an executed automated run recorded in the evidence folder. "Automated" means a script drove real Chrome and Edge browsers (headless) with **synthetic microphone and camera sources**; media was verified through WebRTC statistics and server-side track lists, **not by a person listening or watching**.
- All measurements are single local observations on one machine over loopback. None is a production figure.
- Evidence contains no token, no API secret, no audio or video recording, and no real personal data. Screenshots show the synthetic interface only.
- Preconditions for every automated test: PoC started (setup guide §4), a room created through the control API for the mode under test, two synthetic identities.

## 2. Totals
### 2.1 After the security remediation (2026-12-07, current)
| Class | Total | PASS | PARTIAL | FAIL | NOT RUN |
|---|---|---|---|---|---|
| Automated — first-issue suite, re-run unchanged | 50 | 44 | 5 | 1 | 0 |
| Automated — session extension and follow-ups (§6A), re-run unchanged | 24 | 23 | 1 | 0 | 0 |
| Automated — security remediation (§6B), new | 29 | 25 | 3 | 1 | 0 |
| Manual / human verification (owner) | 4 | 0 | 0 | 0 | 4 |
| Not verified in this stage | 10 | 0 | 0 | 0 | 10 |
| **All** | **117** | **92** | **9** | **2** | **14** |

Automated total: **103 = 92 PASS, 9 PARTIAL, 2 FAIL.** Two results of the earlier 74 changed: POC-SEC-10 FAIL → PASS and D-CONCURRENCY PASS → PARTIAL; both are explained in §6B. The rows in §3 to §6A below show the results as first recorded; they are kept as history.

**Owner manual acceptance (2026-12-07): Session Extension — Core Manual Functional Acceptance: Owner Accepted** (eleven observations, [addendum](RTC-04-SESSION-EXTENSION-ADDENDUM.md) §3A). It does not prove uninterrupted media transport, audible audio, real booking-conflict enforcement, production authorization or independent-device compatibility, so MAN-01 to MAN-04 stay NOT RUN.

### 2.2 Before the security remediation (2026-12-06, history)
| Class | Total | PASS | PARTIAL | FAIL | NOT RUN |
|---|---|---|---|---|---|
| Automated (executed) — earlier suite, re-run after the extension change | 50 | 44 | 4 | 2 | 0 |
| Automated (executed) — session extension and manual-finding follow-ups (§6A) | 24 | 23 | 1 | 0 | 0 |
| Manual / human verification (owner) | 4 | 0 | 0 | 0 | 4 |
| Not verified in this stage | 10 | 0 | 0 | 0 | 10 |
| **All** | **88** | **67** | **5** | **2** | **14** |

The owner reported manual observations on 2026-12-06 (two-way video seen; termination, expiry and the one-minute warning seen). They are recorded in the [session extension addendum](RTC-04-SESSION-EXTENSION-ADDENDUM.md) §4. MAN-01 to MAN-04 stay NOT RUN because no evidence of audible audio or of a second device was supplied.

BLOCKED: 0. NOT APPLICABLE: 0.

## 3. Automated tests — audio (RTC-04A)
Each ran in Chrome 158 and Edge 156 (14 results). Evidence: `results-av-chrome.json`, `results-av-msedge.json`.

| ID | Reference | Method | Expected | Actual | Result | Limitation |
|---|---|---|---|---|---|---|
| A-01 | RTC-FR-01; RTC-AC-01 | Both synthetic participants join an audio room | Both connected in one room | Both «متصل»; two participants on the server | PASS ×2 | — |
| A-02 | RTC-FR-01 | List server-side tracks | Microphone only, each side | `MICROPHONE` only for both | PASS ×2 | — |
| A-03 | RTC-FR-01; RTC-AC-01 | Inbound audio statistics, two samples, both directions | Packets and audio energy increase | Packets rose (≈180→306 and ≈200→329); energy > 0 | PASS ×2 | Synthetic source; not human listening |
| A-04 | RTC-FR-06 | Mute then unmute | Server and remote interface follow | Server `muted` true/false; remote shows «مكتوم» / «يعمل» | PASS ×2 | — |
| A-05 | RTC-FR-10 | One side leaves | Leaves the room; other side informed | One participant remains; remote shows «غير موجود» | PASS ×2 | — |
| A-06 | RTC-DEV-06; RTC-SEC-14 | Record device requests made by the page | Microphone only | `audio: true, video: false` on both sides | PASS ×2 | — |
| A-07 | RTC-SEC-14; RTC-AC-12 | Force a camera publish in an audio room | Refused by the media server | `PublishTrackError … insufficient permissions`; no video on server or remote | PASS ×2 | — |

## 4. Automated tests — video (RTC-04B)
Each ran in Chrome and Edge (12 results). Same evidence files.

| ID | Reference | Method | Expected | Actual | Result | Limitation |
|---|---|---|---|---|---|---|
| B-01 | RTC-FR-02; RTC-AC-01 | Both join a video room, cameras on; inbound statistics | Audio and video flow both ways | 640×360, 16–19 fps, frames decoded on both sides, audio packets flowing | PASS ×2 | Synthetic source; not human viewing |
| B-02 | RTC-FR-06 | Camera off | Server and remote follow | Camera track muted; remote shows «متوقفة» | PASS ×2 | — |
| B-03 | RTC-FR-18 | Audio statistics while camera is off | Audio continues | Audio packets kept rising | PASS ×2 | — |
| B-04 | RTC-DEV-06; RTC-FR-18 | Camera permission denied by the browser | Clear Arabic message; session continues with audio | Message shown; still «متصل»; audio flowing | PASS ×2 | — |
| B-05 | RTC-SEC-14; RTC-AC-12 | In an audio room: camera control and forced publish | No camera control; publish refused | Button hidden; publish refused by server | PASS ×2 | — |
| B-06 | RTC-DEV-05 | Local track state before and after leaving | Devices released | `live` → `ended` for both tracks | PASS ×2 | Device indicator light not observed (headless) |

## 5. Automated tests — security and lifecycle (RTC-04C)
Evidence: `results-sec.json`, `results-sec-04.json`, `results-ops-09.json` to `results-ops-12.json`, `results-ops-D4.json`.

| ID | Reference | Method | Expected | Actual | Result | Limitation |
|---|---|---|---|---|---|---|
| POC-SEC-01 | RTC-SEC-02; RTC-BR-01 | Inspect issued token claims; request an unknown role | One identity, one room, short lifetime; unknown role refused | Correct subject per role, same room, 60 s lifetime; unknown role HTTP 404 | PASS | — |
| POC-SEC-02a | RTC-CMP-01, 03; RTC-AC-13 | A third identity with a valid token joins a full room | Refused; the two stay connected | Connection refused by the media server; both originals still «متصل» | PASS | Harness also has no route that issues a third identity |
| POC-SEC-02b | RTC-CMP-03; RTC-AC-13 | Three clients join at the same instant, six repetitions | Never more than two | 2 connected / 2 on server in all six | PASS | Single node, six repetitions; not a proof for all timings or multi-node |
| POC-SEC-03 | RTC-ST-F02; RTC-FR-20; RTC-CMP-14; OQ-RTC-04 | Same identity joins a second time | One connection per identity | Newest replaces oldest; the displaced page shows a clear Arabic message; one entry on the server | PASS | Observed behaviour, not replay prevention. Policy pending owner review |
| POC-SEC-04 | RTC-ST-F01; RTC-CMP-13; RTC-SEC-15 | Replay a previously issued token in seven situations | Token unusable outside its intended use | **Accepted:** from another browser context before expiry (displaces the legitimate participant); after removal; after local revocation; after a new generation while the old room exists; up to ≈55 s after expiry. **Rejected:** after room deletion; at expiry + ≈65 s. An active connection continues after its token expires | **PARTIAL** | See technical report §5.1 |
| POC-SEC-05 | RTC-FR-12; RTC-SEC-04; TSC-07 | Remove one participant through the server API | Disconnected; other side informed; no automatic rejoin | API 69 ms; client disconnected ≈405 ms after the request; devices released; webhook received; no rejoin within 5 s | PASS | One local measurement. Removal does not invalidate the token (POC-SEC-04) |
| POC-SEC-06 | RTC-FR-07, 12; RTC-ST-F01 | Delete the room; replay old tokens | Both disconnected; replay refused; room not recreated | Both disconnected ≈403 ms; replay refused («requested room does not exist»); not recreated | PASS | Holds only with automatic room creation disabled |
| POC-SEC-06b | RTC-ST-F01; RTC-FR-07 | Same, with LiveKit's default automatic room creation | Replay refused | **Replay accepted; room recreated without the participant limit** | **FAIL** | Configuration finding; see report §5.2 |
| POC-SEC-07 | RTC-SEC-14; RTC-AC-12; TSC-11 | Audio room: publish camera, canvas video, screen-share source, unknown source, with the SDK's local check overridden | All refused by the media server | All refused; server holds a microphone track only | PASS | A custom protocol client was not written |
| POC-SEC-08 | RTC-ST-F05; RTC-ADM-02, 03; TSC-17 | Inspect token grants and server participant flags; scan browser material for the API secret | No hidden, admin or recorder capability; secret not in the browser | Grants limited to join, subscribe and listed publish sources; no hidden or recorder flag; secret absent | PASS | Such grants exist in LiveKit; whoever holds the API secret can mint them |
| POC-SEC-09 | RTC-BR-01; RTC-FR-10; RTC-NFR-13; RTC-AC-03 | Time-boxed room: join before start, during, after end | Refused before; terminated at end; refused after | «too_early» before; terminated 72 ms after the end by the termination process; refused after; old token refused | PASS | Depends on the termination process running; 1 s polling; not an SLA |
| POC-SEC-10 | RTC-ST-F03; RTC-FR-12; RTC-NFR-09; RTC-AC-19 | Stop the harness and termination process before the end time; then make the media-server API unreachable | Session ends at its authorized end | **Media continued at least 20 s past the end.** Unreachable API was not reported as success. After restart the room was terminated ≈1 s later and verified | **FAIL** | See report §5.3 |
| POC-SEC-11 | RTC-SEC-07; RTC-OUT-12; RTC-AC-14; TSC-06 | Real, forged, tampered, duplicate and out-of-order webhooks | Only authentic events stored, once; state reconciled | Forged and tampered → 401 and logged; duplicate stored once; out-of-order reconciled against the server | PASS | Events are diagnostic only; no booking outcome exists in the harness |
| POC-SEC-12 | RTC-PRV-01; RTC-SEC-13; TSC-09; TSC-18 | Record every host the browser contacts; list listening sockets | Loopback only | Page contacts 127.0.0.1 only, plus a host injected by the workstation's antivirus product. LiveKit TCP media listener is on all interfaces | **PARTIAL** | See setup guide §6 and report §5.4 |

## 6. Automated tests — browser, layout, operations (RTC-04D)
Evidence: `results-ops-D1.json` to `results-ops-D4.json`, `results-av-*.json`, `screens\`.

| ID | Reference | Method | Expected | Actual | Result | Limitation |
|---|---|---|---|---|---|---|
| D-LAYOUT | RTC-DEV-11, 12; RTC-AC-09 | 360×800, 390×844, 768×1024, 1440×900 | RTL Arabic, no horizontal overflow, controls ≥ 44 px, named controls | All four satisfied | PASS | Viewport emulation; no physical phone; contrast not measured |
| D-KEYBOARD | RTC-DEV-12 | Tab order, Space on the microphone control, live regions | Operable by keyboard; status announced | Satisfied | PASS | No screen-reader test |
| D-PERM-MIC | RTC-DEV-06 | Microphone permission denied (Chrome, Edge) | Clear message; still connected as listener | Arabic message; «متصل» | PASS ×2 | — |
| D-STATS | RTC-NFR-11; RTC-AC-17 | Collect connection statistics | Collection works | Connect ≈340 ms; RTT 0 ms; audio ≈76 kbps; video ≈340 kbps, 640×360, 19 fps; no loss | PASS | Loopback values; not quality evidence |
| D-REFRESH | RTC-FR-09; RTC-DEV-10 | Reload one page, then join again | Leaves cleanly; can rejoin | Removed on reload; rejoined on request | PASS | No automatic rejoin in this interface |
| D-DUPTAB | RTC-FR-20; RTC-CMP-14 | Same role in a second tab | One connection per identity | Second tab connected; first closed with a message | PASS | Same as POC-SEC-03 |
| D-NETWORK | RTC-FR-09; RTC-DEV-08; RTC-AC-06 | Browser offline emulation, then online | Reconnects | Disconnected then reconnected; both back in the room | **PARTIAL** | Emulation only; not a real Wi-Fi to cellular change |
| D-SERVER-RESTART | RTC-FR-09; RTC-OPS-14 | Restart LiveKit during a session | Defined behaviour | Clients reconnected ≈15 s after the restart (run with automatic room creation enabled) | **PARTIAL** | Single node loses all rooms on restart; with automatic creation disabled the application must recreate the room |
| D-CONCURRENCY | RTC-NFR-06; RTC-AC-10 | 1, 5 and 10 simultaneous video rooms | All rooms hold two participants | All connected; LiveKit used 0.09 / 0.72 / 0.77 CPU cores and 129 / 180 / 250 MB | PASS | Local observation only; not production capacity |

## 6A. Automated tests — session extension and manual-finding follow-ups
Evidence: `results-ext.json`, `results-ext-S10.json`, `screens\EXT-*.png`, `screens\UI-01-*.png`, `screens\KICK-02-*.png`. Full table with observations: [session extension addendum](RTC-04-SESSION-EXTENSION-ADDENDUM.md) §3 and §4.

| IDs | Subject | Result |
|---|---|---|
| EXT-01 to EXT-19 | Controlled session extension (RTC-DEC-07, revision of 2026-12-06) | 19 PASS. EXT-11 is a **simulated** verification with synthetic scheduling fixtures; EXT-08 does not verify real provider authentication |
| EXT-20 | Regression of the earlier suite | PASS: all 50 earlier results unchanged (not counted as a separate automated test) |
| UI-01, UI-02 | Join button and countdown after administrative termination (owner findings, fixed) | 2 PASS |
| KICK-01 | Temporary removal: verified absent on the media server; may rejoin | PASS |
| KICK-02 | Explicit revocation: verified absent; no new token; join inactive; earlier token still replayable | **PARTIAL** (POC-SEC-04) |
| NET-01 | Controlled media interruption (media server frozen 5 s and 20 s) and recovery | PASS (local, one machine) |

## 6B. Automated tests — security remediation (2026-12-07)
Evidence: `results-sec2.json`, `results-wd.json`, `results-load.json`; copy in `evidence-archive\2026-12-07-after-remediation\`. Media and room state were read from the media server directly. Detail, timings and limitations: [security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md).

| ID | Reference | Subject | Result |
|---|---|---|---|
| REPLAY-01 | POC-SEC-04; RTC-SEC-02; RTC-CMP-13 | Replay of a participant's token from another browser, 5 repetitions: no subscribe or publish permission, 0 tracks, publish refused, removed | PASS |
| REPLAY-02 | POC-SEC-04; RTC-FR-20 | Effect of that replay on the legitimate participant: displaced 5 of 5; returned automatically 5 of 5; interruption 2.3 to 3.0 s (median 2.6 s) | **PARTIAL** |
| REPLAY-03 | POC-SEC-04 | Replay after temporary removal: no media, removed | PASS |
| REPLAY-04 | POC-SEC-04; RTC-SEC-15; RTC-FR-07 | Earlier-generation token, token of a terminated session, expired token: refused, or connected without media and removed; no room recreated | PASS |
| REPLAY-05 | RTC-FR-09; RTC-SEC-03 | Legitimate signalling reconnect, full reconnect and rejoin after reload: re-authorized, media both ways | PASS |
| GATE-01 | RTC-ST-F05 | Token signed with the API secret but unknown to the application, 5 repetitions: removed after 53 to 1,297 ms; media was exchanged meanwhile | **PARTIAL** |
| REVOKE-01 | KICK-02; RTC-FR-12 | Revocation while connected: removed, verified on the media server (354 ms), join disabled | PASS |
| REVOKE-02 | KICK-02 | Replay of the pre-revocation token: no media, removed | PASS |
| REVOKE-03 | KICK-02 | Revocation while disconnected, then replay | PASS |
| REVOKE-04 | KICK-02; RTC-SEC-01 | New token, old join reference, fresh page after revocation: all refused | PASS |
| REVOKE-05 | KICK-02 | Revocation racing a join, 12 repetitions: never media permission, never present after 7 s | PASS |
| REVOKE-06 | KICK-02 | Repeated revocation: harmless | PASS |
| REVOKE-07 | KICK-02; RTC-EXT-11 | Revocation during an extended session | PASS |
| REVOKE-08 | KICK-02 | Remaining participant: no interruption, media intact | PASS |
| REVOKE-09 | RTC-SEC-11 | Audit of revocations and their verification; no secret or token | PASS |
| ROOM-01 | POC-SEC-06b; RTC-FR-07 | Direct join attempts: valid active room accepted; nonexistent, terminated, expired, earlier-generation and arbitrary rooms refused; none created | PASS |
| ROOM-02 | POC-SEC-06b | Running configuration probed; unsafe configuration detected, alerted, and session creation and token issue blocked | PASS |
| LOG-01 | RTC-ENC-08; RTC-SEC-11 | 53 log and evidence files scanned for tokens and secrets: none | PASS |
| WD-01 | POC-SEC-10; RTC-FR-10 | Normal expiry, 5 repetitions: room removed 100 to 787 ms after the deadline | PASS |
| WD-02 | POC-SEC-10 | Termination process stopped, 3 repetitions: ended on time by another path; alert | PASS |
| WD-03 | POC-SEC-10 | Termination process and sentinel stopped, website alive: ended after 2.4 s | PASS |
| WD-04 | POC-SEC-10; RTC-NFR-09 | **Every application process stopped:** unmodified pages left after 4.4 to 5.0 s; clients that ignore the end time kept their media until the application returned (18 s), then removal in 1.0 s | **FAIL** |
| WD-05 | POC-SEC-10; RTC-AC-19 | Media-server API unreachable across the deadline: not reported as ended, recorded, alerted, new access refused, removed 276 ms after restoration; media continued during the outage | **PARTIAL** |
| WD-06 | POC-SEC-10; RTC-FR-12 | Recovery after the deadline; 8 simultaneous enforcement passes and 3 repeated administrative requests: one closure | PASS |
| WD-07 | RTC-EXT-13 | Extension racing the deadline, 20 repetitions: 0 inconsistent outcomes | PASS |
| WD-08 | POC-SEC-10; RTC-EXT-12 | Termination process stopped during an extended session: not closed at the original end; closed 608 ms after the updated end | PASS |
| WD-09 | RTC-EXT-11; RTC-FR-12 | Administrative termination of an extended session: verified | PASS |
| WD-10 | POC-SEC-10; RTC-NFR-09 | Website stopped, background processes alive: ended after 299 ms | PASS |
| LOAD-01 | RTC-NFR-06 | Corrected form of D-CONCURRENCY: 1, 5 and 10 simultaneous rooms as separate synthetic bookings: all connected | PASS |

Re-run of the earlier 74, unchanged test files:

| ID | First recorded | After remediation | Note |
|---|---|---|---|
| POC-SEC-04 | PARTIAL | PARTIAL | The test counts a connection the media server accepts as «accepted»; it does not see that the connection now carries no media and is removed. See REPLAY-01 to 05 |
| KICK-02 | PARTIAL | PARTIAL | Same criterion. See REVOKE-01 to 09 |
| POC-SEC-10 | FAIL | **PASS** | With the website and termination process stopped the session now ends on time (sentinel). The total-outage case is WD-04: FAIL |
| POC-SEC-06b | FAIL | FAIL | Run under a recorded guard override. LiveKit's unsafe default still recreates rooms; the guard (ROOM-02) is what prevents that configuration from being used |
| D-CONCURRENCY | PASS | **PARTIAL** | The test opens several rooms through an action that now closes the previous generation; only one room stayed open. Same measurement as LOAD-01 |
| Other 69 | — | Unchanged | — |

## 7. Manual and human verification — owner
| ID | Reference | Method | Result |
|---|---|---|---|
| MAN-01 | RTC-FR-01; RTC-AC-01 | Two people hear each other in an audio session | NOT RUN |
| MAN-02 | RTC-FR-02; RTC-AC-01 | Two people see and hear each other in a video session | NOT RUN |
| MAN-03 | RTC-DEV-05 | Camera and microphone indicators turn off after leaving | NOT RUN |
| MAN-04 | RTC-DEV-11 | Arabic wording and interface clarity review | NOT RUN |

Steps: setup guide §7.

## 8. Not verified in this stage
| ID | Subject | Result | Reason |
|---|---|---|---|
| NV-01 | Firefox | NOT RUN | Not installed; no installation outside the PoC folder was made |
| NV-02 | Safari (macOS, iOS) | NOT RUN | No Apple device |
| NV-03 | Physical Android phone | NOT RUN | LAN or phone testing needs separate review |
| NV-04 | WhatsApp in-app browser | NOT RUN | Needs a physical phone |
| NV-05 | Mobile carrier and Saudi network conditions | NOT RUN | Loopback only |
| NV-06 | TLS (HTTPS / WSS) | NOT RUN | Not required on loopback; required for any non-loopback use |
| NV-07 | TURN relay and restrictive networks | NOT RUN | Not deployed |
| NV-08 | LiveKit Cloud | NOT RUN | No external account authorized |
| NV-09 | Multi-node deployment, high availability | NOT RUN | Single local node |
| NV-10 | Screen reader, colour contrast | NOT RUN | Not in scope of this run |

## 9. Documentation-based statements
No result in this document rests on vendor documentation alone. Statements about LiveKit features that were not exercised (Cloud, egress, multi-node) remain in ANIS-RTC-002 and are not PoC results.
