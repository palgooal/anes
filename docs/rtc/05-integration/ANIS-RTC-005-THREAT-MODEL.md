# ANIS-RTC-005 — Security Architecture and Threat Model (RTC-05)

| Field | Value |
|---|---|
| Path | `docs/rtc/05-integration/ANIS-RTC-005-THREAT-MODEL.md` |
| Version | 0.2.2 |
| Date | 2026-12-10 |
| Basis | [ANIS-RTC-005](ANIS-RTC-005.md) trust boundaries; [ANIS-RTC-003](../02-privacy-security/ANIS-RTC-003-Privacy-Security-Study.md); RTC-04 results and triage ([acceptance report](../04-proof-of-concept/RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md) Parts B and C; RTC-DEC-18, 23) |
| Status | **Completed — Owner Accepted (Architecture & Design)** (2026-12-10; registered in DOCUMENT-REGISTER as DR-29, N-07). Accepted content: 0.2.1; this version only records the acceptance. No finding is closed by this document (N-05-C12, N-07-C07) |

## 1. Method and rules
- **Method:** STRIDE per trust boundary (ANIS-RTC-005 §5.1), then one row per threat the owner listed. Each row gives the RTC-04 evidence, the integration controls and the residual risk.
- **Accepted-risk rule:** risks the owner accepted on 2026-12-07 (RTC-DEC-20, RTC-DEC-23) keep the scope they were accepted for: the PoC and the first release, under their controls. **This document does not extend any acceptance to production.** Each accepted risk is re-checked at Linux verification and before launch.
- **Status words:**
  - *Open:* no adequate control yet.
  - *Designed:* a control is specified here, not built.
  - *PoC-shown:* the control worked in RTC-04, on Windows and loopback or LAN only.
  - *Accepted (owner, 2026-12-07):* recorded acceptance, with its limits.

## 2. Assets
- Booking confidentiality: who meets whom, and when.
- The live audio and video of a session.
- Join credentials:
  - LiveKit tokens;
  - admission cookies;
  - join ids.
- Secrets:
  - the LiveKit API pair;
  - the deadline-signing key;
  - Laravel `APP_KEY`;
  - database credentials;
  - TLS keys.
- The provider's capacity (calendar integrity).
- Availability of the service during a session.

## 3. Threats

| ID | Threat | RTC-04 evidence | Integration controls | Residual / status |
|---|---|---|---|---|
| T-01 | **Unauthorized access:** a non-participant joins | SPK series PASS through the proxy; admission refusal tests | Eligibility from ANIS accounts only (§6.1); 404 for foreign bookings; no admin grant; channel and time checks; `max_participants=2` | Designed. Depends on LB-01 (direct-port reachability) |
| T-02 | **Token replay:** a copied LiveKit token is used | REPLAY-02 **FAIL** on the direct port; refused through the proxy; SPK-15 PARTIAL (token + cookies admitted) | Connect-only token; short connect TTL; admission cookie bound to the grant; activation bound to the browser session hash; unique `live_key`; signalling port on loopback only | **Open:** REPLAY-02 / SPK-17 FAIL and SPK-15 PARTIAL stay as recorded. LB-01 must prove the direct port is unreachable from outside. SPK-15 needs control of the victim's browser (conditionally accepted, RTC-DEC-23, first release only) |
| T-03 | **Participant displacement:** an attacker takes over a role and the legitimate user is dropped | L-1: prevented through the proxy; unreliable on the direct port | Replacement only by a newer grant of the **same account and role** (§8.3); a different account cannot obtain that role; events on every replacement | Designed. Residual = SPK-15 (same browser and cookies) |
| T-04 | **Session hijacking:** ANIS session theft | Not tested in RTC-04 (outside the PoC) | Existing ANIS session security (HttpOnly, Secure, SameSite, OTP login); grants bound to the session hash; logout revokes grants (RTC-06) | Designed; relies on existing ANIS controls |
| T-05 | **Direct signalling bypass:** reaching LiveKit 7880 without Caddy | GATE-01 PARTIAL; LAN test showed admin paths 404 through Caddy | LiveKit bound to 127.0.0.1; host firewall; 7880 never published; LB-01 external probe | **Open until LB-01** |
| T-06 | **API key misuse:** forged tokens or API calls with the secret | L-4; KEY-01 PASS through the proxy; KEY-03 accepted (rotation restarts LiveKit); KEY-04 accepted (no per-key scope) | N-05: one LiveKit pair **per environment** (development, test and production differ); `key_file` 0600 owned by `livekit`; ANIS and the agent read the pair from separate root-owned files with restricted mode; separate deadline-signing key; `APP_KEY` independent; no key in Git, logs, the DB, the browser or the admin panel; Twirp API never routed publicly; rotation and leak plan (§6) | **Open until LB-02 and LB-10.** KEY-03 and KEY-04 accepted (first release). **Residual (N-05):** any holder of the pair (ANIS host process, agent, or an attacker with host file access) has full LiveKit API power: mint any token, list, remove or mute participants, delete rooms, change metadata. Admission still blocks forged tokens at Caddy, but a host-level attacker can bypass Caddy on loopback. Mitigation is host hardening and fast rotation, not key scoping (LiveKit has no per-key scope, KEY-04) |
| T-07 | **Webhook forgery or replay** | PoC verified signatures (`sign-webhook` tests) | JWT + body-hash verification; loopback only; unique `external_id`; webhooks informational only | Designed |
| T-08 | **Deadline enforcement failure** | L-2; DLA-06, DLA-07 PARTIAL; R-14; RTC04-LAN-OBS-01 (heartbeat stale 1 s, open) | Four layers (ANIS-RTC-005 §10.1); agent independent of ANIS; admission fails closed; alerts on heartbeat age; manual runbook | **Conditionally accepted** (DLA-06/L-3, DLA-07, R-14; RTC-DEC-23). OBS-01 open |
| T-09 | **Clock skew** | DLA-11 | NTP required and monitored (LB-05); agent skew allowance of 2 s; client uses server time | Open until LB-05 |
| T-10 | **Race conditions:** double extension, extension vs end, duplicate generations | EXT-09, EXT-10, EXT-16 PASS (PoC) | Conditional updates; unique `active_booking_id`, `live_key`, `external_id`; lock order (Database §5) | Designed; MariaDB tests required (D-06-C08, D-09-C09) |
| T-11 | **Capacity conflicts:** a booking overlaps an extension | PoC used synthetic fixtures only | Busy-until in `occupancy()` covers every booking path, including exceptional ones; provider-row lock (Database §6) | Designed (new). Highest-priority RTC-06 test |
| T-12 | **Partial extension failure:** DB extended, media record not | DLA-14 / R-13 | Two-phase flow with revert (ANIS-RTC-005 §7.2); capacity kept until resolved; agent errs early | **Accepted (owner, 2026-12-07; RTC-DEC-20)** for the first release |
| T-13 | **Network disconnection:** loss, NAT, mobile handover | LAN reconnection tests; Internet not tested | Client reconnection; grant valid until the end; full rejoin replaces the old connection; LNK fallback | Open until LB-04 and VER-NET |
| T-14 | **TURN abuse:** relay used as an open proxy or for bandwidth theft | R-11 (TURN untested) | Built-in LiveKit TURN with session-scoped credentials issued only to admitted participants; relay limited to the host; bandwidth monitoring | Open until LB-03 |
| T-15 | **Denial of service** | Not tested | Throttles on join, activate and extend; Caddy limits; resource limits per service (D-10-C05); `max_participants`; join refused when the API is slow; provider-level DDoS protection is not assumed | Open; basic only. Measured at Linux verification |
| T-16 | **Sensitive data leakage to the media server** | PoC used synthetic roles | Random room names and identities; role only; no metadata with personal data; deadline record without personal data (D-08; RTC-PRV-09) | Designed. **Not anonymous:** audio and video can carry personal information |
| T-17 | **Secret exposure:** in logs, Git, chat or reports | An exposure incident occurred during PoC preparation; the keys were rotated | DOC-POL-11; D-13-C07; no secrets in events or audit; masked diagnostics; `.env` and key files excluded from Git; rotation procedure | Designed; procedural |
| T-18 | **Sensitive data in logs:** tokens in URLs (R-12), IPs | R-12 accepted with controls | Caddy request logging off for `rtc.*`; LiveKit log level `info`; short rotation; token never logged by ANIS | Conditionally accepted (R-12) |
| T-19 | **Hidden administrator join** | — | No grant path for `admin` roles; the admin card shows state only | Designed |
| T-20 | **Auto-create re-enabled by misconfiguration** | POC-SEC-06b; guard PASS | Runtime probe; joins refused when unsafe (`config_unsafe`); LB-06 | Open until LB-06 |
| T-21 | **Channel-setting abuse or secret exposure in the panel** (N-01) | — | Setting changed only by an active administrator; audited with reason; cannot override `RTC_ENABLED`; panel shows no key, secret or server address; changes apply to new confirmations only. **C-01:** the value lives in `rtc_settings`, which holds no secret (C-01-C12); value and audit row are written in one transaction (C-01-C08); a stale form gets `409`; an unreadable row blocks new RTC provisioning but no pinned booking (C-01-C11) | Designed |
| T-26 | **Setting tampered with outside the panel** (direct database write, or a restore of an old backup) (C-01) | — | No code path writes the row except R12. A direct write leaves no `audit_logs` row. The existing readiness page therefore compares the row with the latest audit entry and shows a warning on a mismatch. No new job is added. The check only warns and never changes the value (C-01-C07). Database access is limited to the application account (Infrastructure). After a restore, the runbook re-checks the value before re-enabling | Designed |
| T-22 | **Both channels at once / LNK during RTC** (N-04-C04) | — | LNK guard under the booking lock; fallback opens the link form only after verified end; channel pinned permanently to `link` after the switch | Designed |
| T-23 | **Premature fallback:** an end command taken as proof while participants remain | — | Two absent reads ≥ 2 s apart, grants revoked, `auto_create: false` (ANIS-RTC-005 §11) | Designed |
| T-24 | **Cross-border technical access** (development team in Palestine, N-06-C17) | — | Named accounts, allow-listed sources, least privilege, access logging; no real beneficiary data in development or demos; legal and association approval required | **Open until legal review (D-03, LB-09)** |
| T-25 | **Data path leaves Saudi Arabia** although all parties and servers are inside it | — | Measure routes (VER-NET-06); DNS-only records; no CDN or proxy in front of RTC; documented exceptions (CA, OS mirrors, remote support) | Open; measurement, not assumption |

## 4. Mapping to launch blockers
| LB | Threats | Closed by |
|---|---|---|
| LB-01 | T-02, T-03, T-05, T-06 | External port probe on the Linux host ([Verification](ANIS-RTC-005-VERIFICATION.md) VER-LNX-01) |
| LB-02 | T-06, T-17 | Linux key storage check (VER-LNX-02) |
| LB-03 | T-13, T-14 | TURN/UDP and TURN/TLS relay tests (VER-NET-03, 04) |
| LB-04 | T-13 | Internet two-device session with reconnection (VER-NET-01, 02) |
| LB-05 | T-08, T-09 | NTP and skew monitoring (VER-LNX-05) |
| LB-06 | T-20 | Auto-create guard on Linux (VER-LNX-06) |
| LB-07 | T-08 | Agent and supervisor as services (VER-LNX-07) |
| LB-08 | T-01, T-10, T-11, T-12, T-19 | RTC-06 feature and concurrency tests (VER-BE series) |
| LB-09 | T-16, T-24, T-25 | Legal and association approvals (outside the technical track) |
| LB-10 | T-06, T-08 | Written operator procedures and a key-compromise exercise (VER-OPS-01) |

## 5. Security requirements carried into RTC-06 and RTC-07
1. No network call inside a database transaction.
2. Fail closed: if ANIS or the database is unavailable, admission refuses.
3. All times come from the server. The client never sends a time that is used for a decision.
4. Every refusal has a stable code. There is no detail that reveals whether another booking exists.
5. Grants are revoked in the same transaction as the booking change that invalidates them.
6. Event detail goes through an allow-list filter (D-06-C06). A test asserts no token-like or e-mail-like value is stored.
7. Dependency pins and the advisory re-check happen at RTC-06 start and before deployment (D-05). Caddy is never deployed below 2.11.8 (`forward_auth` fixes).
8. The meeting-channel setting and the technical switch are separate; the panel never exposes secrets (N-01-C08).
9. No security broker or new dependency without a separate approval (N-05-C14).

## 6. Key rotation and leak response (N-05-C10)
| Secret | Rotation (planned) | On suspected leak |
|---|---|---|
| LiveKit API pair (per environment) | Before production, then at least yearly and on staff change. Rotation restarts LiveKit (KEY-03), so it is done outside session hours | 1. Set `RTC_ENABLED=false` (live meetings end, §6.4 of the architecture). 2. Generate a new pair, update the LiveKit `key_file`, the ANIS and agent files. 3. Restart LiveKit, then ANIS workers and the agent. 4. Verify that old-key tokens and webhooks are refused. 5. Re-enable. 6. Record the incident |
| Deadline-signing key | With the pair, or alone | Replace; the enforcer rewrites deadline records with a higher sequence; invalid records cause the agent to end rooms (fail safe) |
| Laravel `APP_KEY` | Existing ANIS procedure; independent of LiveKit (N-05-C03) | Existing ANIS procedure |
| Database credentials | Existing ANIS procedure | Existing ANIS procedure |
| TLS keys | Automatic (ACME) | Revoke and re-issue |

**Environments (N-05-C02):** each environment has its own pair and deadline key. A development or demo pair is never used on the association host. The PoC pair is retired with the PoC rollback.

**Participant tokens (N-05-C11):**
- connect-only grant with a short TTL;
- the identity and room bound to the grant;
- no `roomAdmin`, `roomCreate`, `roomList` or recording grants;
- publish and subscribe granted only by activation.
- VER-UN-04 and VER-BE-26 assert these properties.

**D-10-C03 and RTC-DEC-17 (N-05-C13):**
- RTC-DEC-17 is about the LiveKit API key pair: one pair per environment.
- D-10-C03 is about separating secrets by purpose and by file. Each process reads only what it needs: LiveKit and ANIS read the pair; the agent reads the pair and the deadline key; ANIS alone reads `APP_KEY` and the database credentials.
- The two decisions are consistent (Register §2B).

## 7. Change log
| Version | Date | Change |
|---|---|---|
| 0.1.0 | 2026-12-10 | First version (RTC-05) |
| 0.2.0 | 2026-12-10 | N-05 key strategy and residual API-key-misuse risk (T-06); T-21 to T-25 (panel setting, both channels, premature fallback, cross-border access, data path); rotation and leak plan (§6); LB-09 mapping extended |
| 0.2.1 | 2026-12-10 | C-01: T-21 extended for `rtc_settings`; T-26 (setting tampered outside the panel). No finding closed |
| 0.2.2 | 2026-12-10 | Registration (N-07) after the owner's final acceptance: status set to «Completed — Owner Accepted (Architecture & Design)»; no design change |
