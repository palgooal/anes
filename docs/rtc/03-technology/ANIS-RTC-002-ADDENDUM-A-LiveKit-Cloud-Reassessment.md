# ANIS-RTC-002 Addendum A — LiveKit OSS vs LiveKit Cloud: Targeted Architecture Reassessment

| Field | Value |
|---|---|
| Document | Addendum A to ANIS-RTC-002 (RTC-03 technology study). Also read with ANIS-RTC-003 (privacy) and the RTC-04 security remediation report |
| Version | 0.1 |
| Status | **Historical reference since 2026-12-07.** After this addendum the owner selected LiveKit OSS (self-hosted) as the primary development technology and suspended the LiveKit Cloud evaluation (decision matrix §6). The Cloud PoC plan of §8 is not executed and the authorizations of §11 are not requested. Text below is unchanged. *Original status:* Study addendum — pending owner review. Not provider selection, not production approval, not legal or association approval, not spending authorization |
| Date | 2026-12-07 (research, prices and document dates all read on this date) |
| Basis | Owner instruction «ANIS RTC — LiveKit OSS vs Cloud: Targeted Architecture Reassessment» (2026-12-07) |
| Method | Official LiveKit documentation, pricing page and legal pages only (§12). **Nothing in this addendum was tested on LiveKit Cloud.** No account was created and no terms were accepted |
| Preserves | The RTC-04 PoC, its evidence (103 tests: 92 PASS, 9 PARTIAL, 2 FAIL), the owner's session-extension acceptance, and all earlier decisions and findings. No finding is closed by this addendum |

> **Reading rule.** **[DOC]** = stated in an official source read on 2026-12-07 (§12). **[PoC-OSS]** = measured in the RTC-04 PoC on LiveKit OSS 1.13.11. **[INF]** = my inference from documented behaviour, not stated by the vendor. **[ASM]** = assumption. **[CALC]** = calculation from [DOC] and [ASM]. **[UNK]** = not documented or not found. **[TEST]** = must be verified experimentally before it is relied on.

---

## 1. Summary

| # | Finding |
|---|---|
| 1 | **Data residency is now partly decided.** Storage of beneficiary data and of the ANIS database inside Saudi Arabia is an owner-confirmed requirement. Cross-border *processing* of live media, signalling and technical metadata is **not** decided and stays with legal review and the association (§2) |
| 2 | **LiveKit Cloud adds one security capability that LiveKit OSS does not have: native token revocation.** It is tied to removal or permission change, uses a not-before cutoff, and **lasts 10 minutes** [DOC] |
| 3 | **LiveKit Cloud does not, by its documentation, remove the two unmet outcomes of RTC-04.** The rule "the most recent connection of an identity remains" is the same on Cloud (L-1), and no room end time or maximum duration is documented (L-2). Both still need application-side controls |
| 4 | **Cloud keeps project data outside Saudi Arabia.** Media and signalling can be pinned to a `saudiarabia` region (Scale plan, USD 500 per month), but session telemetry is stored in the United States or the European Union for up to 60 days, and service logs are processed in the United States [DOC]. Whether that is compatible with the storage requirement is a legal and association question |
| 5 | **Cloud is much cheaper to run than self-hosting.** 36-month mid estimate: about SAR 129,000 (Ship) or SAR 190,000 (Scale, pinned) against SAR 347,000 (OSS in Saudi Arabia) and SAR 476,000 (OSS with a custom gateway) [CALC] |
| 6 | **The custom Signalling Gateway addresses only L-1** and is the most expensive option. It stays suspended |
| 7 | **No paid plan and no final provider is recommended.** The evidence supports one next step only: a free, synthetic-data experiment on the Build plan, if the owner authorizes account creation (§9, §11) |

---

## 2. Updated data residency decision (RTC-DEC-09)

**Recorded on 2026-12-07 as an owner-confirmed requirement, based on the association's position as communicated to the owner.** It is not a formal association approval and not a legal opinion; no written association statement was seen for this study.

### 2.1 Decided: storage inside Saudi Arabia

| Must be stored in Saudi Arabia |
|---|
| Beneficiary personal information |
| The ANIS production database |
| Booking and beneficiary-related records |
| Database backups and beneficiary-related audit records |

### 2.2 Not decided: cross-border processing

| Item | Status |
|---|---|
| Cross-border processing of live audio and video | Pending legal, privacy and association confirmation |
| RTC signalling and TURN traffic | Pending |
| Technical session metadata | Pending |
| IP addresses and pseudonymous participant identifiers | Pending (LQ-RTC-05) |
| Provider analytics, telemetry and diagnostic logs | Pending |
| Provider subprocessors and support access | Pending |

**The storage requirement is not permission for cross-border processing.** A provider that stores nothing durable about a beneficiary can still process personal data abroad.

### 2.3 History kept

RTC-DEC-09 was recorded on 2026-12-05 as option **D — Deferred** ("No country, region or provider approved. Saudi-only is one scenario"). That row is preserved in the decision matrix. The decision is now **partly decided (storage) and partly deferred (cross-border processing)**.

### 2.4 Open point the owner should close

The phrase "beneficiary-related records" decides the Cloud option. LiveKit Cloud would hold, outside the Kingdom, session records keyed by a pseudonymous identifier (join and leave times, IP-derived location, device, browser). If the association counts those as beneficiary-related records, Option B fails the storage requirement regardless of region pinning. This needs a written answer (new items AQ-RTC-13 and LQ-RTC-07, §10).

---

## 3. LiveKit Cloud capabilities

### 3.1 Plans [DOC, source C1, C2]

| Item | Build | Ship | Scale | Enterprise |
|---|---|---|---|---|
| Price | USD 0 | from USD 50 / month | from USD 500 / month | Custom |
| WebRTC participant-minutes included | 5,000 | 150,000, then USD 0.0005 / min | 1,500,000, then USD 0.0004 / min | Custom |
| Downstream data transfer included | 50 GB | 250 GB, then USD 0.12 / GB | 3 TB, then USD 0.10 / GB | Custom |
| Concurrent connections | 100 | 1,000 | 5,000 | Custom |
| When the allowance is used up | **Hard cap: new requests fail.** Allowances are shared across all of a user's free projects | Billed as overage | Billed as overage | Contract |
| Region pinning | No | No | Yes, enabled by LiveKit support on request | Yes |
| End-to-end encryption | Yes | Yes | Yes | Yes |
| DPA | Standard | Standard | Standard | Custom |
| Analytics API, security reports (SOC 2 Type II, network pentest), HIPAA | No | No | Yes | Yes |
| Support | Community | Email | Email | Slack, support SLA |
| Uptime figure shown | 99.99 % | 99.99 % | 99.99 % | 99.99 % |

Recording (Egress), telephony, agents and inference are separate metered products. ANIS would use none of them; recording stays disabled.

### 3.2 Capability by topic

| Topic | LiveKit Cloud | Tag | Source |
|---|---|---|---|
| Token revocation | Removing a participant or changing their permissions revokes their current token. Self-hosted: "doesn't invalidate the participant's existing token" | [DOC] | C3 |
| How revocation works | The server stores a cutoff and rejects reconnection by tokens whose not-before (`nbf`) time is earlier | [DOC] | C3 |
| Default cutoff | Server time "with a one-minute buffer". A token issued within about a minute of the removal "still passes the check" | [DOC] | C3, C4 |
| Explicit cutoff | `revoke_token_ts` on `RemoveParticipant` only: Unix seconds, within 60 s of server time. Not offered on `UpdateParticipant` | [DOC] | C4, C5 |
| Revocation duration | **10 minutes.** "After that, LiveKit accepts the revoked token again if it hasn't expired." Tokens need a lifetime of 10 minutes or less | [DOC] | C3 |
| Disconnected participant | `RemoveParticipant` for an identity that already left still revokes; with `revoke_token_ts` it returns success | [DOC] | C4, C5 |
| Token refresh | The server issues refreshed tokens to connected clients about every 5 minutes; a refreshed token lasts 10 minutes or the remaining original lifetime, whichever is longer. A refreshed token can be newer than a revocation cutoff | [DOC] | C3 |
| Token expiry | Affects the first connection only. It does not disconnect a connected participant | [DOC] | C3 |
| Plan restriction on revocation | None stated; described as a "LiveKit Cloud" feature | [DOC] / [TEST] on Build | C3 |
| Duplicate identity | "only the most recent one to join can remain; the server automatically disconnects other participants using that identity." No setting to reject the newcomer instead is documented | [DOC] / [UNK] | C4 |
| Replay prevention | No single-use token and no connection-count limit per token is documented | [UNK] | C3 |
| Legitimate reconnection | Uses the refreshed token held by the client | [DOC] | C3 |
| Room creation | Automatic creation is on by default. A project setting turns it off; rooms must then be created with `CreateRoom` | [DOC] | C6 |
| Room creation by a privileged token | Documented for self-hosted: a token with `roomCreate` can still create a room by joining. Not stated for Cloud | [DOC] / [UNK] | C6 |
| Room termination | `DeleteRoom` disconnects everyone | [DOC] | C5 |
| Room expiry | Only `empty_timeout` (nobody joined) and `departure_timeout` (everyone left). **No maximum duration or scheduled end is documented** | [DOC] / [UNK] | C5 |
| Participant limit | `max_participants` on the room | [DOC] | C5 |
| Audio-only | `canPublishSources` in the token; `UpdateParticipant` permissions. Permissions omitted from a token are **granted** | [DOC] | C3, C5 |
| Webhooks | Signed JWT with a SHA-256 body hash. Retried several times, delivered in order, but "there are no guarantees around delivery" | [DOC] | C7 |
| End-to-end encryption | All plans, no extra cost. Keys are generated and distributed by the application. Signalling and API calls are not end-to-end encrypted | [DOC] | C8 |
| SLA | Uptime figures are "service objectives only" with no credits or remedies unless an Enterprise agreement says otherwise | [DOC] | C9 |
| Saudi media region | Region group `saudiarabia`: one location, **no in-region redundancy**. Group `me`: Saudi Arabia and UAE, with redundancy | [DOC] | C10 |
| Region pinning | Scale or higher; enabled by LiveKit on request; covers signalling and media with LiveKit SDKs; **no automatic failover** | [DOC] | C11 |
| Project data region | United States (default) or European Union (Frankfurt). Fixed at project creation. No Saudi or Middle East option | [DOC] | C12 |
| What pinning does not cover | Telemetry, observability data and logs follow the project data region; "service logs, and a reduced copy of event data with IP addresses truncated, are processed in the United States" | [DOC] | C13 |
| Retention | User content (media): "deleted after delivery". Telemetry: up to 60 days, longer for billing, usage and security records. Observability data: up to 30 days. Backups up to 30 days after deletion | [DOC] | C13 |
| Deletion | Self-service deletion features and assistance on request; no per-record telemetry deletion API found | [DOC] / [UNK] | C13 |
| DPA | Published, last updated 2026-11-24. Transfer mechanisms are written for the EEA, the UK and Switzerland. **No Saudi-specific transfer terms found** | [DOC] / [UNK] | C13 |
| Controller role | LiveKit processes telemetry and account data as a **controller**, not as ANIS's processor | [DOC] | C13 |
| Subprocessors | Infrastructure: DigitalOcean, Google, Oracle, Cockroach Labs, Datadog; all listed as United States entities. List updated 2026-09-10 | [DOC] | C14 |
| Incident notice | Within 72 hours of discovery | [DOC] | C13 |
| Certifications claimed | SOC 2 Type II; GDPR alignment; HIPAA agreements on Scale and Enterprise; ISO 27001 "in progress" | [DOC] (vendor statement) | C15 |

### 3.3 What the provider would see

With the minimal-data design of §6, the documented session record contains [DOC, C16]: participant identity, participant name, room identifier, join and leave times, location, region, connection type, device model, operating system, browser, SDK version and which sources were published. The vendor's own warning applies: identity and room name "are recorded in logs and traces" and are not removed by redaction [C3].

---

## 4. Security findings: OSS compared with Cloud

**No finding below is closed.** "Cloud documented" is not "verified".

### 4.1 POC-SEC-04 — token replay

| Aspect | Detail |
|---|---|
| OSS behaviour | A valid token is accepted until it expires (about 60 s of leeway) and cannot be withdrawn. With the PoC's join gate, a replayed token gets no media and is removed within 5 s [PoC-OSS: REPLAY-01 to 05] |
| Cloud documented | A token is rejected for 10 minutes after the identity is removed or its permissions change, if the token's `nbf` is before the cutoff [DOC, C3] |
| Application controls still required | The join gate; token lifetime of 10 minutes or less; an explicit cutoff on every removal |
| To verify | Whether the PoC's activation step (a permission update) revokes the page token. With the default one-minute buffer it probably does **not** for a token issued seconds earlier [INF]. Back-dating `nbf` in the token may close this gap [INF, TEST: CLOUD-01, 05] |
| Remaining limitation | No single-use token. A token replayed before any revocation event is still accepted. After 10 minutes a revoked, unexpired token works again |
| Plan | None stated |

### 4.2 KICK-02 — explicit participant revocation

| Aspect | Detail |
|---|---|
| OSS behaviour | Enforced by the application only: removal, verified absence, no new token. REVOKE-01 to 09 all PASS [PoC-OSS]. The old token is still accepted by the media server, but carries no media |
| Cloud documented | Removal revokes the token at the media server; an explicit cutoff closes the one-minute window; works for a participant who already left [DOC, C4, C5] |
| Application controls still required | Explicit cutoff; short lifetime; never reissue a token to a revoked participant |
| To verify | CLOUD-03, 04, 06 |
| Remaining limitation | 10-minute retention |
| Assessment | **Materially improved**: a second, provider-side layer. The application layer already passes on OSS |

### 4.3 POC-SEC-10 — deadline during application failures

| Aspect | Detail |
|---|---|
| OSS behaviour | The media server has no room end time. Three application paths enforce it; the deadline holds when one or two fail [PoC-OSS: WD-01 to 03, 06 to 10] |
| Cloud documented | The same: no maximum duration, and token expiry does not disconnect [DOC, C3, C5] |
| Application controls still required | All of them. The same layered enforcer, calling the Cloud API |
| To verify | CLOUD-10, 13 |
| Assessment | **Not improved by Cloud** |

### 4.4 POC-SEC-06b — automatic room creation

| Aspect | Detail |
|---|---|
| OSS behaviour | `auto_create: false` plus the PoC's configuration guard. ROOM-01, 02 PASS; the original test still fails when the unsafe configuration is forced [PoC-OSS] |
| Cloud documented | A project setting disables automatic creation [DOC, C6] |
| Application controls still required | Create rooms only from the application; keep a guard that detects the setting being switched back on |
| To verify | CLOUD-09, including a token that carries `roomCreate` |
| Assessment | **Equivalent.** A configuration matter on both |

### 4.5 L-1 — displacement of the legitimate participant

| Aspect | Detail |
|---|---|
| OSS behaviour | A replayed token displaces the connected participant, who returns after 2.3 to 6.9 s [PoC-OSS] |
| Cloud documented | Same identity rule [DOC, C4]. Nothing documents that a rejected, revoked token leaves the existing connection untouched |
| Possible reduction | If the page token is revoked as soon as the participant is authorized, a replay would be refused at connection and never reach the identity rule [INF] |
| To verify | CLOUD-02. This is the decisive test |
| Remaining limitation | Any token that is still valid and not revoked displaces. That includes the refreshed token held in the participant's own browser |
| Assessment | **Possibly reduced; not resolved by documentation** |

### 4.6 L-2 — continued media during a total application outage

| Aspect | Detail |
|---|---|
| OSS behaviour | With every application process down, a client that ignores the end time keeps media until the application returns [PoC-OSS: WD-04 FAIL] |
| Cloud documented | Nothing on the provider side ends a room at a time [DOC, UNK] |
| Application controls still required | An independent enforcer in a separate failure domain from the ANIS application. This is needed under every option and is far smaller than a signalling gateway |
| To verify | CLOUD-11 |
| Assessment | **Not improved by Cloud** |

### 4.7 L-3 — media-server API unavailable

| Aspect | Detail |
|---|---|
| OSS behaviour | While the API is unreachable, rooms cannot be closed; detected and alerted; closed 276 ms after it returns [PoC-OSS: WD-05 PARTIAL] |
| Cloud documented | The API is operated by the provider and "fully distributed across multiple nodes" [DOC, C5]. Availability is an objective, not a commitment, below Enterprise [C9] |
| Change in risk | Less exposure to a single self-run server; new exposure to the internet path between a Saudi-hosted ANIS and the provider's API [INF] |
| To verify | CLOUD-12, by making the API address unreachable from the PoC only |
| Assessment | **Changed, not removed** |

### 4.8 L-4 — compromised signing credentials

| Aspect | Detail |
|---|---|
| OSS behaviour | A token minted with the API secret exchanges media until removed, up to 1.3 s [PoC-OSS: GATE-01 PARTIAL] |
| Cloud documented | Same model: whoever holds the key and secret signs any token, including administrative ones [DOC, C3] |
| Application controls still required | Secret custody, rotation, monitoring for unknown participants, the join gate |
| Assessment | **Not improved by Cloud** |

### 4.9 Result

| Finding | Cloud effect |
|---|---|
| KICK-02 | Materially improved (provider-side layer) |
| POC-SEC-04 | Partly improved, conditional on tests |
| L-1 | Possibly reduced, conditional on CLOUD-02 |
| POC-SEC-06b | Equivalent |
| L-3 | Changed |
| POC-SEC-10, L-2, L-4 | Not improved |

---

## 5. Architecture options

- **A** — LiveKit OSS hosted on Saudi infrastructure.
- **B** — LiveKit Cloud, with the ANIS application and database hosted in Saudi Arabia.
- **C** — LiveKit OSS with a custom Signalling Gateway and independent deadline enforcement.

The Unified RTC Engine and the Provider Adapter are unchanged under all three. No other provider is introduced: no mandatory requirement was found that both LiveKit deployment models fail, other than the residency question that only the association and counsel can answer.

| Criterion | A — OSS in Saudi Arabia | B — LiveKit Cloud | C — OSS + gateway |
|---|---|---|---|
| Security guarantees | As measured in RTC-04. L-1 and L-2 open | A plus native revocation. L-1 possibly reduced; L-2 open | A plus L-1 closed by design (the gateway refuses a second connection). L-2 needs the separate enforcer, which is not gateway-specific |
| Data residency (storage) | Met: everything in the Kingdom | ANIS data met. Provider telemetry stored in the US or EU for up to 60 days: **depends on §2.4** | Met |
| Cross-border processing | None | Signalling and media in the Kingdom only on Scale with `saudiarabia`; telemetry and service logs abroad on every plan | None |
| Privacy and legal dependencies | Cloud host contract in the Kingdom only | DPA with no Saudi transfer terms; provider is controller for telemetry; US subprocessors; LQ-RTC-01, 05, 07 | As A |
| Implementation complexity | Medium: done in the PoC; production hardening remains | Low to medium: same API; revocation and region settings added | High: a new stateful proxy in the signalling path, to be built, secured and tested |
| Operational complexity | High: patching, TLS, TURN, monitoring, on-call | Low: provider-operated | Highest: A plus a custom component |
| Reliability | ANIS's own; one or two VMs | Provider objective 99.99 %, not contractual; a pinned Saudi region has one location and no failover | A, with one more component that can fail in the connection path |
| Maintenance | Regular LiveKit upgrades | SDK upgrades only | LiveKit upgrades plus gateway compatibility with each protocol change |
| Scalability | Manual; adequate for the study range | Elastic; limits far above the study range | As A, limited by the gateway |
| Vendor lock-in | Low: open source | Low to medium: same API, but revocation is Cloud-only, so leaving restores today's OSS behaviour | Low for LiveKit, high for the custom gateway |
| Migration effort | — | B to A: redeploy and re-test; lose native revocation | C to A or B: remove the gateway |
| 36-month TCO, mid [CALC] | SAR 346,500 | SAR 128,750 (Ship) to 189,500 (Scale) | SAR 475,900 |

---

## 6. Privacy and data flow under a managed provider

### 6.1 Minimal-data design

| Rule | Design |
|---|---|
| Not sent to the provider | Names, phone numbers, email addresses, medical information, session notes, booking details, any other identifying information |
| Room name | Random value per session generation; no booking number |
| Participant identity | Random value per participant per session; no user ID. Not reused across sessions, so the provider cannot link one person's sessions by identity |
| Display name and metadata | Empty. Role labels are shown by ANIS, not sent through the provider |
| Mapping | Held only in the ANIS database in Saudi Arabia |
| Recording, transcription, agents, inference, observability | Not used; agent observability switched off |

### 6.2 What the provider still receives [DOC unless tagged]

| Data | Processed where | Kept | Note |
|---|---|---|---|
| Live audio and video | Media region (pinned on Scale; nearest region otherwise) | Not retained ("deleted after delivery") | Readable by the provider unless end-to-end encryption is used (RTC-DEC-12, deferred) |
| Signalling | Same as media | Not retained as content | Never end-to-end encrypted |
| Pseudonymous room and participant identifiers | Project data region (US or EU); copy in service logs (US) | Up to 60 days, longer for billing and security records | **Pseudonymous, not anonymous**: ANIS can re-identify, and the timing pattern is revealing |
| IP address | Media region; project data region; truncated copy in the US | Up to 60 days | Personal data in most readings; LQ-RTC-05 |
| Location, device, operating system, browser, SDK version | Project data region | Up to 60 days | |
| Join and leave times, duration, sources published (audio or video) | Project data region | Up to 60 days; usage records longer | Reveals that a session took place, when, and how long |
| ANIS account contact (developer or owner) | US | Life of the account plus 30 days | Not beneficiary data |

### 6.3 Assessment

- The design keeps direct identifiers and all case content inside the Kingdom.
- It does **not** make the provider's data anonymous. An IP address plus session timing can identify a beneficiary, and their relationship with a counselling service is itself sensitive.
- LiveKit acts as a controller for telemetry. ANIS cannot instruct its deletion as it could for processor data.
- End-to-end encryption would remove the provider's access to media content, not to the metadata above.

---

## 7. Pricing and total cost of ownership

### 7.1 Usage scenarios [ASM, from ANIS-RTC-002 §10.1]

Three sessions per beneficiary per month, two participants, 30 minutes; 10 providers; up to 10 simultaneous sessions (20 connections).

| Beneficiaries | Sessions / month | Participant-minutes | With every session extended by 15 minutes (ceiling, RTC-EXT-04) | Downstream GB, 75 % audio / 25 % video | Downstream GB, 100 % video |
|---:|---:|---:|---:|---:|---:|
| 50 | 150 | 9,000 | 13,500 | 23 | 84 |
| 100 | 300 | 18,000 | 27,000 | 46 | 167 |
| 250 | 750 | 45,000 | 67,500 | 115 | 419 |
| 500 | 1,500 | 90,000 | 135,000 | 230 | 837 |
| 1,000 | 3,000 | 180,000 | 270,000 | 459 | 1,674 |

The ceiling adds 50 %. A more likely case, 30 % of sessions extended by 10 minutes, adds about 10 % [ASM]. Extensions carry no extra charge to the beneficiary (RTC-EXT-10).

### 7.2 LiveKit Cloud monthly cost, USD, excluding VAT [CALC from C1]

Two resources are billed: participant-minutes and downstream data transfer. TURN relay is not priced separately; relayed media counts as data transfer.

| Beneficiaries | Build | Ship, base, 75/25 | Ship, ceiling, 75/25 | Ship, ceiling, 100 % video | Scale, any case |
|---:|---|---:|---:|---:|---:|
| 50 | Not usable (5,000-minute hard cap) | 50 | 50 | 50 | 500 |
| 100 | Not usable | 50 | 50 | 50 | 500 |
| 250 | Not usable | 50 | 50 | 95 | 500 |
| 500 | Not usable | 50 | 61 | 171 | 500 |
| 1,000 | Not usable | 90 | 163 | 381 | 500 |

- Annual subscription: Ship USD 600; Scale USD 6,000 (monthly price times 12; an annual discount was not found [UNK]).
- Ship cannot pin a region. In-Kingdom media routing costs the Scale floor of USD 500 per month.
- Enterprise is priced on request [UNK]. It is the only plan with a contractual SLA.

### 7.3 Self-hosted infrastructure in Saudi Arabia [ASM]

- Planning range kept from ANIS-RTC-002: USD 150 (low), 300 (mid), 600 (high) per month for two media VMs, static addresses, monitoring and backups.
- Indicative check: Oracle lists VM.Standard.E5.Flex at USD 0.039318 per OCPU-hour and USD 0.0026212 per GB-hour [search-reported from the Oracle price table, C17; **not confirmed for the Saudi regions**]. Two VMs with 2 OCPUs and 8 GB come to about USD 145 per month before storage, addresses and monitoring [CALC], consistent with the low end.
- A single VM would cost less and remove redundancy.
- Bandwidth: the media server relays every stream, so its traffic is about twice the downstream figures above. Egress pricing for the Saudi regions was not confirmed [UNK].
- No server was priced by quotation and none was purchased.

### 7.4 Engineering and operations assumptions [ASM, SAR]

| Item | Low | Mid | High |
|---|---:|---:|---:|
| Engineering rate per hour | 150 | 250 | 350 |
| Common integration, one-time hours (all options) | 120 | 200 | 300 |
| Extra self-hosted build, one-time hours (A, C) | 80 | 160 | 240 |
| Signalling Gateway build, one-time hours (C) | 160 | 280 | 400 |
| Monthly operations hours, Cloud (B) | 4 | 8 | 12 |
| Monthly operations hours, self-hosted (A, C) | 12 | 24 | 40 |
| Extra monthly hours for the gateway (C) | 4 | 6 | 8 |
| Extra gateway infrastructure, USD per month (C) | 20 | 40 | 50 |

The gateway figures are new assumptions for this addendum and were not estimated from a design. The others are those of ANIS-RTC-002 §10.6.

### 7.5 TCO, SAR, excluding VAT, 1 USD = 3.75 SAR [CALC]

| Option | Scenario | 12 months, mid | 36 months, mid | 36 months, low to high |
|---|---|---:|---:|---:|
| B — Cloud Ship (no pinning) | 50 beneficiaries | 76,250 | 128,750 | 46,350 to 262,950 |
| B — Cloud Ship (no pinning) | 1,000 beneficiaries, ceiling | 81,335 | 144,005 | — |
| B — Cloud Scale (pinned to Saudi Arabia) | Any | 96,500 | 189,500 | 107,100 to 323,700 |
| A — OSS in Saudi Arabia | Any | 175,500 | 346,500 | 115,050 to 774,000 |
| C — OSS plus gateway | Any | 265,300 | 475,900 | 163,350 to 1,021,550 |

Mid breakdown, 36 months (provider or infrastructure / one-time engineering / operations): Ship 6,750 / 50,000 / 72,000; Scale 67,500 / 50,000 / 72,000; A 40,500 / 90,000 / 216,000; C 45,900 / 160,000 / 270,000.

### 7.6 Not included

| Item | Note |
|---|---|
| VAT at 15 % | Treatment for a foreign digital service depends on the association's registration [ASM]; confirm with its accountant |
| Independent deadline enforcer | Needed under every option; roughly 40 engineering hours and a small VM [ASM] |
| Legal review of the DPA and transfer rules | Unknown |
| Enterprise plan, if a contractual SLA is required | Unknown |
| ANIS application hosting in Saudi Arabia | Needed under every option; outside this comparison |
| Currency risk | None while the SAR peg holds |
| Later migration between options | Not costed |

People cost dominates every option. Provider usage is 5 % to 36 % of the Cloud totals.

---

## 8. Targeted Cloud PoC plan (proposed, not executed)

**Nothing below has been started.** It needs the owner authorizations in §11.

### 8.1 Setup

- The existing isolated PoC harness, pointed at a LiveKit Cloud project instead of the local server. Synthetic identities only. No recording.
- One free Build project. Automatic room creation off. Agent observability off.
- The Build allowance (5,000 minutes, 50 GB) is far above what the tests need.

### 8.2 Tests

| ID | Verification | Method | Build plan |
|---|---|---|---|
| CLOUD-01 | Direct replay of a previously issued token | Reuse a page token after authorization, at 5 s, 90 s, 9 min and 11 min; with and without a back-dated `nbf` | Yes |
| CLOUD-02 | Prevention of legitimate participant displacement | During the replays of CLOUD-01, record whether the connected participant is disturbed, and for how long | Yes |
| CLOUD-03 | Explicit revocation and old-token rejection | Remove with an explicit cutoff; old token must be refused; other participant unaffected | Yes |
| CLOUD-04 | Revocation of a disconnected participant | Participant leaves; revoke; old token refused | Yes |
| CLOUD-05 | Refreshed-token revocation | Capture the refreshed token after 5 minutes; revoke with default and explicit cutoff; compare | Yes |
| CLOUD-06 | Revocation retention and token expiry | Retry the revoked token after 10 minutes with a 10-minute and a longer lifetime | Yes |
| CLOUD-07 | Legitimate reconnection | Network drop and page reload after authorization | Yes |
| CLOUD-08 | Room-generation isolation | Token of an earlier generation against the new room | Yes |
| CLOUD-09 | Unauthorized room creation | Join nonexistent, closed and arbitrary rooms; repeat with a `roomCreate` token; check the setting guard | Yes |
| CLOUD-10 | Automatic session expiry | Normal end at the effective end; verified through the Cloud API | Yes |
| CLOUD-11 | Expiry during total application outage | Stop every PoC process; non-cooperative client; measure continued media | Yes |
| CLOUD-12 | Media-server API failure | Point the harness at an unreachable API address; no firewall change | Yes |
| CLOUD-13 | Session extension and updated deadline | Extend; verify the new end and that the room and connections are kept | Yes |
| CLOUD-14 | Maximum two authorized participants | Third identity; duplicate identity | Yes |
| CLOUD-15 | Audio-only media permissions | Camera publish attempt in audio mode; check omitted permissions are denied explicitly | Yes |
| CLOUD-16 | Provider metadata and privacy controls | Compare what the dashboard shows for a session with §6.2 | **Partly.** The analytics API, region pinning and security reports need Scale |

### 8.3 Limits of a Build-plan experiment

| Limit | Consequence |
|---|---|
| No region pinning | Media uses the nearest region; routing through `saudiarabia` cannot be shown |
| Webhooks cannot reach a loopback harness | Webhook paths need either a public endpoint (a tunnel, which the PoC rules forbid) or are skipped; polling covers the same checks |
| Synthetic identities, but a real IP address and device | The tester's own connection data reaches the provider |
| Terms of Service and DPA | Creating the account accepts them |
| Results on Build | Revocation is not documented as plan-dependent, but behaviour on Scale is not proven by a Build test |

### 8.4 Reading the results

- CLOUD-02 with no disturbance to the connected participant → L-1 is reduced enough to drop the gateway permanently, subject to owner acceptance.
- CLOUD-02 with displacement → Cloud offers no advantage for L-1, and the choice returns to accepting the residual risk or building the gateway.
- CLOUD-11 is expected to fail on Cloud as on OSS. It confirms that the independent enforcer is required.

---

## 9. Recommendation

**Recommended deployment model: none final.** The evidence does not justify a paid plan or a provider selection.

| Position | Reason |
|---|---|
| Keep **Option A** (OSS in Saudi Arabia) as the baseline and fallback | It is the only option that meets the storage requirement under every reading and needs no cross-border decision |
| Treat **Option B** (Cloud) as the conditional candidate | Lowest cost and operations burden, plus native revocation. It depends on two things not yet known: the answer to §2.4, and CLOUD-02 |
| Keep **Option C** (gateway) suspended | It solves only L-1, costs the most, and adds a component to the connection path |
| Build an **independent deadline enforcer** under whichever option is chosen | L-2 is not solved by Cloud or by the gateway |
| If Cloud is later chosen and in-Kingdom media is required | The plan would be Scale (USD 500 per month), not Ship. This is a consequence, not a recommendation to buy |

Decision order suggested: (1) written scope of the storage requirement; (2) free Build experiment; (3) legal view on cross-border processing; (4) deployment model.

---

## 10. Remaining legal and technical limitations

| # | Limitation | Owner of the answer |
|---|---|---|
| 1 | Whether provider-held pseudonymous session records are "beneficiary-related records" that must stay in the Kingdom | Association (AQ-RTC-13) |
| 2 | Lawfulness of cross-border processing of media, signalling, IP addresses and telemetry; adequacy of a DPA with no Saudi transfer terms; provider as controller for telemetry | Legal (LQ-RTC-01, LQ-RTC-05, new LQ-RTC-07) |
| 3 | Whether pseudonymous identifiers and connection metadata are personal data | Legal (LQ-RTC-05) |
| 4 | Every Cloud capability in §3 is documentation only until tested | Owner authorization (§11) |
| 5 | Replay displacement (L-1) under Cloud | CLOUD-02 |
| 6 | No provider-side session deadline (L-2) | Design of the independent enforcer |
| 7 | 10-minute revocation retention; refreshed tokens can outlive a default cutoff | Token lifetime policy; CLOUD-05, 06 |
| 8 | Single Saudi location without redundancy; no failover when pinned | Owner risk decision; `me` group only if UAE processing is lawful |
| 9 | No contractual SLA below Enterprise | Owner; association |
| 10 | Telemetry retention up to 60 days with no documented per-record deletion | Provider question before any contract |
| 11 | Saudi hosting prices, egress prices, Enterprise price, annual discounts | Not confirmed |
| 12 | ANIS-RTC-001 (generated) still describes RTC-DEC-09 as deferred | Synchronize at the next requirements revision; not changed now |

---

## 11. Next steps requiring owner authorization

| # | Step | What it authorizes |
|---|---|---|
| 1 | Create one LiveKit Cloud account and one Build project for the experiment | Account creation; acceptance of LiveKit's Terms of Service and DPA; the tester's IP address and device data reaching the provider. No payment method, if the sign-up allows it |
| 2 | Choose the project data region for that project (EU or US) | Immutable for the project |
| 3 | Run CLOUD-01 to 16 with synthetic identities | External tests from the PoC machine |
| 4 | Decide whether a temporary public webhook endpoint may be used, or webhooks are skipped | Exception to the "no tunnels" PoC rule |
| 5 | Ask the association for the written scope of the storage requirement (AQ-RTC-13) | An external communication by the owner |
| 6 | Commission legal review of cross-border processing (LQ-RTC-07) | Possible cost |
| 7 | Confirm that the independent deadline enforcer is to be designed | Study work only |
| 8 | Commit this documentation | Git commit; nothing has been committed |

Not requested: any paid plan, any server, production integration, or resumption of the gateway.

---

## 12. Official sources (read 2026-12-07)

| # | Source | Used for |
|---|---|---|
| C1 | LiveKit Cloud pricing — https://livekit.com/pricing (machine-readable copy: https://livekit.com/pricing.md) | Plans, allowances, overage, feature matrix |
| C2 | Quotas and limits — https://docs.livekit.io/deploy/admin/quotas-and-limits/ | Hard cap on Build; shared free allowance |
| C3 | Access tokens and grants — https://docs.livekit.io/frontends/authentication/tokens/ | Revocation, refresh, expiry, grants, identity warning |
| C4 | Participant management — https://docs.livekit.io/intro/basics/rooms-participants-tracks/participants/ | Identity rule, removal, explicit cutoff |
| C5 | Room service API — https://docs.livekit.io/reference/other/roomservice-api/ | `RemoveParticipant`, `UpdateParticipant`, `CreateRoom`, `DeleteRoom` |
| C6 | Room management — https://docs.livekit.io/intro/basics/rooms-participants-tracks/rooms/ | Automatic room creation setting |
| C7 | Webhooks — https://docs.livekit.io/intro/basics/rooms-participants-tracks/webhooks-events/ | Signing, retries, no delivery guarantee |
| C8 | Encryption — https://docs.livekit.io/transport/encryption/ | End-to-end encryption |
| C9 | Terms of Service (updated 2026-11-19) — https://livekit.com/legal/terms-of-service | Availability is an objective only |
| C10 | Regions and endpoints (region list updated 2026-10-25) — https://docs.livekit.io/deploy/admin/regions/endpoints/ | `saudiarabia`, `me`, redundancy |
| C11 | Region pinning — https://docs.livekit.io/deploy/admin/regions/region-pinning/ | Plan, enablement, no failover |
| C12 | Project data region — https://docs.livekit.io/testing/observability/data-residency/ and https://docs.livekit.io/deploy/admin/regions/data-residency/ | US and EU only; immutable |
| C13 | Data Processing Addendum (updated 2026-11-24) — https://livekit.com/legal/data-processing-addendum | Pinning scope, retention, controller role, incident notice |
| C14 | Sub-processors (updated 2026-09-10) — https://livekit.com/legal/sub-processors | Subprocessor list |
| C15 | Security — https://livekit.com/security | Certifications claimed, transport encryption |
| C16 | Analytics API — https://docs.livekit.io/deploy/admin/analytics-api/ | Session record fields; Scale plan |
| C17 | Oracle compute pricing — https://www.oracle.com/cloud/compute/pricing | Indicative VM rate, search-reported |

Vendor statements about certifications and availability are recorded as claims, not as verified facts.

---

## 13. Change log

| Version | Date | Change |
|---|---|---|
| 0.1 (status note) | 2026-12-07 | Status changed to historical reference following the owner's selection of LiveKit OSS; no content changed |
| 0.1 | 2026-12-07 | First issue. Records the RTC-DEC-09 storage requirement, reassesses LiveKit Cloud against the RTC-04 findings, compares options A, B and C, and proposes CLOUD-01 to 16 |
