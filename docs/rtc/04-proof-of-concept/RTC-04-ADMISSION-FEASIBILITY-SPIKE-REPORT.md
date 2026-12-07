# ANIS-RTC — RTC-04 Admission Feasibility Spike Report (LiveKit OSS + Caddy)

| Field | Value |
|---|---|
| Document | RTC-04 Admission Feasibility Spike Report (no formal document ID assigned) |
| Version | 0.1 |
| Date | 2026-12-07 |
| Status | **Spike complete — stopped for owner review.** Feasibility conclusion: **PASS** for pre-admission authorization through Caddy. No security finding is closed |
| Basis | Owner instruction «ANIS RTC — Conditional Security Design Approval and Feasibility Spike» (2026-12-07) |
| Scope | Isolated PoC at `F:\ANIS-RTC-04-POC` only, loopback only. No ANIS application code, no LNK, no deadline agent, no recording, no real data, nothing committed |
| Related | [Remediation design v0.2](RTC-04-SECURITY-REMEDIATION-DESIGN.md) (corrections SEC-F01 to F08 in §13); [Security remediation report](RTC-04-SECURITY-REMEDIATION-REPORT.md); [Test matrix](RTC-04-TEST-MATRIX.md) |

---

## 1. Conclusion

**PASS.** A standard reverse proxy (Caddy `forward_auth`) can authorize every signalling connection before LiveKit sees it. A copied token was refused in 40 of 40 attempts and the connected participant was not displaced or interrupted in any of them. Legitimate quick and full reconnection, extension and media are preserved. No stop condition was met; no custom gateway and no further dependency is needed.

What this does **not** establish:

- L-1 is **not closed**. It is shown to be preventable; it stays open until the full implementation and its regression are accepted.
- L-2, L-3 and L-4 were not addressed (no deadline agent, no credential separation).
- An attacker holding the token **and** both browser cookies is admitted and displaces the participant (SPK-15).
- "Not reachable from outside" is modelled on loopback, not proven from an outside network.

## 2. Configuration and files changed

All inside `F:\ANIS-RTC-04-POC` (outside the ANIS repository). LiveKit source, LiveKit version, `livekit-client` and the seven existing test suites are unchanged.

| File | Change |
|---|---|
| `caddy/caddy.exe`, `downloads/caddy/` | Caddy binary and its published checksum file |
| `caddy/Caddyfile` | New. Listener `https://127.0.0.1:8443`, `tls internal`, `skip_install_trust`, `admin off`, certificate storage inside the PoC folder. API and worker paths answer 404. `/rtc*` → `forward_auth` to the harness admit endpoint, then to LiveKit `127.0.0.1:7880`. Everything else → harness. Request-bearing loggers disabled (§8, SPK-16) |
| `start-caddy.ps1`, `stop-caddy.ps1` | New. Start and stop by recorded process ID. No service |
| `harness/app/Poc/Admission.php` | New. Issues the admission cookie; makes the admit decision |
| `harness/app/Poc/LiveKit.php` | Added token verification (signature, issuer, expiry) |
| `harness/app/Http/Controllers/Poc/SessionController.php` | Token response sets the admission cookie and returns the proxy URL **only** when the request came through the proxy; new `admit` action |
| `harness/routes/web.php`, `harness/bootstrap/app.php` | Admit route; proxy trusted from loopback only |
| `harness/database/migrations/2026_12_07_000003_add_admission.php` | Adds the admission hash to the join record |
| `harness/.env`, `livekit/livekit.yaml`, `livekit/livekit-autocreate.yaml` | PoC key pair rotated (§3). Values not recorded anywhere |
| `run/rotate.mjs`, `run/verify-rotation.mjs` | Rotation and verification scripts; print no secret |
| `tests/spike.mjs` | New: 14 spike tests |

Admission cookie: `__Secure-` prefix, host-only, `Path=/rtc`, `Secure`, `HttpOnly`, `SameSite=Strict`.

## 3. Credential rotation (SEC-F07)

Done before any spike test. Current pair → 200. Old pair → 401. Old key with new secret → 401. New key with old secret → 401. Old key file deleted. The old key **identifier** (not the secret) remains in one earlier LiveKit log line.

## 4. Caddy version and distribution verification

| Item | Value |
|---|---|
| Source | Official release, `github.com/caddyserver/caddy/releases/download/v2.11.9/` |
| Archive | `caddy_2.11.9_windows_amd64.zip` |
| Check | SHA-512 of the archive equals the value in the published `caddy_2.11.9_checksums.txt` (begins `98753d5d4265`, ends `b06871`) |
| Binary reports | `v2.11.9 h1:bhZtcRKQOq0fuLvEgCdPYvUxXyGn9kzjG4lh2332DTE=` |
| Binary SHA-256 | `2622e239c79df700b0eb92cbd950d1edee365e155a7859f358f0e55f002df591` |
| Installation | None. Single file in the PoC folder; no service, no firewall rule, no system trust-store change |

Not verified: the release's cryptographic signature (only the published checksum).

## 5. Admission and network flow

```
Browser ─HTTPS─▶ Caddy 127.0.0.1:8443 ─▶ harness 127.0.0.1:8090      (pages, token + admission cookie)
Browser ─WSS /rtc/v1?access_token=…─▶ Caddy
                    │  forward_auth: GET /internal/rtc-admit (original URL, Origin, cookies)
                    │  ◀─ 200 → forwarded to LiveKit 127.0.0.1:7880
                    │  ◀─ 401 → refused; LiveKit never sees the connection
Browser ◀─UDP 7882 / TCP 7881─▶ LiveKit, directly                     (media; not proxied)
```

Admit decision, in order — any failure refuses: `Origin` equals the application origin → token signature, issuer and expiry valid → `roomJoin` only, no administrative grant → admission cookie present → cookie hash matches a join record → that record belongs to the presented application session → record active → token identity, room and join reference equal the record's → room is the current generation → not revoked → inside the session window including extension. Every decision is written to the PoC audit trail without token or cookie values.

## 6. Results

Final run: **13 PASS, 1 PARTIAL, 0 FAIL**, repeated identically in a fourth run after the logging fix.

| ID | Owner item | Result | Evidence |
|---|---|---|---|
| SPK-01 | Clients connect through Caddy | PASS | Both participants; signalling host is the proxy only; path `/rtc/v1` |
| SPK-02 | Cookie reaches the WebSocket handshake | PASS | Two WebSocket admissions granted on the cookie; cookie not sent to application pages, not readable by page script |
| SPK-03 | Binding validated before LiveKit | PASS | Every server-side participant has an earlier bound admission record |
| SPK-12 | Media transport works | PASS | Audio and video both ways; longest stall 0 ms |
| SPK-05 | Copied token without the browser session is rejected | PASS | **40 of 40**: 20 raw WebSocket (reason: cookie missing), 20 SDK from another origin (reason: origin mismatch). Token still valid in all 40 |
| SPK-06 | Rejected replay does not displace or interrupt | PASS | 40 of 40: server connection ID unchanged, 0 disconnect or reconnect events on either side, media gap 0 ms, 2 participants throughout |
| SPK-06C | Control | PASS | The same token sent **directly** to port 7880 does displace: the proxy is what prevents it |
| SPK-15 | Token **plus** admission cookie **plus** session cookie copied | **PARTIAL** | Admitted, and displaces the participant. Expected limit of cookie binding |
| SPK-08 | Normal reconnection | PASS | Signal reconnect 2.5 s, admitted, media continuous |
| SPK-09 | Full reconnection | PASS | 2.8 s, new server connection, publishing restored |
| SPK-10 | Revoked and expired cannot reconnect | PASS | Revoked: refused, removed, other participant unaffected. Earlier generation: refused. Expired: refused |
| SPK-11 | Direct signalling and admin API bypass | PASS | §7 |
| SPK-13 | Application unavailable | PASS | New admission refused; established media continues (0 ms stall); service restored |
| SPK-14 | Extension not regressed | PASS | Extension through the proxy accepted; both remain after the original end; full reconnect after the original end admitted |

**Copied-token attack vs. token-and-cookie replay.** SPK-05/06 is the attack found in RTC-04: a token leaked from a URL, log or screen. It is now refused. SPK-15 is different: it requires copying `HttpOnly` cookies out of the victim's browser, which means control of the device or of its TLS traffic. `HttpOnly` does not stop that replay. It is recorded as remaining limitation R-1.

**Regression (existing suites, unmodified, direct path without proxy).**

| Suite | Before spike | After spike |
|---|---|---|
| `ext` (24 tests) | 23 PASS, 1 PARTIAL | 23 PASS, 1 PARTIAL — identical |
| `sec2` (18 tests) | 16 PASS, 2 PARTIAL | 16 PASS, 1 PARTIAL, **1 FAIL** |

The `sec2` difference is REPLAY-02 (displacement on the **unprotected** port): the displaced participant returned by itself in 4 of 5, 5 of 5 and 4 of 5 across three runs (13 of 15); before the spike it was 5 of 5 in every recorded run. **Cause not established.** The join path is not meant to change without the proxy header, but I cannot exclude an effect of the spike changes or of the additional load. It does not occur through the proxy (no displacement at all). Recorded as open item SPK-17. `av`, `sec`, `ops`, `wd`, `load` were not re-run.

## 7. Direct bypass results (SEC-F02)

| Attempt | Result |
|---|---|
| 12 administrative API path variants on the public listener, with a valid administrative token | 404 from the proxy; none reached LiveKit |
| One nested variant under `/rtc/` | 401 from the admit check |
| `/rtc/validate`, `/rtc/v1` without admission | 401 |
| LiveKit 7880 from the machine's LAN address | No connection (timeout). LiveKit binds loopback only |
| 7881 from the LAN address | Connection reset |
| Proxy 8443 from the LAN address | No connection (timeout) |
| Harness 8090 from the LAN address | Answered "501 Not Implemented" by the workstation's local security product, **not** by the harness |
| TURN / TURN-TLS | Disabled; not tested |

Limit of this evidence: one machine, loopback. The control test proves that the protection depends entirely on port 7880 being private. A test from an outside network is required on a real host.

## 8. Findings raised by the spike

| ID | Finding | Status |
|---|---|---|
| SPK-16 | **Caddy's default runtime log wrote full request URLs, access token included,** when the application was down (52 lines, 104 tokens). No access log was enabled; this is the proxy's own warning logger | Fixed by configuration (request-bearing loggers excluded); a repeat run produced an empty log. The affected log was redacted before archiving and the original deleted. Tokens were synthetic and expired. Must be a mandatory production control |
| SPK-17 | REPLAY-02 on the unprotected path recovered in 13 of 15 instead of 15 of 15 | Open, cause not established |
| — | Two earlier spike runs were invalid because of faults in the **test script** (copied token expiring mid-loop; a cookie lookup that missed path-scoped cookies; audit rows from earlier runs counted). Both are archived and labelled; neither is used as evidence |
| — | In SPK-10 the expired case was refused on token expiry, so the session-window check was not the deciding condition in that case | Needs its own test in implementation |

## 9. Remaining limitations

1. Token and both cookies stolen together → admitted (SPK-15).
2. Outside-network reachability not tested; TURN not tested.
3. The access token still travels in the WebSocket URL (LiveKit client behaviour).
4. The admit endpoint is a new availability dependency: application down means no new joins or reconnections (fail closed, by design).
5. Same-origin was used; a separate RTC host name is untested.
6. One browser engine (Chrome), one machine, two participants.
7. L-2, L-3, L-4 untouched. The existing totals (103 tests: 92 PASS, 9 PARTIAL, 2 FAIL) are unchanged; spike tests are reported separately and not added to them.

## 10. Recommendation and effort

**Recommendation:** proceed with the admission check as designed, on Caddy, with no custom gateway. Add to the implementation scope: the SPK-16 logging control, investigation of SPK-17, an outside-network bypass test when a host exists, and a decision on SPK-15 (accept as device-compromise risk, or add a mitigation such as a shorter cookie life).

**Effort (estimates, still provisional):** original 66 to 100 hours → **62 to 90 hours remaining** after the spike (breakdown in design §10). The admission work is cheaper than estimated; the deadline record integrity and extension/termination ordering required by SEC-F03 and F04 are more expensive.

## 11. Evidence

`F:\ANIS-RTC-04-POC\evidence-archive\2026-12-07-admission-spike\` — four spike result files (two labelled as flawed), run logs, regression results for `ext` and `sec2` with two extra REPLAY reruns, and the redacted proxy log. Scanned: no token, secret, control key or cookie value in any file. Earlier evidence archives are untouched.

Reproduce: `start-poc.ps1`, `start-caddy.ps1`, then `node tests/spike.mjs`.

## 12. Change log

| Version | Date | Change |
|---|---|---|
| 0.1 | 2026-12-07 | First issue |
