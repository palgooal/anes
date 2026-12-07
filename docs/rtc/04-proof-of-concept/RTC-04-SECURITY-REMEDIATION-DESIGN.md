# ANIS-RTC — RTC-04 Security Remediation Design (LiveKit OSS): L-1, L-2/L-3, L-4

| Field | Value |
|---|---|
| Document | RTC-04 Security Remediation Design (no formal document ID assigned) |
| Version | 0.4 |
| Date | 2026-12-07 |
| Status | **Conditionally approved by the owner (2026-12-07) as the basis for the isolated PoC, with corrections SEC-F01 to F08 (§13).** Full implementation and verification inside the isolated PoC were authorized by the owner on 2026-12-07 and are reported in the [engineering acceptance report](RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md). Review findings SEC-F09 to F13 are in §14. **Not final security acceptance and not production approval** |
| Basis | Owner instructions «ANIS RTC — Resume LiveKit OSS Development» and «ANIS RTC — Conditional Security Design Approval and Feasibility Spike» (both 2026-12-07) |
| Scope | The isolated PoC and LiveKit OSS only. No ANIS application code, no LNK, no recording, no production integration |
| Related | [Security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md) (results and limitations L-1 to L-5); [Test matrix](RTC-04-TEST-MATRIX.md); [Setup guide](RTC-04-POC-SETUP-GUIDE.md); [Decision matrix §5](../01-requirements/RTC-DECISION-MATRIX.md) |

> **Reading rule.** **[PoC]** = measured in RTC-04. **[SPIKE]** = measured in the admission feasibility spike. **[DOC]** = LiveKit documentation or the server's own help output. **[DESIGN]** = proposed here, untested. **[VERIFY]** = an assumption the first implementation step must confirm before the rest is built.

---

## 1. Owner decision

- **LiveKit OSS (self-hosted) is the primary technology for continuing ANIS RTC development** (owner, 2026-12-07). This is an approved development direction. It is not production acceptance, association approval or spending authorization.
- LiveKit Cloud evaluation is **suspended**. Addendum A to ANIS-RTC-002 is kept as a historical reference; the CLOUD-01 to 16 plan is not executed.
- Unchanged: the PoC and its evidence, the accepted session-extension behaviour, the Unified RTC Engine and Provider Adapter, the Saudi data-storage requirement, and every accepted functional requirement.

## 2. Unresolved findings

| ID | Finding | Evidence | Root cause |
|---|---|---|---|
| L-1 | A replayed token displaces the connected participant, who returns after 2.3 to 6.9 s. The intruder gets no media | REPLAY-02 PARTIAL; POC-SEC-04, KICK-02 PARTIAL by their original criterion [PoC] | The media server admits any validly signed token, and the newest connection of an identity replaces the older one. The application learns of a connection only after admission |
| L-2 | With every application process down, a client that ignores the end time keeps media until the application returns (18 s observed in an 18 s outage) | WD-04 FAIL [PoC] | The media server has no session end time. All three enforcement paths live in the application's failure domain |
| L-3 | While the media-server API is unreachable from the application, rooms cannot be closed (closed 276 ms after it returns) | WD-05 PARTIAL [PoC] | Enforcement reaches the media server over one network path |
| L-4 | A token minted with the API secret exchanges media until removed (up to 1.3 s) | GATE-01 PARTIAL [PoC] | Possession of the secret is sufficient for admission; one key pair is used for everything |

LiveKit OSS offers no configuration for any of these: no option to reject a duplicate identity, no room end time, no pre-admission hook, and no per-key privilege limit [DOC; server 1.13.11]. `auto_create`, `max_participants`, `bind_addresses`, multiple `keys` and `key_file` are the relevant supported options.

## 3. Candidate solutions

### 3.1 L-1 — replay and displacement

| # | Candidate | Prevents displacement | Verdict |
|---|---|---|---|
| a | LiveKit configuration | No such option | Not available |
| b | Shorter token lifetime, one-time join reference, removal after admission (current PoC) | No. The check runs after the server has already replaced the legitimate connection | Kept as a second layer; **insufficient alone** |
| c | A different random identity for every token | No. A replay of the same token carries the same identity | Rejected |
| d | **Admission check in front of the signalling port**: a standard reverse proxy asks the application to approve each signalling connection before forwarding it; the media server's signalling port is not reachable any other way | Yes, if the approval is bound to something the token thief does not have | **Recommended** |
| e | Custom stateful Signalling Gateway that parses the LiveKit protocol | Yes | Not needed if (d) passes its tests. Held in reserve |
| f | Modify or fork LiveKit | Yes | Not proposed |

**How (d) decides.** A token is a bearer value that travels in a URL. The approval is therefore bound to a second factor that never leaves the legitimate browser: an **HttpOnly, Secure admission cookie** set by the application when it issues the token. The browser attaches it to the WebSocket handshake automatically; a copied token arrives without it and is refused **before it reaches the media server**, so the identity rule is never triggered.

**Direct bypass.** The media server binds its signalling and API port to loopback (or a private interface) with `bind_addresses`; only the proxy listens publicly. Media ports (UDP, TCP fallback, TURN) stay public, but a media connection cannot be set up without a signalling session, which is where transport credentials are handed out [VERIFY: confirm no admission path exists through the TURN/TLS listener].

### 3.2 L-2 and L-3 — independent deadline enforcement

| # | Candidate | Verdict |
|---|---|---|
| a | Current: three enforcement paths inside the application | Holds when one or two fail; fails when the application is down. Kept |
| b | Client-side timer | Non-authoritative; already present as a courtesy |
| c | **Deadline agent beside the media server**: a small standalone process on the media host, no Laravel, no database, talking to the media server over loopback. The authoritative deadline travels **in the room's own metadata** | **Recommended** |
| d | A second copy of the application's enforcer on another server | Same code and data dependencies as (a); still crosses the network to the media server (L-3) |
| e | Restart of the media server | Ends every room. **Rejected. The owner decided on 2026-12-07 that no automatic restart is used, including as a last resort** |

**Why room metadata.** Only a caller with the API secret can write it; participants cannot [DOC]. The agent then needs nothing but the media server to know every room's deadline, so it survives a total application outage and a network split between application and media host.

### 3.3 L-4 — signing credentials

| # | Candidate | Verdict |
|---|---|---|
| a | Admission check of §3.1(d) | A forged token without an admission cookie is refused. **Closes the GATE-01 path** |
| b | API path (`/twirp/`) not exposed by the public proxy | A stolen secret is useless from the internet; it works only from hosts that can reach the private port |
| c | Separate key pairs per role (application, deadline agent, webhook signing) using LiveKit's multiple `keys` | Limits blast radius and allows independent rotation. LiveKit keys are not privilege-scoped, so this is separation, not least privilege |
| d | Secrets in root-readable files (`key_file`), never in the repository, pages, responses, logs or evidence | Required |
| e | Written rotation and compromise procedures | Required |

## 4. Recommended minimal architecture

```
 Browser ──HTTPS──▶ ANIS application (token + admission cookie)
    │
    └──WSS /rtc──▶ Reverse proxy (TLS) ──auth subrequest──▶ application: "admit?"
                        │ allowed only
                        ▼
                   LiveKit OSS (signalling + API on loopback/private only)
                        ▲
                        │ loopback API
                   Deadline agent (standalone, same host)
 Media (UDP / TCP / TURN) ── Browser ◀──▶ LiveKit, directly
```

Two additions to the PoC, both small: an admission rule on a reverse proxy that production needs anyway for TLS, and one standalone agent.

### 4.1 Admission check (L-1, L-4)

| Element | Design |
|---|---|
| Cookie | Set with the token response. Random 256-bit value; only its hash is stored, on the join record. `HttpOnly`, `Secure`, `SameSite=Strict`, `__Secure-` prefix, host-only (no `Domain`), `Path=/rtc`, lifetime to the scheduled end plus the maximum extension [SPIKE]. Possession of the cookie alone admits nothing: see the binding list in §13 SEC-F01 |
| Host name | The spike used the **same origin** for the application and the signalling path, which allows a host-only `SameSite=Strict` cookie [SPIKE]. A subdomain would need a `Domain` attribute and a weaker scope; it is not tested and not recommended. A separate registrable domain would be blocked as a third-party cookie |
| Proxy rule | For every request to the signalling path: call the application's admit endpoint with the original URL and cookie; forward only on `200`. Everything else on the public listener is refused, including `/twirp/` |
| Admit decision | Every condition of §13 SEC-F01 must hold. The token signature is verified by the application, not trusted from the URL |
| Reconnection | Quick resume and full reconnect from the same browser carry the cookie and pass. No new one-time reference is needed at the proxy |
| Revocation, termination, expiry | The cookie record is invalidated; later attempts are refused at the proxy |
| Second device of the same user | Signs in to ANIS, receives its own cookie and token, and replaces the first connection. That is the legitimate "newest replaces oldest" case (OQ-RTC-04); only an authenticated user can cause it |
| Application down | Admissions are refused (fail closed). Established connections continue |
| Existing layers | Unchanged behind the proxy: permissionless tokens, activation, 5 s removal, sweeps |
| Logging | No access log. **The proxy's own runtime loggers must also be silenced for request data**: by default Caddy wrote the full request URL, token included, when the application was down (spike finding SPK-16, fixed by configuration) |

### 4.2 Deadline agent (L-2, L-3)

| Element | Design |
|---|---|
| Form | One standalone script and one service definition on the media host. No framework, no database, no new library. Its own API key pair |
| Authoritative deadline | The application writes a signed deadline record into room metadata at room creation and on every extension, and reads it back. Format and validation: §13 SEC-F04 |
| Loop (every 1 s) | List rooms. For each: past deadline → delete, then confirm the room is absent and has no participants. Missing or invalid deadline record for longer than 5 s → delete and alert (fail closed; enforcement is never silently skipped) |
| Verified termination | "Terminated" is reported only after the room is confirmed absent. Until then the state is "termination attempted, unverified", retried every loop, and alerted |
| Idempotence | Deleting an absent room is success. The agent and the application's enforcers may both act; neither depends on the other |
| Extension | Successful only when the new deadline is durably stored **and** read back from room metadata. Rules, including the race with termination: §13 SEC-F03. RTC-EXT rules are otherwise unchanged |
| Recovery | Stateless: on restart it rebuilds everything from the media server. The service manager restarts it on exit; a heartbeat file and log line every loop |
| Media-server API not answering | The agent retries every loop, reports the room as "termination attempted, unverified" and alerts. **It never restarts the media server** (owner decision). Media may therefore continue past the deadline in this case; it is a stated limitation (R-4), not a resolved one |
| Clock | Host clock with time synchronization; deadlines are absolute UTC. The application and agent tolerate at most 2 s of skew, measured at start-up and alerted |
| Alerts | Missing heartbeat (checked by the application and by the agent's own supervisor), API failures, unverified terminations, rooms without a deadline |

### 4.3 Credentials (L-4)

| Element | Design |
|---|---|
| Keys | Designed as two pairs; the PoC now runs **one** (§14 SEC-F13, pending owner decision). Original text: two pairs: application and deadline agent. **This is not privilege separation**: any configured LiveKit key can sign any grant (§13 SEC-F06). It gives independent rotation and attribution only |
| Storage | Application secret only in the application's environment; media-host secrets in a root-only `key_file`. Nothing in the repository, client code, API responses, logs, test output or evidence |
| Network | API reachable only over loopback or the private interface, and from the application's address |
| Rotation | Add the new pair beside the old one, restart the media server between sessions, switch the callers, remove the old pair at the next restart. A restart ends active rooms, so it is scheduled outside session hours [VERIFY: keys are read only at start] |
| Compromise | Remove the pair and restart at once (ends all sessions), invalidate all admission cookies, reissue, review the audit trail |
| Leak prevention | A repeatable scan of logs, responses and evidence for key and token patterns (extends LOG-01) |

## 5. Components and dependencies

| Item | New? | Approval needed |
|---|---|---|
| Reverse proxy: **Caddy 2.11.9** (`forward_auth`), a single binary inside the PoC folder, checksum verified; no system install, no service, no firewall or trust-store change | **Yes** | **Approved by the owner on 2026-12-07 as the only new dependency** |
| Admit endpoint and admission-cookie table in the PoC harness | Code only | Within PoC authorization |
| Deadline agent: one script in a language already present on the PoC machine (PHP 8.3 or Node), no packages | Code only | Within PoC authorization |
| LiveKit OSS 1.13.11 and livekit-client 2.26.2 | Unchanged | — |
| LiveKit source changes | None | — |

Production would add: a host name under the ANIS domain, a TLS certificate, the service definitions, and an external heartbeat monitor. None is purchased or configured by this design.

## 6. Implementation sequence

| Step | Work | Exit condition |
|---|---|---|
| 0 | Owner approves this design and the proxy dependency | **Done conditionally, 2026-12-07** |
| 1 | **Feasibility spike**: proxy in front of local LiveKit; confirm livekit-client 2.26.2 connects through it, the cookie arrives on the WebSocket handshake, resume and full reconnect pass, and no admission path bypasses the proxy | **Done 2026-12-07: PASS (13 PASS, 1 PARTIAL by design, 0 FAIL).** Stopped for owner review. Steps 2 to 6 are not authorized |
| 2 | Admission cookie, admit endpoint, proxy rule; signalling port closed to direct access | L-1 tests pass |
| 3 | Deadline in room metadata; extension confirmed against it | Extension suite unchanged |
| 4 | Deadline agent with verified termination, heartbeat and alerts | L-2 and L-3 tests pass |
| 5 | Key separation, key file, API path closed at the proxy, leak scan, rotation and compromise drills | L-4 tests pass |
| 6 | Full regression of the existing 103 tests, unmodified, plus the new ones; documentation; evidence archived without overwriting | Report to owner |

Each step is independently revertible. Steps 2 and 4 do not depend on each other.

## 7. Security acceptance criteria

| ID | Criterion |
|---|---|
| SAC-1 | A token replayed from another browser context is refused before the media server. The connected participant's audio and video continue with **no interruption**, measured on both sides, in at least 20 repetitions |
| SAC-2 | A token used by a third party before the legitimate participant connects is refused; the legitimate participant then joins normally |
| SAC-3 | A direct connection to the media server's signalling port from outside the host is impossible; the public listener refuses API paths |
| SAC-4 | Legitimate quick resume and full reconnect succeed; a legitimate second device replaces the first only after authenticating |
| SAC-5 | Revoked, expired, terminated and earlier-generation sessions are refused at the proxy and, independently, by the existing application layer |
| SAC-6 | With every application process stopped, a non-cooperative client is disconnected within 3 s of the effective end, and the room is confirmed absent. **Applies only under the supported conditions of §13 SEC-F05** |
| SAC-7 | With the application unable to reach the media-server API, the same holds |
| SAC-8 | An approved extension moves the deadline for every enforcer; a failed metadata write produces a failed extension, never an unenforced one |
| SAC-9 | No component reports a room as terminated before its absence is confirmed |
| SAC-10 | After the agent is killed and restarted, overdue rooms are closed within 3 s of restart with no stored state |
| SAC-11 | A token forged with a valid key but without an admission cookie exchanges no media and never appears as a participant |
| SAC-12 | Rotation and compromise procedures are executed once each in the PoC and leave no working old credential |
| SAC-13 | No key, secret, token, cookie value or full meeting URL appears in any log, response body, test output or evidence file |
| SAC-14 | All 103 existing tests are re-run unmodified. No PASS becomes PARTIAL or FAIL, except tests whose original criterion is "the media server accepts the connection", which are reported individually |

The owner approved the 3-second verified-termination target on 2026-12-07 **for the supported failure conditions defined in §13 SEC-F05 only**. It is based on the 100 to 787 ms measured for normal expiry and is not yet measured for the agent.

## 8. Targeted regression tests

| Group | New tests | Covers |
|---|---|---|
| ADM | ADM-01 replay while connected (20×, media continuity on both sides); ADM-02 replay before first use; ADM-03 direct port and API path; ADM-04 resume and full reconnect; ADM-05 second authenticated device; ADM-06 revoked, expired, terminated, earlier generation; ADM-07 cross-site WebSocket attempt with a foreign `Origin`; ADM-08 application down: new joins refused, existing media continues | SAC-1 to 5 |
| DLA | DLA-01 application fully stopped; DLA-02 API unreachable from the application; DLA-03 extension, including a forced metadata failure; DLA-04 agent killed and restarted; DLA-05 room without a deadline; DLA-06 media-server API hung (alert, optional restart); DLA-07 agent and application both stopped (documents the unguaranteed case); DLA-08 20 concurrent deadline races | SAC-6 to 10 |
| KEY | KEY-01 forged token without cookie; KEY-02 rotation drill; KEY-03 compromise drill; KEY-04 leak scan | SAC-11 to 13 |
| Existing | `av`, `sec`, `ops`, `ext`, `sec2`, `wd`, `load` suites, unmodified | SAC-14 |

Expected classification changes if the design works: REPLAY-02, GATE-01 and WD-05 to PASS; WD-04 to PASS through the agent. POC-SEC-04 and KICK-02 keep their original criterion and are reported as before, with ADM-01 and ADM-06 as the direct evidence.

## 9. Remaining limitations (enforcement not guaranteed)

| # | Scenario | Why | Mitigation |
|---|---|---|---|
| R-1 | Token, admission cookie **and** application session cookie all copied | Full compromise of the participant's browser or device. **Confirmed: admitted and displaces the participant (SPK-15) [SPIKE]**. `HttpOnly` stops page scripts reading the cookie; it does not stop replay of a cookie taken from the device or the network | Out of scope for the media layer; short cookie life; revocation; TLS |
| R-2 | Stolen ANIS sign-in | The attacker is an authenticated user | ANIS authentication controls, outside RTC |
| R-3 | Deadline agent and every application enforcer down at once, media server up | Nothing is left to act | Service auto-restart; external heartbeat alert; recovery within seconds of either returning |
| R-4 | Media-server API hung while media continues | Rooms cannot be deleted through the API. **No automatic restart (owner decision)** | Alert and manual operator action. Enforcement is **not guaranteed** here |
| R-5 | Media host clock wrong | Deadline is evaluated on that clock | Time synchronization; skew check and alert |
| R-6 | Attacker with access to the media host or the private network | Can reach the API and key file | Host hardening; outside this design |
| R-7 | Application down | New joins and reconnections that need a new token are refused | Fail-closed by choice; manual fallback (RTC-DEC-08) |
| R-8 | Key rotation and compromise recovery end active sessions | Keys are read at start | Scheduled window; emergency acceptance |
| R-9 | One media host | Its failure ends all sessions | Capacity and redundancy are production topics |
| R-10 | "Not reachable from outside" is modelled, not proven | The PoC is loopback-only; the public listener is the proxy on loopback [SPIKE] | A test from an outside network is required once a host exists |
| R-11 | TURN/TLS listener | Disabled in the PoC; not tested | Test before it is enabled |
| R-13 | Extension outcome uncertain, restore failed, and every application enforcer lost before reconciliation | The agent holds a validly signed later deadline (§14 SEC-F12) | Bounded by the requested extension (15 minutes at most); alert raised; reconciliation on the next enforcement pass |
| R-14 | Administrative early termination while the application cannot reach the media-server API | The agent enforces deadlines only; it does not know about an early termination | The room ends at its deadline at the latest; alert raised |
| R-12 | The access token travels in the WebSocket URL | LiveKit client behaviour; any component that logs URLs would capture it | No request logging at the proxy (SPK-16); short token life; admission binding makes a logged token insufficient |

## 10. Estimated engineering effort (PoC only)

| Step | Hours |
|---|---:|
| 1 Feasibility spike | 6 to 10 |
| 2 Admission check | 12 to 18 |
| 3 Deadline in metadata and extension binding | 6 to 10 |
| 4 Deadline agent | 14 to 20 |
| 5 Credentials and drills | 8 to 12 |
| 6 New tests, full regression, documentation | 20 to 30 |
| **Total** | **66 to 100** |

These are my estimates, not measurements. They exclude production hardening, hosting, TLS and monitoring set-up.

**Revision after the spike (2026-12-07, still provisional — SEC-F08).** The 66 to 100 hour figure above is the original estimate and is superseded:

| Step | Hours | Change |
|---|---:|---|
| 1 Feasibility spike | done | Within the 6 to 10 estimated |
| 2 Admission check, hardened from the spike prototype | 8 to 12 | Lower: the prototype works |
| 3 Signed deadline record, extension and termination ordering (SEC-F03, F04) | 10 to 14 | Higher: integrity and concurrency rules added |
| 4 Deadline agent | 16 to 22 | Higher: record validation; no restart path |
| 5 Credentials and drills | 6 to 10 | Lower: rotation performed once in the spike |
| 6 New tests, full regression, documentation | 22 to 32 | Higher: concurrency and integrity tests |
| **Remaining total** | **62 to 90** | |

The custom-gateway contingency (160 to 400 hours, Addendum A assumption) is **not triggered**: the spike passed without one.

## 11. Owner approvals (requested in v0.1; decided 2026-12-07)

1. This design as the basis for implementation inside the isolated PoC.
2. One new local dependency: a reverse-proxy binary in the PoC folder (nginx or Caddy; I recommend Caddy for the PoC because it is a single file with built-in TLS and `forward_auth`).
3. Whether the last-resort media-server restart of §4.2 may be enabled.
4. The 3-second enforcement target of SAC-6, SAC-7 and SAC-10.

**Decisions:** (1) conditionally approved, subject to SEC-F01 to F08; (2) Caddy approved as the only new dependency; (3) **not approved — no automatic restart**; (4) approved for explicitly defined supported failure conditions. Authorization covers the feasibility spike only.

## 13. Owner-required corrections (v0.2)

### SEC-F01 — Admission binding

Cookie possession alone admits nothing. The admit endpoint allows a signalling connection only when **all** of these hold; each was exercised in the spike unless marked:

| # | Binding | Check |
|---|---|---|
| 1 | Request origin | A WebSocket handshake must carry an `Origin` equal to the application origin |
| 2 | Token authorization | Signature valid for the application key, not expired, `roomJoin` only; any administrative, hidden, recorder or agent grant is refused |
| 3 | Admission cookie | Present, and its hash matches a join record |
| 4 | Authorized browser session | The join record belongs to the application session presented with the request |
| 5 | Participant identity | Token identity equals the join record's participant |
| 6 | Session identity | Token carries the join reference of that same record (synthetic session in the PoC; the booking in ANIS) |
| 7 | Room identity and generation | Token room equals the record's room, and that room is the current generation |
| 8 | Current eligibility and revocation | Join record active, not revoked, blocked or terminated |
| 9 | Effective deadline | Now is inside the session window, including any approved extension |

Cookie evaluation:

| Property | Result |
|---|---|
| `HttpOnly` | Page script cannot read it [SPIKE]. **It does not prevent replay of a cookie copied from the device** (SPK-15) |
| `Secure`, `__Secure-` prefix | Sent over TLS only |
| `SameSite=Strict` | Not sent on requests initiated by another site; the `Origin` check is the second barrier for WebSockets, which are not covered by CORS |
| Domain and path | Host-only, `Path=/rtc`: not sent to application pages or other hosts [SPIKE] |
| Expiration | Scheduled end plus maximum extension; the server-side record is authoritative and ends earlier on revocation |
| Replay | Token alone: refused (40 of 40). Token + admission cookie + application session cookie: admitted. This second case is device compromise (R-1) and is not solved by this design |

### SEC-F02 — Direct bypass

| Path | Purpose | Public listener | Tested |
|---|---|---|---|
| `/rtc`, `/rtc/v1`, `/rtc/validate`, `/rtc/v1/validate` | Client signalling | Admission check, then forwarded | Yes: 401 without admission |
| `/twirp/…` (Room, Egress, Ingress, SIP, Agent dispatch services) | Administrative API | 404, never forwarded | Yes: 12 path variants with a valid administrative token |
| `/agent`, `/settings`, others on the media server | Workers, misc. | 404 | Yes |
| Media-server port 7880 itself | Signalling + API | Must be private | Loopback bind verified; LAN connection attempt timed out. Control test: a direct connection to it **does** displace (SPK-06C) |
| 7881 TCP, 7882 UDP | Media only | Public by design | Media needs transport credentials issued inside an admitted signalling session; no admission path found on these ports |
| TURN / TURN-TLS | Media relay | Disabled in the PoC | **Not tested** (R-11) |

Limitation: the PoC is loopback-only. "Blocked from outside" is verified at the listener and bind level, and by actual connection attempts on the one LAN interface; it is not verified from an outside network (R-10).

### SEC-F03 — Extension and termination ordering [DESIGN]

1. An extension is **successful only when** the new deadline is committed in the application database **and** the signed record has been written to room metadata **and** read back identical. Until then the old deadline stands and the user is not told it succeeded.
2. If the metadata write or read-back fails, the database change is reverted and the extension is reported as failed. The session ends at the earlier time. What the media server then holds may be uncertain; the rules for that are in §14 SEC-F12.
3. The request must start at least 2 s before the current deadline and the confirmation must complete before that deadline; otherwise the extension is refused or undone. **Provisional rule, not an approved business rule: see §14 SEC-F09.**
4. Termination is a one-way state. Once any enforcer has started terminating a room, or the deadline has passed on the enforcer's clock, **termination wins**: a later or concurrent extension is refused, and a room is never revived.
5. The application serializes extension and termination per room with the lock it already uses; the agent needs no lock because it only reads the record and deletes.
6. Tests to add: extension racing the deadline in both orders, metadata write failure, read-back mismatch, extension after termination started (20 repetitions each).

### SEC-F04 — Deadline record integrity [DESIGN]

Record: `{room, generation, deadline (UTC epoch), sequence, mac}`. `mac` is an HMAC over the other fields with a deadline-signing key held by the application and the agent only, so a party holding only a LiveKit API key cannot move a deadline.

| Condition | Behaviour |
|---|---|
| Missing, malformed, bad `mac`, wrong room name | Invalid. Room deleted after a 5 s grace; alert |
| Generation not matching the room | Invalid, as above |
| Deadline beyond the maximum session length plus maximum extension from room creation | Invalid, as above |
| Sequence lower than one already seen (stale update) | Ignored; the newer record stays in force; alert |
| Same sequence, different content (conflict) | The **earlier** deadline applies; alert |
| Agent restart | Sequence memory is lost; the record present is accepted if valid. A rollback to an older valid record during that window can only bring the deadline **earlier** unless the older record is a pre-extension one, which also ends earlier. Safe direction |
| Clock skew above 2 s between application and media host | Alert; the agent continues on its own clock. Enforcement time is then wrong by the skew (R-5) |

Enforcement is never silently disabled: an invalid record always ends in deletion or an alert that stays raised.

### SEC-F05 — Media-server API failure and the 3-second target

- **Supported conditions** for the 3 s verified-termination target: the deadline agent is running; the media-server API answers on loopback; the deadline record is valid; the host clock is within 2 s.
- **Network partition between application and media host** (the measured L-3 case): expected to be covered, because the agent uses loopback. **Not claimed until DLA-02 measures it.**
- **Media-server API hung or refusing**: not covered. No restart is performed. State is "termination attempted, unverified", with an alert. **L-3 is not claimed as fully resolved.**
- "Terminated" is reported only after the room is confirmed absent.

### SEC-F06 — Credential separation

- LiveKit OSS 1.13.11 accepts several key pairs (`keys`, `key_file`) but has **no per-key permission scope**: the configuration holds only key and secret, and any key can sign a token with any grant [DOC; not separately tested]. Multiple keys are therefore **not** role-scoped privileges.
- The PoC cannot use `key_file` on Windows (§14 SEC-F10). Simplest effective isolation, in order of value: (1) the API port is private and the public listener refuses API paths [SPIKE]; (2) the admission check refuses tokens with administrative grants and tokens without a bound browser session, so a leaked signing key alone admits nobody through the public listener [SPIKE: forged-token case to be re-measured as KEY-01]; (3) secrets in a file readable only by the service account, never in the repository, pages, logs or evidence; (4) two pairs, application and agent, for independent rotation and attribution; (5) a separate deadline-signing key (SEC-F04).

### SEC-F07 — Exposed PoC credentials

The synthetic PoC key pair that appeared in tool output was rotated before any spike test. Verified: current pair accepted (200); old pair, old key with new secret, and new key with old secret all rejected (401); the old key file deleted. No credential value is recorded in any report, log or evidence file.

### SEC-F08 — Effort

The 66 to 100 hour estimate is provisional and is superseded by the revision in §10 (62 to 90 hours remaining, still an estimate).

## 14. Review findings after implementation (v0.3)

### SEC-F09 — Refusing extension in the final two seconds (provisional)

**Status: approved by the owner on 2026-12-07 (decision 02, RTC-DEC-07 revision): refuse in the final two seconds, on the server and in the page, by server time. Earlier status, kept for the record: provisional technical rule, not approved as a business rule, pending owner review.**

**Correction found while applying the decision:** the server compared whole seconds, so requests were accepted until about one second before the end. The rule now uses sub-second server time, and the page closes the option at the same moment (test UI-03).

Why it exists:

- An extension counts only when the new deadline has been stored on the media server and read back (SEC-F03). That takes two API calls.
- The deadline agent and the application enforcers act within about one second of a deadline. A request accepted in the last instant could be confirmed after an enforcer has already started ending the room.
- 2 s is the clock-skew allowance already used in this design (application and media host may differ by up to 2 s). A smaller margin cannot guarantee that every enforcer sees the new deadline before it acts on the old one.

Effect on the approved behaviour: the extension window (final five minutes, one extension, 5/10/15 minutes) is otherwise unchanged. A provider who presses the button in the last 2 s now receives a refusal (`too_late`) and the session ends on time. Before this change such a request could be accepted.

Measured: 20 requests between 2.8 s and 1.2 s before the end gave only consistent outcomes (DLA-09). Options for the owner: accept 2 s; accept a different margin (it must stay at or above the tolerated clock skew); or keep the earlier behaviour and accept that a last-instant extension can lose the race and be reported as failed.

### SEC-F10 — Credential storage on Windows

- LiveKit's `key_file` option was tried in the PoC and **refused to start on Windows**: the server checks Unix file-permission bits, which Windows does not provide in the form it expects.
- The PoC therefore keeps its media-server key pair **inline** in the media-server configuration file. This is a temporary PoC arrangement on a single-user workstation. **It is not an approved production configuration.**
- Still to verify, on a Linux host: `key_file` with owner-only permissions, a dedicated service account, and the same for the agent's secrets file and the application's environment. **Pending.**
- Nothing in this PoC proves the production secret-storage design.

### SEC-F11 — Test process isolation

- Cause of the invalid run: a chained operator command skipped a stop step, leaving three extra watchdog and sentinel pairs running. "Application stopped" was then untrue.
- Control added: a read-only preflight (`tests/preflight.mjs`) lists every PoC process and requires exactly one of each, matching the recorded process ID, and no other test or probe running. A suite runner (`run/suite.sh`) runs it before and after each suite. A suite does not start when the check fails, and a suite whose after-check fails is not evidence.
- The stop script now also ends a web-server worker that could outlive its parent; the preflight detected that case on its first use.
- Invalid runs are kept, labelled `INVALID-`, with a note, and are excluded from acceptance evidence.

### SEC-F12 — Deadline consistency when extension confirmation fails

Three copies of a deadline exist: the application database (authoritative), the signed record on the media server, and the value the agent has read. Rules:

| Outcome of the extension write | Reported to the user | State afterwards |
|---|---|---|
| Confirmed (written and read back before the old deadline) | Extended | All three hold the new deadline |
| Not written | Failed | All three hold the original deadline |
| Written but not confirmed; restoring write confirmed | Failed; rollback reported as confirmed | All three hold the original deadline, under a higher sequence |
| Written or unknown; restoring write **not** confirmed | Failed; rollback reported as **not** confirmed | Application: original. Media server: unknown, possibly the later deadline. The room is **marked out of step** and an alert is raised |

Recovery and reconciliation:

- Every enforcement pass (about once per second, in three independent application paths) retries a marked room: it reads the stored sequence, writes the authoritative deadline with a higher one, and releases the mark only after reading it back.
- Independently, a periodic audit compares each active room's stored record with the database and marks any difference, so a late-arriving or unexpected record is also corrected.
- A rollback or an extension is never reported as successful without the read-back.

Remaining window (R-13): if the later deadline did reach the media server, the restore failed, **and** every application enforcer stops before the next pass, the agent holds a validly signed later deadline and keeps the room until then. The overrun is bounded by the requested extension (15 minutes at most). Closing it would need the agent to ask the application, which would remove the agent's independence; it is left as a stated limitation.

**Owner decision 05 (2026-12-07, RTC-DEC-20) and its result:** a limited fix was to be tried with the simplest change inside the current architecture. Examined: two-step records, a different write order, immediate retries. None closes the window, because an independent agent cannot tell a confirmed extension from an unconfirmed one without asking the application. **No fix was made.** **The owner then chose option A (2026-12-07): the behaviour is kept and R-13 is an accepted limitation with its alert.** The options considered are in the [engineering acceptance report](RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md) §12.3.

### SEC-F13 — One media-server key pair instead of two (deviation from §5, needs owner decision)

**Status: option (a) approved by the owner on 2026-12-07 (decision 01, RTC-DEC-17): one LiveKit API key pair, separate deadline-signing key, restricted access, rotation and incident procedures kept, secure storage on Linux to be verified. This does not close L-4. Earlier status, kept for the record: applied in the PoC as the smallest working correction; deviates from the two-pair design; pending owner decision.**

- Found in verification: LiveKit sends each connected client a refreshed participant token signed by the server itself. With two key pairs configured, the server sometimes signed it with the agent's pair. The admission check accepts only tokens issued by the application, so a later full reconnect was refused and the session did not recover (spike SPK-09 failed; reproduced in 1 of 9 diagnostic runs).
- The media server offers no setting to choose the signing key, and its source is not to be changed.
- Correction applied: the media server holds **one** key pair, used by the application and by the deadline agent. The **deadline-signing key stays separate** and is not a media-server secret. Result: 12 of 12 diagnostic reconnects admitted; SPK-09 passes.
- What is lost: independent rotation and attribution of the agent's API credential. No privilege separation is lost, because LiveKit never offered any (SEC-F06, KEY-04).
- What changes in risk: the agent now holds the same API secret as the application. Either secret already allowed any grant.
- Alternatives for the owner: (a) keep one pair (applied); (b) two pairs, with the application also accepting tokens signed by the agent pair, which requires the application to hold both secrets; (c) two pairs, with the page requesting a fresh application token after a refused reconnect, which changes client behaviour and briefly interrupts the session.

## 12. Change log

| Version | Date | Change |
|---|---|---|
| 0.1 | 2026-12-07 | First issue, after the owner selected LiveKit OSS as the primary development direction |
| 0.2 | 2026-12-07 | Owner conditional approval recorded. Corrections SEC-F01 to F08 applied (§13). Automatic media-server restart removed. Caddy recorded as the approved dependency. Spike result recorded. Effort revised. No finding closed |
| 0.3 | 2026-12-07 | Implementation authorized and carried out in the isolated PoC. Review findings SEC-F09 to F13 added (§14): two-second extension rule recorded as provisional; Windows `key_file` limitation; test process isolation; deadline consistency and reconciliation; one media-server key pair instead of two (deviation, pending owner decision). R-13 and R-14 added. No finding closed by this document |
| 0.4 | 2026-12-07 | Owner decisions recorded: SEC-F09 approved (with a sub-second correction and the page rule); SEC-F13 option (a) approved; L-3 handled by strategy A+ (RTC-DEC-19); DLA-14 assessed with no simple fix (RTC-DEC-20). Findings stay open with the owner's classification (RTC-DEC-18). No redesign |
