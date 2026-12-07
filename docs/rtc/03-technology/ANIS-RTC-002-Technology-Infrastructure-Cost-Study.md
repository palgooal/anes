# ANIS-RTC-002 — RTC-03 Technology, Infrastructure and Cost Study

| Field | Value |
|---|---|
| Document ID | ANIS-RTC-002 |
| Study stage | RTC-03 (technology, infrastructure and cost) |
| Version | 0.2 |
| Status | **Owner Accepted — Study Basis with Open Dependencies** — accepted by the owner on 2026-12-06 as the basis for the authorized isolated technical experiment (RTC-04), with ten engineering findings (RTC-ST-F01 to F10). Not production approval, legal approval, association approval, provider selection or spending authorization. Corrections and dispositions: §19. Where an earlier section conflicts with §19, §19 prevails (RTC-OPS-01, RTC-OPS-12 unchanged) |
| Date | 2026-12-06 |
| Research and pricing date | 2026-12-06. Prices are in USD as published by each provider on that date unless stated otherwise; SAR conversions use the fixed peg 1 USD = 3.75 SAR |
| Baseline | ANIS-RTC-001 revision 0.2.1 (**Owner Accepted — Study Baseline**, 135 active requirements); RTC Decision Matrix 0.2.1 (RTC-DEC-01 to 16); Pending Association and Legal Approvals Register 0.2.1 (AQ-RTC, LQ-RTC, OQ-RTC) |
| Answers | RTC-OPS-02 (Managed / Self-Hosted / Hybrid compared), RTC-OPS-03 (12- and 36-month TCO), RTC-OPS-04 (cost model scope), RTC-OPS-05/06 (usage limits and budget alerts studied), RTC-OPS-13 (SLA evaluation), RTC-OPS-14 (BC/DR), RTC-NFR-06 (capacity scenarios), RTC-NFR-10 (adapter principle), RTC-CMP-03 (provider-side participant limit as selection criterion), RTC-ENC-04/06/09/10/11 (encryption study items), RTC-PRV-02 (residency study input), OQ-RTC-03 (deployment model input), OQ-RTC-04 (device-switching input) |
| Does not answer | LQ-RTC-01 (residency), LQ-RTC-06 (E2EE position), AQ-RTC-01 (scope), AQ-RTC-10 (budget). Those remain with LEGAL and ASSOC |
| Companion study | RTC-02 privacy study (provider privacy facts in §13.5 are provided for reconciliation) |
| Language | English draft for review; official version to follow the project Arabic convention after approval |
| Independent review | Not reviewed |

> **Reading rule.** Every statement is tagged where it matters: **[DOC]** documented fact with a numbered source (§16); **[ASM]** study assumption; **[CALC]** calculated estimate from [DOC] and [ASM] inputs; **[PROP]** proposal for owner review; **[UNK]** unknown; **[PoC]** needs proof of concept (RTC-04). Marketing statements are not treated as verified capability. Nothing here was tested.

---

## 1. Executive summary

| # | Finding | Tag |
|---|---|---|
| 1 | **Server-mediated media (SFU) is the preferred architecture for ANIS; peer-to-peer is technically possible but a weaker fit.** The baseline asks for provider-side participant limits (RTC-CMP-03), verified server-side removal (RTC-FR-12), server-enforced audio-only (RTC-SEC-14) and no peer IP exposure. With P2P these controls move to the application and to forced TURN relay, and cannot be enforced media-side in the same way (RTC-ST-F10) | [DOC]/[PROP] |
| 2 | **The current ANIS hosting account is not suitable for the media plane, as assessed from its documented shared-hosting limits.** This is a statement about the current account type, not about every cPanel/WHM server: a WHM server with root access and dedicated IPs is an ordinary Linux host. The limits of the actual account (root, UDP ranges, daemons, dedicated IP) were not tested on the server (RTC-ST-F10). The Laravel application can stay where it is | [DOC]/[ASM] |
| 3 | **Seventeen candidates were screened; three remain on the shortlist**: (1) **LiveKit Cloud** (Model A), (2) **LiveKit open-source self-hosted in a Saudi cloud region** (Model B, with a Hybrid C variant), (3) **Daily** (Model A alternative) | [CALC] |
| 4 | **LiveKit is the only candidate that documents every mandatory gate item**: source-restricted publish grants (`canPublishSources`), room `max_participants`, single-identity rule ("only the most recent one to join can remain"), `RemoveParticipant` with token revocation on Cloud, signed webhooks with event IDs, region pinning that includes a **`saudiarabia`** group, an E2EE option, and the same API on Cloud and self-hosted (portability) | [DOC] |
| 5 | **Daily documents most gate items** (`canSend` permissions, `max_participants`, eject REST API with ban, HMAC-signed webhooks), but it has **no Middle East media region** (nearest: Mumbai, Frankfurt), no documented single-identity enforcement and an unverified E2EE position | [DOC]/[UNK] |
| 6 | **Usage cost is small compared with engineering and operations cost.** At the 75/25 audio/video mix, provider usage ranges from **USD 0 to 304 per month** across 50–1,000 beneficiaries (Daily), **USD 50–90** (LiveKit Cloud Ship, no region pinning) or **USD 500 flat** (LiveKit Cloud Scale, needed for region pinning). Common integration engineering (SAR 18,000–105,000 one-time) and operations hours dominate the 12- and 36-month TCO | [CALC] |
| 7 | **Self-hosting roughly doubles 36-month TCO** at the mid assumption (SAR ~346,500 against ~122,000–189,500 for managed options) because of patching, monitoring, on-call and DR. Its benefit is control over residency and metadata, not cost | [CALC] |
| 8 | **The preferred option depends on the legal residency outcome (LQ-RTC-01, RTC-DEC-09)** and is conditional (§14): strict in-Kingdom residency of media and metadata → Model B self-hosted LiveKit in a Saudi region; in-Kingdom media routing with contractual safeguards for metadata → LiveKit Cloud Scale pinned to `saudiarabia`; regional or foreign processing allowed → LiveKit Cloud Ship (Daily as the alternative) | [PROP] |
| 9 | **No recommendation is unconditional.** LQ-RTC-01, RTC-DEC-09, AQ-RTC-01, AQ-RTC-10 and LQ-RTC-06 are unresolved. No spending before MVP launch and explicit authorization (RTC-OPS-01) | [DOC] |
| 10 | **Twilio Video is available again.** Twilio reversed its end-of-life plan in October 2024. It was eliminated on fit (no Middle East region, highest unit price among the shortlisted options, weaker duplicate and audio-only controls), not on availability | [DOC] |
| 11 | **Reconciled with the privacy study (ANIS-RTC-003; §14.3, §19):** data sensitivity, lawful basis, transfer rules and residency are separate questions for counsel. Sensitive data does not by itself require Saudi-only hosting. Saudi-only self-hosting is kept as the **conservative planning scenario**, not a legal conclusion. LiveKit Cloud keeps project data in the US or EU, so the cross-border transfer rules are engaged for it; Daily has no Middle East region and its sub-processor list was not found | [PROP] |

---

## 2. Technology fundamentals (focused on ANIS decisions)

### 2.1 Building blocks

| Concept | What it is | ANIS consequence |
|---|---|---|
| **WebRTC** | Browser standard for real-time audio and video: `getUserMedia` (capture), `RTCPeerConnection` (transport), DTLS-SRTP (mandatory media encryption), ICE (connectivity) | Built into every target browser (RTC-DEV-01/02). No plug-in and no native app (RTC-DEV-03) [DOC] |
| **Signaling** | Exchange of session descriptions (SDP) and ICE candidates. WebRTC does not define it | Managed SDKs and LiveKit OSS supply signaling over secure WebSocket. **No Reverb or Pusher is needed** (RTC-NFR-04) [DOC] |
| **ICE / STUN** | ICE collects candidate addresses; STUN reveals the public address behind NAT | Works for most home and mobile networks [DOC] |
| **TURN** | Relay server for clients that cannot connect directly (symmetric NAT, UDP-blocking firewalls). TURN over TLS on port 443 passes most corporate firewalls | **Needed in every model**, including P2P. Relayed traffic is billed (managed) or carried (self-hosted). Relay share is unmeasured; this study assumes **15–30 %** [ASM] |
| **Media transport encryption** | DTLS-SRTP is mandatory in WebRTC; signaling over TLS | Satisfies RTC-ENC-02 baseline. **Not E2EE**: an SFU decrypts SRTP hop by hop (RTC-ENC-03) [DOC] |

### 2.2 Topologies

| Topology | How media flows | Strengths | Weaknesses for ANIS |
|---|---|---|---|
| **P2P (mesh)** | Browser ↔ browser directly (TURN when needed) | No media server cost for direct calls; lowest latency | **Cannot enforce a participant limit media-side** (any holder of signaling access can offer a connection); **removal relies on the client** or on tearing down signaling, so verified disconnection (RTC-FR-12) is weak; **each peer learns the other's IP addresses** (privacy); TURN still required; no server-side audio-only enforcement (the sender's browser decides what it publishes); quality telemetry only from clients |
| **SFU** (Selective Forwarding Unit) | Each browser sends once to the server; the server forwards streams without decoding | Server controls who joins, what each participant may publish, removal, room lifetime; IPs hidden between participants; simulcast and adaptation; server-side events (webhooks) | Server operation or provider cost; SFU decrypts SRTP (no E2EE unless insertable streams are used) |
| **MCU** (Multipoint Control Unit) | Server decodes, mixes and re-encodes | One stream per client | High CPU cost, added latency; unnecessary for two participants |

**Comparison for a 1:1 session** [PROP]: the bandwidth benefit of P2P is small for two participants, while the control benefits of an SFU map directly onto mandatory requirements RTC-CMP-03, RTC-FR-12, RTC-SEC-14, RTC-BR-09 and RTC-OUT-04. **Study position: SFU (server-mediated) for both audio and video modes.** Some providers can switch 1:1 calls to P2P automatically (Daily's P2P mode, for example); such switching should be **disabled** for ANIS so that enforcement stays server-side [PROP].

### 2.3 Codecs and adaptation

| Item | Fact | ANIS use |
|---|---|---|
| **Opus** (audio) | Mandatory-to-implement in WebRTC; 6–510 kbps; built-in FEC and DTX | Audio-only mode. Study estimate **~40 kbps per stream including overhead** [ASM] |
| **VP8 / H.264** (video) | Both mandatory-to-implement in WebRTC browsers | Safe baseline for Safari/iOS and Android |
| **VP9 / AV1** | Better compression; uneven hardware support on older mobiles; higher CPU | Optional; only after PoC on low-end Android [PoC] |
| **Simulcast / SVC** | Sender encodes several qualities; SFU forwards the one each receiver can take | Keeps calls usable on weak mobile links. Study estimate **720p ~1.0–1.5 Mbps** per published stream [ASM] |
| **Adaptive bitrate / dynacast** | Congestion control lowers bitrate; SFU pauses layers nobody watches | Reduces bandwidth on mobile data |

### 2.4 Reconnection, permissions, E2EE and lifecycle

| Topic | Fact | ANIS consequence |
|---|---|---|
| **Reconnection** | ICE restart and SDK-level resume recover short network losses and Wi-Fi ↔ cellular switches. LiveKit: "Expiration time only impacts the initial connection, and not subsequent reconnects" [DOC #4] | Provider resume bypasses Laravel unless the token is short and the generation is checked. Design: short-TTL tokens, server-side revalidation on every new token (RTC-SEC-03), removal on revocation (RTC-FR-12). Behaviour at screen lock and backgrounding [PoC] |
| **Permissions** | `getUserMedia({audio:true, video:false})` prompts **only for the microphone** | Audio-only booking never requests the camera (RTC-DEV-06) if the SDK is configured not to pre-acquire the camera. Verify per SDK [PoC] |
| **Autoplay** | Browsers block audible autoplay without a user gesture; iOS requires a tap | "Join" button gesture starts audio playback |
| **E2EE** | Insertable Streams / `RTCRtpScriptTransform` let the browser encrypt frames before the SFU (SFrame-style). Keys must be distributed by the application. LiveKit documents E2EE with a shared-key provider or a custom key provider; "Signaling messages and API calls are not end-to-end encrypted" [DOC #6] | E2EE remains **deferred** (RTC-DEC-12). Limits: metadata (who, when, how long, IPs at the SFU) stays visible (RTC-ENC-12); key handling falls to Laravel (RTC-ENC-06); browser support differs (Safari through `RTCRtpScriptTransform`) [PoC]; incompatible with server-side recording (future RTC-FR-15) unless a recorder holds keys |
| **Room lifecycle** | Rooms are created by API or on first join, closed on `DeleteRoom` (all participants disconnected [DOC #5]), on empty timeout or at expiry | One room per booking per generation (RTC-FR-07). **Disable automatic room creation** so only Laravel creates rooms [PROP] |
| **Participant lifecycle** | Token issued → join → publish/subscribe → leave / removed / duplicate replaced → webhook events | Join, leave and interruption captured (RTC-OUT-04) without outcome effects (RTC-OUT-03) |

---

## 3. Candidate discovery and elimination

Availability was checked for **new** integrations on 2026-12-06. "Eliminated" means not carried to the weighted evaluation; it is not a judgement of product quality.

| # | Candidate | Status verified (2026-12-06) | Kept / eliminated | Reason | Sources |
|---|---|---|---|---|---|
| 1 | **LiveKit Cloud** | Available; public plans Build/Ship/Scale/Enterprise | **Kept (shortlist)** | Documents every gate item; `saudiarabia` and `me` region groups for pinning (Scale plan or higher); vanilla JS SDK; Laravel-usable via community PHP SDK or JWT + Twirp/REST | #1–#9 |
| 2 | **LiveKit OSS self-hosted** (Apache-2.0) | Active open-source project; self-hosting docs current | **Kept (shortlist)** | Same API and SDK as LiveKit Cloud (portability); deployable in a Saudi cloud region for residency; embedded TURN | #10, #11 |
| 3 | **Daily** | Available; pay-as-you-go | **Kept (shortlist)** | Documents `canSend` audio-only permission, `max_participants`, eject API with ban, HMAC-signed webhooks, `eject_at_room_exp`; lowest usage cost at small volume. **Gaps:** no Middle East `geo` value, duplicate identity custom, E2EE unknown | #12–#16 |
| 4 | Agora | Available | Eliminated | No documented provider-side **channel participant limit** (removal is reactive via kicking-rule API, rate-limited 10 QPS); geofencing only to broad areas (Asia, Europe, …) with no documented Saudi zone; no official PHP server SDK (token builder only). Fails RTC-CMP-03 gate as documented | #17–#19 |
| 5 | Twilio Video | **Available**; end-of-life (announced March 2024 for 2026-12-05) **reversed October 2024**; FAQ states it accepts new customers | Eliminated | No Middle East region documented; USD 0.004 per participant-minute with no audio-only rate; adds no capability over shortlisted options | #20, #21 |
| 6 | Jitsi Meet / JVB self-hosted (Apache-2.0) | Active | Eliminated | Participant limit and audio-only publish restriction require Prosody modules and custom JWT handling; iframe-first integration, low-level `lib-jitsi-meet` for custom RTL UI; higher operational complexity than LiveKit for the same Model B outcome | [UNK] details; #22 |
| 7 | 8x8 JaaS (Jitsi as a Service) | Available; MAU pricing (USD 99 / 300 MAU tier; overage USD 0.99/MAU per one regional page) | Eliminated | No documented server-enforced audio-only grant; iframe-centred UI; MAU billing and regional page discrepancies; no Saudi region documented | #22 |
| 8 | mediasoup (ISC licence) | Active library | Eliminated | Media library, not a product: signaling, rooms, auth, TURN, webhooks and SDK all custom (Node.js process). Highest build effort | repo licence [ASM: re-verify] |
| 9 | Janus Gateway (GPL-3.0) | Active | Eliminated | Plugin-based gateway; custom signaling and room authorization; GPL obligations to review; heavy custom work | repo licence [ASM: re-verify] |
| 10 | Vonage Video API | Available; price shown inconsistently (USD 0.0041 in support articles, USD 0.0052 on pricing page) | Eliminated | Official pricing page refused automated fetch (HTTP 403); conflicting rates; no Saudi region documented; no advantage over shortlisted options | #23 |
| 11 | Amazon Chime SDK | Available (end-user Amazon Chime ended 2026-02-20; SDK explicitly unaffected; some SDK features ended in 2026) | Eliminated | AWS Saudi region announced for December 2026 but **launch not verified**; media regions require AWS region table; product-line contraction risk; no PHP-first advantage | #24, #25 |
| 12 | Cloudflare Realtime SFU | Available; USD 0.05/GB egress after 1,000 GB free (SFU + TURN) | Eliminated | Low-level SFU without rooms, participant limits, removal or webhooks: all custom (for example Workers/Durable Objects); anycast terminates media at the nearest point of presence, but data localization for Realtime is **not documented** | #26 |
| 13 | Cloudflare RealtimeKit (former Dyte) | Available; USD 0.0005 audio-only / 0.002 audio-video per participant-minute, 10,000 minutes included | Eliminated (watch list) | Presets document `can_produce` per media (audio-only possible) and `kick_participant`; **meeting participant limit, webhook signing and identity rules not verified**; product lineage recently changed | #27, #28 |
| 14 | Zoom Video SDK | Available; 10,000 free minutes then USD 0.0035/min | Eliminated | Proprietary stack; definition of billable minute unclear; no documented server-enforced audio-only grant or Saudi media region | #29 |
| 15 | 100ms | Operating (docs live); ownership status unclear in sources | Eliminated | Primary-source status not established; no Saudi region documented | #30 |
| 16 | Whereby Embedded | Available; USD 9.99/month + USD 0.004 per participant-minute | Eliminated | Prebuilt embedded room; limited custom RTL UI; no server-enforced audio-only grant documented | #31 |
| 17 | coturn alone + P2P (Element Call style) | coturn active (BSD licence) | Eliminated | P2P cannot meet RTC-CMP-03, RTC-FR-12 and RTC-SEC-14 media-side (§2.2); exposes peer IPs | §2.2 |

---

## 4. Deployment models (separated from application architecture)

**Application architecture is the same in every model** [PROP]: booking rules, join policy, token issuance, outbox, webhooks, audit and UI stay in Laravel (RTC-NFR-10). The deployment model only decides **who operates the media plane** (SFU, TURN, signaling) and **where it runs**.

| Aspect | **A — Managed** | **B — Self-hosted** | **C — Hybrid** |
|---|---|---|---|
| Definition | Provider operates SFU, TURN and signaling (LiveKit Cloud, Daily) | ANIS operates LiveKit OSS (SFU + embedded TURN) on dedicated VMs in a chosen cloud region | Laravel business logic plus media on **two** backends behind the same adapter: e.g. self-hosted LiveKit in KSA as primary and LiveKit Cloud as standby (or the reverse) |
| Media location | Provider region (pinnable on LiveKit Scale; Daily `geo` without Middle East) | Exactly where ANIS deploys (Saudi region possible) | Primary in KSA; standby may be outside KSA, only if legally allowed |
| Metadata / logs location | Provider's project data region (LiveKit: US or EU; Daily: US-based service) [DOC #8] | ANIS-controlled | Mixed; standby activation moves metadata abroad |
| Who patches and monitors | Provider (media); ANIS (Laravel) | ANIS (everything) | ANIS (primary) + provider (standby) |
| Staff need | Low | Medium-high (Linux, networking, WebRTC) | Highest |
| Cost profile | Usage-based or plan fee | Fixed VMs + people | Both |
| Exit | API + SDK switch through adapter | Already owned | Built-in |
| cPanel role | Laravel stays on cPanel | Laravel on cPanel; media on separate VMs | Same as B |

---

## 5. Capability matrix vs mandatory eligibility criteria

Legend: **Doc** documented (source #); **Custom** needs ANIS implementation on top of documented primitives; **PoC** must be proven in RTC-04; **Unsup** unsupported; **Unk** unknown. Columns cover the three shortlisted candidates and two eliminated references for transparency.

| # | Criterion (requirement) | LiveKit Cloud | LiveKit self-hosted | Daily | Agora (ref.) | Cloudflare RealtimeKit (ref.) |
|---|---|---|---|---|---|---|
| E01 | Browser-embedded audio and video (FR-01/02) | Doc #2 | Doc #10 | Doc #12 | Doc #17 | Doc #27 |
| E02 | Vanilla JS / ESM SDK bundled by Vite (NFR-04) | Doc (`livekit-client` npm, framework-free) #2; PoC for Vite bundle size | Same | Doc (`@daily-co/daily-js` call object, no Prebuilt) #12; PoC | Doc (Web SDK) | Doc (web-core); PoC |
| E03 | Laravel-compatible server API (PHP SDK or REST + JWT) | Doc: community PHP SDK listed by LiveKit (`agence104/livekit-server-sdk`, v1.3.5, 2026-03) #9; or JWT + Twirp/HTTP | Same | Doc: REST API + meeting tokens #13 | Partial: token builder; REST with Basic auth #18 | Doc: REST API #27 |
| E04 | Audio-only without camera permission (DEV-06) | Custom: create only microphone track; PoC | Same | Custom: `startVideoOff` and no camera acquisition; PoC | PoC | PoC |
| E05 | **Server-enforced audio-only publish** (SEC-14) | **Doc**: `canPublishSources: [microphone]` in token #4 | **Doc** #4 | **Doc**: `permissions.canSend: ['audio']` #13 | Partial: ban `publish_video` rule after join #18 | Doc: preset `video.can_produce: NOT_ALLOWED` #28 |
| E06 | **Exactly two participants enforced media-side** (CMP-03) | **Doc**: room `max_participants` #5; PoC to prove third join refused | **Doc** #5 | **Doc**: room `max_participants` #13 | **Unsup / Unk** (no channel limit documented) | Unk |
| E07 | Session-scoped tokens (SEC-02, CMP-13) | Doc: room-bound JWT, identity `sub`, TTL #4 | Doc #4 | Doc: meeting token bound to room, `exp`, `nbf` #13 | Doc (token with channel + uid + expiry) | Doc (participant auth token) |
| E08 | **Duplicate identity prevention** (FR-20, CMP-14) | **Doc**: "only the most recent one to join can remain" #5 (matches OQ-RTC-04 proposal) | **Doc** #5 | **Custom**: no documented single-session rule; detect via `participant.joined` (`session_id`) and eject older session #14/#15; PoC | Unk | Unk |
| E09 | Participant revocation (FR-11) | Doc: `RemoveParticipant`; source #5 states that on Cloud it also revokes the token (not practically verified) | Doc: removal disconnects; **the token stays valid until expiry on self-hosted** #4. A Laravel-side generation check does **not** stop a direct connection with that token (§19.1; RTC-04) | Doc: eject with `ban` #15 | Doc: kicking rule #18 | Doc: kick participants API (#27 family) |
| E10 | **Actual disconnection, verifiable** (FR-12) | Doc removal + `participant_left` webhook + `ListParticipants`; PoC for timing | Same | Doc eject + `participant.left` + presence API; PoC | Doc kick + user-list API | PoC |
| E11 | Room lifecycle (FR-07, FR-10) | Doc: create/delete room; delete disconnects all #5; empty timeout | Same | Doc: `nbf`, `exp`, `eject_at_room_exp`, `eject_after_elapsed` #13 | Custom (token expiry `privilegeExpiredTs`) #18 | PoC |
| E12 | Signed webhooks (SEC-07) | Doc: JWT in `Authorization` with sha256 of body; event `id`, `createdAt`; sequenced delivery, no guarantee #7 | Doc #7 | Doc: HMAC-SHA256 with `X-Webhook-Signature`/`X-Webhook-Timestamp`; "roughly, but not strictly" ordered; dedupe guidance #14 | Doc (NCS signature) [not fetched] | Unk |
| E13 | Reconnection (FR-09, DEV-10) | Doc (SDK resume); PoC per platform | Same | Doc (SDK); PoC | Doc; PoC | PoC |
| E14 | Metadata without media access (OUT-10, ADM-13) | Doc: webhooks + server API expose participants/tracks, not media | Same | Doc: webhooks, presence | Doc | Unk |
| E15 | No mandatory recording (FR-15) | Doc: recording (Egress) is opt-in | Same | Doc: `enable_recording` optional | Doc (Cloud Recording separate) | Doc |
| E16 | **No silent admin participation** (ADM-02/03) | **Risk flag**: token grant `hidden` exists #4; also `roomAdmin`. Mitigation: Laravel never issues `hidden`/admin grants; audit token claims [PROP] | Same | Risk flag: `hasPresence: false` style hidden participants exist in Daily token permissions [UNK exact field verified]; same mitigation | Unk | Unk |
| E17 | Mobile browsers (DEV-02) | Doc claim; PoC | Same | Doc claim; PoC | Doc claim; PoC | PoC |
| E18 | Custom Arabic RTL UI (DEV-11) | Custom (headless SDK) | Same | Custom (call object, not Prebuilt) | Custom | Custom (UI kit or core) |
| E19 | Mandatory encrypted transport (ENC-01/02) | Doc: DTLS-SRTP (WebRTC), TLS signaling #6; TURN/TLS | Doc: ANIS must supply trusted TLS certs #11 | Doc (WebRTC); TURN/TLS PoC | Doc | Doc |
| E20 | E2EE capability and limits (ENC-04/10/11) | Doc: built-in shared-key or custom key provider; signaling not E2EE #6 | Same | **Unk** | Doc claim (built-in media encryption) [not verified] | Unk |
| E21 | Data residency and subprocessor transparency (PRV-02) | Doc: region pinning incl. `saudiarabia` (media/signaling) #3, #8; project data region US or EU only #8; DPA and subprocessor list published #33 | ANIS-controlled (choice of Saudi cloud) | Partial: `geo` has no Middle East value #13; DPA on request #34; subprocessor list not found [UNK] | Partial: area codes without Saudi zone #19 | Unk |
| E22 | Monitoring | Doc: Cloud analytics; webhooks | Custom: Prometheus metrics endpoint in OSS [ASM: verify] | Doc: metrics retention 1 day (no card) / 3 days (card) #12 | Doc (Agora Analytics) | Unk |
| E23 | Manual fallback compatibility (FR-13) | Doc: verified removal before link activation (E09/E10) | Same | Same | Same | Same |

---

## 6. Mandatory eligibility gate (before scoring)

Gate items: E01, E02, E03, E05, E06, E07, E08, E09, E10, E12, E19, E23 must be **Doc** or **Custom on documented primitives**; E16 must be **controllable by ANIS**; E21 must be **assessable** (documented enough for LEGAL to judge). A **PoC** mark does not fail the gate but becomes an RTC-04 exit criterion.

| Candidate | Gate result | Blocking or conditional items |
|---|---|---|
| LiveKit Cloud | **Conditional** (documented; requires PoC and contractual verification; not tested in RTC-04) | E06/E08/E10 timing and behaviour to be proven; E16 hidden and admin grants must never be issued (§19.5) |
| LiveKit self-hosted | **Conditional** (documented; requires PoC verification) | E09: removal does not invalidate a previously issued token; complete revocation is **not demonstrated** (§19.1); termination during infrastructure failure open (§19.3); operations burden |
| Daily | **Conditional pass** | E08 custom (reactive duplicate ejection); E20 unknown (allowed: E2EE deferred); E21 no Middle East region — passes the gate as "assessable" but fails any KSA-residency condition |
| Agora | **Fail** | E06 no documented provider-side participant limit (RTC-CMP-03) |
| Cloudflare RealtimeKit | **Unknown → not scored** | E06, E08, E12 not verified |
| Twilio Video | **Not scored** (eliminated on fit, §3) | E21 no Middle East region; no audio-only price |
| Others (§3 rows 6–17) | Not scored | Reasons in §3 |

---

## 7. Integration architecture

### 7.1 Component flow

```mermaid
flowchart LR
  subgraph Laravel["ANIS (Laravel, business logic, authoritative)"]
    BE[Booking Engine] --> SCM[Session Communication Manager]
    SCM -->|mode = LNK| LNK[External link module LNK unchanged]
    SCM -->|mode = RTC| JP[RTC Join Policy RTC-BR-01]
    JP --> ENG[Unified RTC Engine audio / video modes]
    ENG --> OB[(Outbox table)]
    OB --> W[Queue worker after commit]
    W --> AD[Provider Adapter interface]
    WH[Webhook endpoint verify, dedupe, order] --> ENG
    REC[Reconciliation job scheduler] --> AD
    AUD[(Audit no content)]
    ENG --> AUD
  end
  AD -->|server API: rooms, participants| P[(RTC provider or self-hosted SFU)]
  P -->|signed webhooks| WH
  B[Browser: Blade + vanilla JS + provider SDK] -->|fetch: preflight, token| JP
  B <-->|WebRTC media DTLS-SRTP, TURN/TLS 443| P
```

### 7.2 Responsibilities

| Responsibility | Laravel server | Browser (vanilla JS) | Provider / SFU |
|---|---|---|---|
| Authorization and join policy (BR-01, SEC-01) | **Owns** | Displays only | — |
| Token issuance (scoped, short TTL, audio-only grant) | **Owns** (secret never in browser, SEC-02) | Receives token via `fetch` | Validates signature, enforces grants |
| Participant limit (CMP-02/03) | Token issuance check | — | **Enforces** `max_participants` |
| Duplicate identity (FR-20) | Single identity per participant per room/generation | Handles "replaced" disconnect message (Arabic) | Disconnects older connection (LiveKit) / ANIS ejects (Daily) |
| Removal and verification (FR-12) | Requests via outbox; verifies via API/webhook; alerts | Shows ended state | Disconnects |
| Timer and termination (FR-10, FR-19, NFR-13) | Server time; schedules close at `ends_at` | Shows remaining time from server offset | Room deletion / `eject_at_room_exp` |
| Device selection, preflight (FR-04/05) | Preflight window only | **Owns** (local, no media sent) | — (or connectivity test without publishing) |
| Telemetry (OUT-04 to 12) | Stores events; computes shared duration; labels completeness | Optional `getStats` summary without content | Emits webhooks |
| Audit (SEC-11) | **Owns** | — | — |

### 7.3 Reliability mechanisms [PROP]

| Mechanism | Design |
|---|---|
| **Transactional outbox** (SEC-05) | Booking change + local RTC state + outbox row in one DB transaction. Worker sends provider calls **after commit**. No remote call inside a DB transaction |
| **Idempotency** | Key = `(booking_id, room_generation, operation)`. Room names derive from opaque booking reference + generation + environment kind (e.g. `live-<opaque>-g3`), so a retried create is harmless; delete/remove treat "not found" as success |
| **Retry and dead-letter** | Bounded exponential backoff; dead-letter after exhaustion with alert (OPS-08) |
| **Reconciliation** | Scheduler compares provider room/participant lists with local state every few minutes and at `ends_at`; removes unknown participants (BR-09); closes orphan rooms. **This depends on the scheduler, the queue worker, the application and the provider API all being available; it does not guarantee termination** (§19.3) |
| **Webhook processing** (SEC-07) | Verify signature on raw body (LiveKit JWT with body hash; Daily HMAC with timestamp); reject outside timestamp window; store provider `id` with unique index for dedup; Daily join/leave dedup on `type` + `session_id` [DOC #14]; order by provider time + generation; ignore stale generation; store provider time and receipt time separately (OUT-12) |
| **Server time** | All windows from server clock; browser gets server offset in token response |
| **Room generations** (SEC-15) | Revocation increments generation; new room (new name) per generation; ANIS refuses to issue tokens for, and ignores webhooks from, older generations. This is an **ANIS-side** control: it does not invalidate a token already issued for the old room (§19.1) |
| **Fail-closed** (SEC-06, NFR-09) | Provider or queue outage: booking still commits; no new tokens; revocations queue |
| **Demo/Live isolation** (SEC-13) | Separate provider projects/API keys/webhook secrets per kind; LiveKit supports separate projects; self-hosted: separate key sets or separate servers |
| **Manual fallback** (FR-13) | Admin action → revoke in DB → outbox remove → verify participant gone → only then activate LNK; unverified → blocked and escalated |
| **Portability** | Adapter interface below; provider-specific room/token/webhook code isolated; replacement still needs integration work (NFR-10) |

### 7.4 Adapter sketch (pseudocode only; not repository code)

```text
interface RtcProviderAdapter
    createRoom(RoomSpec spec, IdempotencyKey key): RoomRef
        // spec: name, maxParticipants = 2, emptyTimeout, closesAt, kind (demo/live)
    deleteRoom(RoomRef room, IdempotencyKey key): Result          // "not found" = success
    issueParticipantToken(RoomRef room, ParticipantSpec p, Ttl ttl): OpaqueToken
        // p: opaqueIdentity, mode (audio | video), canSubscribe = true,
        //    never hidden, never admin; audio mode => publish sources = [microphone]
    removeParticipant(RoomRef room, OpaqueIdentity id, IdempotencyKey key): Result
    listParticipants(RoomRef room): list<ParticipantState>        // used to verify removal
    verifyAndParseWebhook(RawBody body, Headers headers): ProviderEvent
        // throws on bad signature or timestamp; returns normalized event:
        // {providerEventId, type, room, identity, sessionId, providerTime}
    capabilities(): CapabilitySet  // e.g. revokesTokenOnRemove, enforcesSingleIdentity
```

`capabilities()` lets the engine add compensating steps (for example ANIS-side duplicate ejection for Daily, or extra-short TTL for self-hosted LiveKit) without leaking provider logic into business code.

---

## 8. Infrastructure requirements

### 8.1 Current hosting: cPanel/WHM assessment

| Need of an SFU/TURN | cPanel/WHM shared or reseller hosting | Result |
|---|---|---|
| Root access to install and tune a media server | Not available on shared accounts | **Blocker** |
| Inbound UDP port range (LiveKit default 50000–60000) and TURN 3478/UDP | Not configurable on shared hosting | **Blocker** |
| TURN/TLS on 443 or 5349 with own certificate | Port 443 owned by the web server on a shared IP | **Blocker** |
| Long-running daemon (SFU process, TURN) | Not allowed / killed by process limits | **Blocker** |
| Dedicated public IP advertised to clients | Shared IP | **Blocker** |
| Kernel/network tuning (buffer sizes) | Not available | Blocker |
| Laravel app, queue worker via cron/scheduler, webhook endpoint (HTTPS) | Available (existing) — queue worker continuity needs confirmation (EXT-WA-06) | **Compatible** |

**Conclusion** [PROP]: Laravel can stay on cPanel/WHM for Models A, B and C. Model B/C needs **separate** VMs (root, dedicated IPs, UDP). Model A needs only outbound HTTPS from Laravel to the provider and an inbound HTTPS webhook route.

### 8.2 Model A (managed)

| Item | Requirement |
|---|---|
| Laravel | Outbound HTTPS to provider API; HTTPS webhook endpoint; queue worker + scheduler; secrets in environment configuration (never in browser) |
| Network | Clients reach provider over UDP or TURN/TLS 443 (provider-operated) |
| Monitoring | Provider dashboards + ANIS alerts on outbox backlog, webhook failures, reconciliation drift (OPS-08) |
| Usage limits and budget alerts (OPS-05/06) | LiveKit: plan quotas (Ship 150,000 min, 250 GB) [DOC #1]; Daily: no hard cap documented [DOC #12] → ANIS-side cap required (refuse new RTC tokens above a monthly minute budget) [PROP] |
| People | Laravel developer; on-call for Laravel only |

### 8.3 Model B (self-hosted LiveKit in a Saudi cloud region)

| Item | Requirement (study proposal) |
|---|---|
| Compute | Pilot: 1 SFU VM (4 vCPU / 8 GB) + 1 standby or second node; monitoring VM or managed monitoring [ASM]. LiveKit forwards without transcoding; a 1:1 room is light. Sizing [PoC] via load test |
| Redis | Required only for multi-node LiveKit [ASM: verify] |
| Public IPs | One static public IP per media node |
| Ports | 443/TCP (signaling via TLS reverse proxy or TURN/TLS), 7881/TCP (ICE/TCP fallback), 50000–60000/UDP (media; range can be narrowed), 3478/UDP (TURN/UDP), 5349 or 443/TCP (TURN/TLS) [DOC #11] |
| Certificates | Trusted CA certificates for signaling domain and TURN domain (self-signed not accepted by browsers) [DOC #11] |
| Firewall | Cloud security list allowing only the above; SSH restricted (bastion/VPN); API key/secret rotation |
| Updates | LiveKit releases, OS patches, TLS renewals; monthly window |
| Backups / DR | Configuration as code (no media stored); rebuild from scripts in a second region or zone; DNS failover; RTO/RPO to be set by owner |
| Monitoring | Prometheus/Grafana or provider monitoring; alerts on node down, CPU, packet loss, TURN usage |
| People | Linux and network administration, WebRTC troubleshooting, on-call during session hours |

**Saudi cloud regions (status verified 2026-12-06)** [DOC]:

| Provider / region | Status | Notes | Source |
|---|---|---|---|
| Oracle Cloud Jeddah (`me-jeddah-1`) | Live (since 2020, per tracker) | One availability domain; OCI states same price in every region; first 10 TB/month egress free | #35, #36 |
| Oracle Cloud Riyadh (`me-riyadh-1`) | Live (since 2024, per tracker) | One availability domain; pairs with Jeddah for DR | #35 |
| Google Cloud Dammam (`me-central2`) | Live | Access **only for KSA-based customers purchasing through CNTXT** | #37 |
| Alibaba Cloud Riyadh (`me-central-1`) | Live (partner region operated by SCCC) | Two zones per tracker | #38 |
| Microsoft Azure Saudi Arabia East | Announced for November 2026; **general availability not verified** on research date | Three availability zones planned | #39 |
| AWS Saudi Arabia region | Announced "on track" for December 2026; **launch not verified** on research date | AWS Jeddah edge location exists (CDN, not compute) | #40 |
| STC Cloud and other local providers | Not researched in depth; pricing not published | Candidate for in-Kingdom hosting; requires sales contact | [UNK] |

### 8.4 Model C (hybrid)

Model B requirements **plus** a managed account (LiveKit Cloud) as standby, and an adapter-level switch with configuration per environment. Standby use moves media and metadata to the provider's regions; it is only lawful if LQ-RTC-01 allows it.

---

## 9. Browser compatibility

| Platform | WebRTC basis | Known constraints | Verification |
|---|---|---|---|
| Chrome / Edge (Windows, macOS) | Full | None specific | PoC matrix |
| Firefox (Windows, macOS) | Full | Simulcast and codec differences handled by SDKs | PoC |
| Safari macOS | Full (VP8 and H.264) | Autoplay restrictions; E2EE via `RTCRtpScriptTransform` | PoC |
| iOS / iPadOS Safari | Full | Tap required for audio; backgrounding suspends camera and may suspend audio; screen lock behaviour per iOS version (DEV-09) | PoC |
| iOS in-app browsers (WhatsApp, Instagram, etc. on WKWebView) | `getUserMedia` available in WKWebView on recent iOS only if the host app permits; many in-app browsers block or prompt poorly | **Detect and guide to Safari** (DEV-07); WhatsApp is the main ANIS notification channel, so this is high-impact | PoC |
| Android Chrome | Full | Battery optimisation and backgrounding; low-end CPU with VP9/AV1 | PoC |
| Android in-app WebViews | Variable | Detect and guide to Chrome (DEV-07) | PoC |
| Permission UX | Audio-only: microphone prompt only; video: camera prompt only after mode selection | Arabic errors for denied / missing / in use (DEV-05) | PoC |

No support claim is made until the RTC-04 matrix is executed (RTC-DEV-03).

---

## 10. Usage and cost model

### 10.1 Inputs

**Scenarios** [ASM, RTC-OPS-10]: 3 sessions per beneficiary per month, 2 participants per session.

| Beneficiaries | Sessions / month | Participant-minutes (30 min) | (45 min) | (60 min) |
|---:|---:|---:|---:|---:|
| 50 | 150 | 9,000 | 13,500 | 18,000 |
| 100 | 300 | 18,000 | 27,000 | 36,000 |
| 250 | 750 | 45,000 | 67,500 | 90,000 |
| 500 | 1,500 | 90,000 | 135,000 | 180,000 |
| 1,000 | 3,000 | 180,000 | 270,000 | 360,000 |

**Mixes** (share of sessions in video mode): 100 % audio; 75/25; 50/50; 100 % video.

**Bandwidth assumptions** [ASM]: each participant receives the other's stream. Audio 40 kbps → 0.3 MB per received stream-minute. Video 720p 1.2 Mbps + audio → 9.3 MB per received stream-minute. Downstream GB (30 min): 75/25 mix = 23 GB (50 beneficiaries) to 459 GB (1,000); 100 % video = 84 GB to 1,674 GB [CALC].

### 10.2 Published prices used (2026-12-06, USD, excluding VAT)

| Option | Fee / minimum | Included | Audio rate | Video rate | Bandwidth | Region / residency | Support | Source |
|---|---|---|---|---|---|---|---|---|
| LiveKit Cloud **Build** | 0 | 5,000 WebRTC min, 50 GB, 100 concurrent | — | — | — | No pinning | Community | #1 |
| LiveKit Cloud **Ship** | from 50 / month | 150,000 min, 250 GB, 1,000 concurrent | 0.0005 / min overage (same for audio and video) | same | 0.12 / GB overage | **No region pinning** | Email | #1 |
| LiveKit Cloud **Scale** | from 500 / month | 1.5 M min, 3 TB, 5,000 concurrent | 0.0004 / min overage | same | 0.10 / GB overage | **Region pinning** (incl. `saudiarabia`); HIPAA listed | Community + email; no support SLA listed | #1, #3 |
| LiveKit Cloud **Enterprise** | Custom (AWS Marketplace listing USD 10,000 / month reported) | Custom | Custom | Custom | Custom | Pinning; BAA | Slack, support SLA | #1, #41 |
| **Daily** | 0, pay-as-you-go | 10,000 participant-min / month | **0.00099** (only if no video track is ever sent in the session) | **0.004** (10,001–100,000), 0.0037 (100,001–500,000) | Not listed | `geo`: 10 AWS regions, **none in Middle East** | Free best-effort; enterprise SLA unpriced | #12, #13 |
| Agora (ref.) | 0 | 10,000 min | 0.99 / 1,000 | HD 3.99 / 1,000 | — | Area codes | from 1,200 / month | #17 |
| Cloudflare RealtimeKit (ref.) | 0 | 10,000 min each type | 0.0005 | 0.002 | — | Anycast | — | #27 |
| Twilio Video (ref.) | 0 | — | 0.004 (no audio-only rate) | 0.004 | — | — | — | #20 |
| Amazon Chime SDK (ref.) | 0 | — | 0.0017 | 0.0017 | — | AWS regions | AWS plans | #24 |
| Zoom Video SDK (ref.) | 0 | 10,000 min | 0.0035 | 0.0035 | — | — | — | #29 |
| Self-hosted compute in KSA | — | — | — | — | OCI: first 10 TB / month egress free [DOC #36] | In-Kingdom | — | Compute prices **not retrieved** (OCI price page refused fetch) → assumption range below |

**Self-hosted fixed infrastructure assumption** [ASM]: low USD 150, mid USD 300, high USD 600 per month for 2 media VMs + static IPs + monitoring + backups/config storage. Egress at these volumes stays inside a 10 TB free allowance on OCI [CALC from #36]; other clouds may charge egress [UNK].

**VAT** [ASM — confirm with the association's accountant]: Saudi VAT is 15 %. Foreign digital services are typically subject to reverse-charge VAT for a VAT-registered recipient; a non-registered charity may bear VAT differently. Figures below exclude VAT; add 15 % where applicable.

### 10.3 Monthly provider/infrastructure cost (USD, 30-minute sessions) [CALC]

Free minutes for Daily are applied to audio minutes first (conservative). Self-hosted = fixed assumption; does not vary with volume at these scales.

**100 % audio**

| Beneficiaries | PM | LK Ship | LK Scale | Daily | Self-host low / mid / high | Hybrid (mid + LK Ship standby) | Agora* | RTK* | Twilio* | Chime* | Zoom* |
|---:|---:|---:|---:|---:|---|---:|---:|---:|---:|---:|---:|
| 50 | 9,000 | 50 | 500 | 0 | 150 / 300 / 600 | 350 | 0 | 0 | 36 | 15 | 0 |
| 100 | 18,000 | 50 | 500 | 8 | 150 / 300 / 600 | 350 | 8 | 4 | 72 | 31 | 28 |
| 250 | 45,000 | 50 | 500 | 35 | 150 / 300 / 600 | 350 | 35 | 18 | 180 | 76 | 122 |
| 500 | 90,000 | 50 | 500 | 79 | 150 / 300 / 600 | 350 | 79 | 40 | 360 | 153 | 280 |
| 1,000 | 180,000 | 65 | 500 | 168 | 150 / 300 / 600 | 350 | 168 | 85 | 720 | 306 | 595 |

**75 % audio / 25 % video**

| Beneficiaries | PM | GB down | LK Ship | LK Scale | Daily | Self-host low / mid / high | Hybrid | Agora* | RTK* | Twilio* | Chime* | Zoom* |
|---:|---:|---:|---:|---:|---:|---|---:|---:|---:|---:|---:|---:|
| 50 | 9,000 | 23 | 50 | 500 | 0 | 150 / 300 / 600 | 350 | 0 | 0 | 36 | 15 | 0 |
| 100 | 18,000 | 46 | 50 | 500 | 21 | 150 / 300 / 600 | 350 | 21 | 2 | 72 | 31 | 28 |
| 250 | 45,000 | 115 | 50 | 500 | 69 | 150 / 300 / 600 | 350 | 68 | 14 | 180 | 76 | 122 |
| 500 | 90,000 | 230 | 50 | 500 | 147 | 150 / 300 / 600 | 350 | 147 | 54 | 360 | 153 | 280 |
| 1,000 | 180,000 | 459 | 90 | 500 | 304 | 150 / 300 / 600 | 350 | 303 | 132 | 720 | 306 | 595 |

**50 % audio / 50 % video**

| Beneficiaries | PM | GB down | LK Ship | LK Scale | Daily | Self-host mid | Hybrid | Agora* | RTK* | Twilio* | Chime* | Zoom* |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 50 | 9,000 | 43 | 50 | 500 | 0 | 300 | 350 | 0 | 0 | 36 | 15 | 0 |
| 100 | 18,000 | 86 | 50 | 500 | 32 | 300 | 350 | 32 | 0 | 72 | 31 | 28 |
| 250 | 45,000 | 216 | 50 | 500 | 102 | 300 | 350 | 102 | 31 | 180 | 76 | 122 |
| 500 | 90,000 | 432 | 72 | 500 | 215 | 300 | 350 | 214 | 88 | 360 | 153 | 280 |
| 1,000 | 180,000 | 864 | 139 | 500 | 439 | 300 | 350 | 438 | 200 | 720 | 306 | 595 |

**100 % video**

| Beneficiaries | PM | GB down | LK Ship | LK Scale | Daily | Self-host mid | Hybrid | Agora* | RTK* | Twilio* | Chime* | Zoom* |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 50 | 9,000 | 84 | 50 | 500 | 0 | 300 | 350 | 0 | 0 | 36 | 15 | 0 |
| 100 | 18,000 | 167 | 50 | 500 | 32 | 300 | 350 | 32 | 16 | 72 | 31 | 28 |
| 250 | 45,000 | 419 | 70 | 500 | 140 | 300 | 350 | 140 | 70 | 180 | 76 | 122 |
| 500 | 90,000 | 837 | 120 | 500 | 320 | 300 | 350 | 319 | 160 | 360 | 153 | 280 |
| 1,000 | 180,000 | 1,674 | 236 | 500 | 656 | 300 | 350 | 678 | 340 | 720 | 306 | 595 |

\* Reference only; candidate did not pass or was not carried through the gate (§6). Agora video priced at HD tier; aggregate-resolution rules not verified.

### 10.4 Sensitivity: 45- and 60-minute sessions, 75/25 mix (USD / month) [CALC]

| Beneficiaries | PM 45 | LK Ship 45 | LK Scale 45 | Daily 45 | PM 60 | LK Ship 60 | LK Scale 60 | Daily 60 | Self-host mid (any) |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 50 | 13,500 | 50 | 500 | 14 | 18,000 | 50 | 500 | 21 | 300 |
| 100 | 27,000 | 50 | 500 | 37 | 36,000 | 50 | 500 | 53 | 300 |
| 250 | 67,500 | 50 | 500 | 108 | 90,000 | 50 | 500 | 147 | 300 |
| 500 | 135,000 | 61 | 500 | 225 | 180,000 | 90 | 500 | 304 | 300 |
| 1,000 | 270,000 | 163 | 500 | 461 | 360,000 | 235 | 500 | 617 | 300 |

Worst case in the study range (1,000 beneficiaries, 60 min, 100 % video, 3,348 GB): LK Ship 527, LK Scale 535 (bandwidth overage starts), Daily 1,322, self-host mid 300 (bandwidth inside OCI free 10 TB) [CALC].

### 10.5 Unit costs, 75/25 mix, 30 minutes (USD) [CALC]

| Option | Beneficiaries | Monthly | Annual | Per session | Per beneficiary / month | Per participant-minute |
|---|---:|---:|---:|---:|---:|---:|
| LiveKit Cloud Ship | 50 | 50.00 | 600 | 0.333 | 1.00 | 0.00556 |
| | 100 | 50.00 | 600 | 0.167 | 0.50 | 0.00278 |
| | 250 | 50.00 | 600 | 0.067 | 0.20 | 0.00111 |
| | 500 | 50.00 | 600 | 0.033 | 0.10 | 0.00056 |
| | 1,000 | 90.08 | 1,081 | 0.030 | 0.09 | 0.00050 |
| LiveKit Cloud Scale | 50 | 500.00 | 6,000 | 3.333 | 10.00 | 0.05556 |
| | 250 | 500.00 | 6,000 | 0.667 | 2.00 | 0.01111 |
| | 1,000 | 500.00 | 6,000 | 0.167 | 0.50 | 0.00278 |
| Daily | 50 | 0.00 | 0 | 0.000 | 0.00 | 0.00000 |
| | 100 | 21.46 | 258 | 0.072 | 0.21 | 0.00119 |
| | 250 | 68.51 | 822 | 0.091 | 0.27 | 0.00152 |
| | 500 | 146.93 | 1,763 | 0.098 | 0.29 | 0.00163 |
| | 1,000 | 303.75 | 3,645 | 0.101 | 0.30 | 0.00169 |
| Self-hosted (mid) | 50 | 300.00 | 3,600 | 2.000 | 6.00 | 0.03333 |
| | 250 | 300.00 | 3,600 | 0.400 | 1.20 | 0.00667 |
| | 1,000 | 300.00 | 3,600 | 0.100 | 0.30 | 0.00167 |
| Hybrid C (mid) | 50 | 350.00 | 4,200 | 2.333 | 7.00 | 0.03889 |
| | 1,000 | 350.00 | 4,200 | 0.117 | 0.35 | 0.00194 |

### 10.6 Engineering and operations assumptions (SAR) [ASM]

| Item | Low | Mid | High | Applies to |
|---|---:|---:|---:|---|
| Blended engineering rate (SAR / hour) | 150 | 250 | 350 | All |
| Common integration (adapter, join policy, outbox, webhooks, RTL UI, tests) — hours, one-time | 120 | 200 | 300 | All models |
| Extra self-hosted build (VMs, TLS, TURN, firewall, monitoring, DR scripts, load test) — hours, one-time | 80 | 160 | 240 | B, C |
| Monthly operations, managed (vendor management, SDK upgrades, alert review, reconciliation review) — hours | 4 | 8 | 12 | A |
| Monthly operations, self-hosted (patching, monitoring, incidents, DR drill share, on-call) — hours | 12 | 24 | 40 | B, C |
| Paid support plans | Not included (LiveKit Enterprise and Daily enterprise support unpriced; Agora from USD 1,200/month) | | | — |

These ranges are planning assumptions, not quotes. Staffing source (in-house, contractor, volunteer) is an association decision (OPS-07).

### 10.7 TCO, 75/25 mix, 30 minutes (SAR, excluding VAT) [CALC]

Components: provider or infrastructure cost × months × 3.75; one-time engineering; monthly operations × months.

**50 beneficiaries**

| Option | Horizon | Low | **Mid** | High | Mid breakdown (usage / one-time / ops) |
|---|---|---:|---:|---:|---|
| LiveKit Cloud Ship | 12 months | 27,450 | **76,250** | 157,650 | 2,250 / 50,000 / 24,000 |
| | 36 months | 46,350 | **128,750** | 262,950 | 6,750 / 50,000 / 72,000 |
| LiveKit Cloud Scale | 12 months | 47,700 | **96,500** | 177,900 | 22,500 / 50,000 / 24,000 |
| | 36 months | 107,100 | **189,500** | 323,700 | 67,500 / 50,000 / 72,000 |
| Daily | 12 months | 25,200 | **74,000** | 155,400 | 0 / 50,000 / 24,000 |
| | 36 months | 39,600 | **122,000** | 256,200 | 0 / 50,000 / 72,000 |
| Self-hosted (B) | 12 months | 58,350 | **175,500** | 384,000 | 13,500 / 90,000 / 72,000 |
| | 36 months | 115,050 | **346,500** | 774,000 | 40,500 / 90,000 / 216,000 |
| Hybrid (C) | 12 months | 60,600 | **177,750** | 386,250 | 15,750 / 90,000 / 72,000 |
| | 36 months | 121,800 | **353,250** | 780,750 | 47,250 / 90,000 / 216,000 |

**1,000 beneficiaries**

| Option | Horizon | Low | **Mid** | High | Mid breakdown (usage / one-time / ops) |
|---|---|---:|---:|---:|---|
| LiveKit Cloud Ship | 12 months | 29,254 | **78,054** | 159,454 | 4,054 / 50,000 / 24,000 |
| | 36 months | 51,761 | **134,161** | 268,361 | 12,161 / 50,000 / 72,000 |
| LiveKit Cloud Scale | 12 months | 47,700 | **96,500** | 177,900 | 22,500 / 50,000 / 24,000 |
| | 36 months | 107,100 | **189,500** | 323,700 | 67,500 / 50,000 / 72,000 |
| Daily | 12 months | 38,869 | **87,669** | 169,069 | 13,669 / 50,000 / 24,000 |
| | 36 months | 80,606 | **163,006** | 297,206 | 41,006 / 50,000 / 72,000 |
| Self-hosted (B) | 12 months | 58,350 | **175,500** | 384,000 | 13,500 / 90,000 / 72,000 |
| | 36 months | 115,050 | **346,500** | 774,000 | 40,500 / 90,000 / 216,000 |
| Hybrid (C) | 12 months | 60,600 | **177,750** | 386,250 | 15,750 / 90,000 / 72,000 |
| | 36 months | 121,800 | **353,250** | 780,750 | 47,250 / 90,000 / 216,000 |

**Observations** [CALC]:
- Across the study range, provider usage is **0–36 %** of mid-assumption 36-month TCO for managed options; people cost dominates.
- LiveKit Scale's USD 500 floor is the price of **in-Kingdom media pinning** on a managed service.
- Daily is cheapest at small volume but grows linearly with video share; it overtakes LiveKit Ship from about 250 beneficiaries.
- Self-hosting costs about **SAR 157,000–225,000 more over 36 months** (mid) than managed options; its justification is residency/control, not price.
- A 36-month TCO does not include a later provider migration (NFR-10: replacement is never cost-free); the adapter limits but does not remove that cost.

### 10.8 Usage limits and budget alerts (OPS-05/06) [PROP]

| Control | LiveKit Cloud | Daily | Self-hosted |
|---|---|---|---|
| Provider quota | Plan includes fixed minutes/GB; overage billed | No hard cap documented | Capacity limit = hardware |
| ANIS cap | Monthly participant-minute budget checked at token issuance; refuse new RTC tokens and fall back to LNK when exceeded | Same (mandatory, as provider has no cap) | Concurrency cap per node |
| Alerts | 50/80/100 % of monthly budget; daily anomaly | Same | CPU/bandwidth thresholds |

---

## 11. Concurrency and capacity

Monthly minutes are not capacity. The booking bound of 10 concurrent rooms and its 2× scenario are **study scenarios** (RTC-NFR-06), not verified capacity.

### 11.1 Bandwidth at the media server [CALC from ASM]

Per room (2 participants): audio — server ingress 0.08 Mbps, egress 0.08 Mbps. Video with simulcast (720p + 360p + 180p ≈ 1.7 Mbps published per participant [ASM]) — ingress ≈ 3.5 Mbps, egress ≈ 2.5 Mbps. TURN relay adds the relayed share again on the TURN node (assumed 15–30 %).

| Concurrent rooms | Audio in / out (Mbps) | Audio with 30 % TURN | Video in / out (Mbps) | Video with 30 % TURN (in / out) |
|---:|---|---|---|---|
| 1 | 0.08 / 0.08 | 0.10 / 0.10 | 3.5 / 2.5 | 4.5 / 3.2 |
| 5 | 0.4 / 0.4 | 0.5 / 0.5 | 17.4 / 12.4 | 22.6 / 16.1 |
| 10 (booking bound) | 0.8 / 0.8 | 1.0 / 1.0 | 34.8 / 24.8 | 45.2 / 32.2 |
| 20 (2× stress) | 1.6 / 1.6 | 2.1 / 2.1 | 69.6 / 49.6 | 90.5 / 64.5 |

### 11.2 Other capacity factors

| Factor | Estimate | Tag |
|---|---|---|
| CPU / memory (self-hosted) | SFU forwarding of ≤ 40 participants is expected to fit a 4 vCPU / 8 GB node with headroom; must be measured | [ASM]/[PoC] |
| Managed concurrency | LiveKit Ship 1,000 concurrent connections; Scale 5,000 [DOC #1]; Daily up to 100,000 simultaneous sessions with card [DOC #12] | [DOC] |
| Latency KSA → media | In-Kingdom (LiveKit `saudiarabia`, self-hosted KSA): expected lowest; UAE (`me`): low; Mumbai/Frankfurt (Daily): higher. **No measurements**; RTT budget p95 ≤ 300 ms (NFR-11 proposal) | [UNK]/[PoC] |
| Single-location risk | LiveKit `saudiarabia` has **one location and no in-region redundancy**; `me` has two (Saudi Arabia + UAE) [DOC #3] | [DOC] |
| Quality | Depends on last-mile mobile networks; measure with `getStats` (§15) | [PoC] |

---

## 12. Weighted evaluation (gate-passing candidates only)

Scores 1 (poor) to 5 (strong) are **study judgements** from §5–§11, not measurements. Weights (study assumption): Security & privacy 25, Functional 20, Reliability/quality 15, TCO 15, Integration complexity 10, Operations/maintenance 10, Portability 5.

| Candidate / variant | Sec 25 | Func 20 | Rel 15 | TCO 15 | Int 10 | Ops 10 | Port 5 | **Weighted** |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| LiveKit Cloud Ship (unpinned) | 3 | 5 | 4 | 5 | 4 | 5 | 4 | **4.20** |
| LiveKit Cloud Scale (`saudiarabia` pinned) | 4 | 5 | 4 | 3 | 4 | 5 | 4 | **4.15** |
| Daily (A) | 3 † | 4 | 4 | 5 | 4 | 5 | 2 | **3.90** † |
| Hybrid C (LK self-host KSA + LK Cloud standby) | 4 | 5 | 4 | 2 | 3 | 2 | 5 | **3.65** |
| LiveKit self-hosted KSA (B) | 4 | 5 | 3 | 2 | 3 | 2 | 5 | **3.50** |

† Daily's security score is **provisional**: E2EE and subprocessor list are unknown and were not scored; the score reflects documented items only.

Score rationale (short):
- **Security & privacy**: in-Kingdom media and documented controls score 4; unpinned or non-regional media score 3. Self-hosting gains residency control but carries patching risk, so it is not scored 5.
- **Reliability**: single-node or single-location self-hosting scores 3; managed multi-region or hybrid scores 4.
- **TCO**: from §10.7 mid 36-month values.
- **Portability**: LiveKit options share an open-source API (Cloud ↔ self-hosted); Daily is proprietary.

### 12.1 Sensitivity

| Weight set | Weights (Sec/Func/Rel/TCO/Int/Ops/Port) | Ranking (weighted score) |
|---|---|---|
| Base | 25/20/15/15/10/10/5 | LK Ship 4.20 > LK Scale 4.15 > Daily 3.90 > Hybrid 3.65 > Self-host 3.50 |
| Cost-first | 15/15/10/35/10/10/5 | LK Ship 4.45 > Daily 4.20 > LK Scale 3.90 > Hybrid 3.20 > Self-host 3.10 |
| Privacy-first | 40/15/10/10/10/10/5 | LK Scale 4.15 > LK Ship 3.95 > Hybrid 3.70 = Daily 3.70 > Self-host 3.60 |
| Ops-light | 20/15/15/10/15/20/5 | LK Ship 4.25 = LK Scale 4.25 > Daily 4.00 > Hybrid 3.45 > Self-host 3.30 |
| **Residency-first (gate, not weight)** | Strict KSA residency of media + metadata + logs as a pass/fail condition | Only **Self-host B** and **Hybrid C without standby activation** remain; LK Scale passes for media only (project data in US/EU); LK Ship and Daily fail |

**Reading**: weighting changes the order between the two LiveKit Cloud plans and Daily, but **the residency outcome changes the answer entirely**. That is why §14 is conditional.

---

## 13. Vendor dependency, operations, SLA and BC/DR

### 13.1 Dependency and exit strategy

| Option | Lock-in points | Exit path | Exit effort [ASM] |
|---|---|---|---|
| LiveKit Cloud | Cloud-only features (analytics, token revocation on remove) | Move to LiveKit self-hosted: same client SDK, same server API; replace removal semantics with short TTL | Low-medium |
| LiveKit self-hosted | Own operations knowledge | Move to LiveKit Cloud or another provider through adapter | Low (to Cloud) / medium-high (to other) |
| Daily | Proprietary client and REST API, token format, webhook format | Rewrite adapter and browser integration module | Medium-high |
| All | Browser UI integration with the SDK | Keep SDK calls in one JS module; UI talks to an ANIS-internal interface | — |

### 13.2 Operational responsibilities (RACI-lite) [PROP]

| Activity | Owner (OWN) | Association (ASSOC) | Laravel developer | Ops engineer (B/C) | Provider (A/C) |
|---|---|---|---|---|---|
| Provider/model selection | A (accountable) | C (budget, scope) | C | C | I |
| Contract, DPA, budget | R | A | I | I | C |
| Laravel integration and tests | A | I | R | C | I |
| Media servers, TURN, patching | I | I | C | **R** | **R** (A) |
| Monitoring and alerts | A | I | R (app) | R (media) | R (media, A) |
| Incident response and fallback | A | I (policy) | R | R | C |
| Quarterly DR test | A | I | C | R | C |
| Usage and budget review | R | A | C | C | I |

### 13.3 SLA comparison (RTC-OPS-13)

| Option | Published SLA | Support commitment | Source |
|---|---|---|---|
| LiveKit Cloud | "99.99 %" appears in docs, worded as guarantee in one version and "uptime target" in another; **no SLA document with credits found**; support SLA only on Enterprise | Email (Ship, Scale); Slack + SLA (Enterprise) | #1, #42 |
| Daily | Enterprise SLA mentioned without figures | Free best-effort; enterprise unpriced | #12 |
| Self-hosted | Cloud VM SLA from hosting provider only; service availability is ANIS's own | Internal | — |
| Amazon Chime SDK (ref.) | Published SLA with tiered credits | AWS | #43 |

No SLA value is adopted (OPS-13). Before any contract, request the written SLA, credits, incident notification terms and support response times [PROP].

### 13.4 Business continuity and DR (RTC-OPS-14)

| Event | A — Managed | B — Self-hosted | C — Hybrid | Common |
|---|---|---|---|---|
| Provider/region outage | Pinned single location (`saudiarabia`) has no in-region redundancy; `me` fails over to UAE (only if lawful) | Second VM / second Saudi region (e.g. Jeddah ↔ Riyadh on OCI) from config scripts | Switch adapter to standby | **Manual fallback to LNK** (FR-13) after verified termination |
| Laravel/cPanel outage | No new joins; ongoing calls continue until `ends_at` handling resumes → reconciliation closes rooms | Same | Same | Fail-closed |
| Queue outage | Revocations queue; alert | Same | Same | NFR-09 |
| Config loss | Recreate project keys; webhooks | Infrastructure as code + secret backup | Both | No media stored (no recording R1) |
| RTO/RPO | To be set by owner | To be set by owner | To be set by owner | [PROP] RTO target proposal after PoC |

### 13.5 Privacy-relevant provider facts (for reconciliation with RTC-02)

| Fact | LiveKit Cloud | LiveKit self-hosted | Daily |
|---|---|---|---|
| Media/signaling regions | Pinning (Scale+) to groups incl. `saudiarabia` (1 location) and `me` (Saudi Arabia + UAE) [#2, #3] | Wherever ANIS deploys | `geo` choice among 10 AWS regions, none in Middle East; default = nearest to first participant [#13] |
| Project data (analytics, logs, metadata) | Fixed at project creation; documented regions **US** and **EU (Frankfurt)**; pinning does not change storage; observability can be disabled [#8] | ANIS-controlled | US-based service; region not documented [UNK] |
| DPA | Published DPA (two URLs with different dates) [#33] | N/A (ANIS is controller and operator; cloud host DPA applies) | Available on request [#34] |
| Subprocessors | Published list (updated 2026-09-10; inference subprocessors apply only if inference features enabled) [#33] | Cloud host only | List not found [UNK] |
| Retention of logs/metadata | Not stated [UNK] | ANIS policy (PRV-07) | Metrics/logs retained 1 day (no card) or 3 days (card on file) [#12] |
| Webhook signing | JWT in `Authorization` with sha256 body hash [#7] | Same (keys configured by ANIS) | HMAC-SHA256 with timestamp header; optional Basic auth [#14] |
| E2EE | Documented (shared or custom key provider); signaling not E2EE [#6] | Same | Unknown [UNK] |
| Certifications claimed | SOC 2 Type II, GDPR, CCPA, HIPAA (vendor statement) [#42] | N/A | HIPAA add-on USD 500/month (not needed) [#12] |
| Hidden participant feature | `hidden` grant exists (risk; never issued by ANIS) [#4] | Same | Hidden presence capability [UNK exact field] |
| Recording | Opt-in (Egress) | Opt-in | Opt-in |

---

## 14. Shortlist and conditional preferred option

### 14.1 Shortlist (≤ 3)

| Rank (base weights) | Option | Why kept | Main risks |
|---|---|---|---|
| 1 | **LiveKit Cloud** (Ship or Scale plan) | Only candidate documenting all gate items; in-Kingdom media pinning available; low usage cost; exit to self-hosting | Project data in US/EU; single Saudi location without redundancy; SLA not contractual below Enterprise; community (not official) PHP SDK |
| 2 | **LiveKit self-hosted in a Saudi region** (Model B; Hybrid C variant) | Full residency control; same API as #1 | Highest TCO and staffing; ANIS owns security patching and on-call; token not revoked on removal |
| 3 | **Daily** | Strong documented controls; lowest cost at pilot volume | No Middle East region; duplicate identity custom; E2EE unknown; proprietary lock-in |

### 14.2 Conditional preferred option [PROP — study recommendation, not provider selection]

| Legal / residency outcome (LQ-RTC-01, RTC-DEC-09) | Study-preferred option | Fallback |
|---|---|---|
| **Strict KSA residency** for media, TURN, metadata, logs and keys | **Model B: LiveKit OSS self-hosted in a live Saudi cloud region** (Oracle Riyadh/Jeddah, Alibaba Riyadh, Google Dammam via CNTXT; Azure/AWS only after verified launch). Hybrid C only with an **in-Kingdom** standby | Postpone RTC; keep LNK |
| **KSA media routing required; metadata abroad acceptable under DPA** | **LiveKit Cloud Scale pinned to `saudiarabia`** (or `me` if UAE is acceptable, for redundancy) | Model B |
| **Regional or foreign processing allowed** with DPA and subprocessor review | **LiveKit Cloud Ship** (lowest TCO with full gate pass) | Daily |
| **Budget not approved** (AQ-RTC-10) | No RTC spending; LNK continues (OPS-01, OPS-11) | — |

Unresolved dependencies that block any unconditional recommendation: **LQ-RTC-01**, **RTC-DEC-09**, **AQ-RTC-01**, **AQ-RTC-10**, **LQ-RTC-06** (E2EE position), **LQ-RTC-05** (pseudonymous identifiers as personal data). Owner decision OQ-RTC-03 should follow those answers and RTC-04 results.

**OQ-RTC-04 input** [PROP]: LiveKit's documented behaviour ("only the most recent one to join can remain") matches the owner's proposal "newest replaces oldest". The identity is never counted twice. With Daily, ANIS must eject the older `session_id` itself.

### 14.3 Reconciliation with ANIS-RTC-003 (privacy and security study; revised in 0.2, RTC-ST-F06, F10)

ANIS-RTC-003 §13 defines 24 technology-selection constraints. Counts, as reconciled in both studies:

| Class | Count | IDs |
|---|---:|---|
| Mandatory gates (unconditional) | 18 | TSC-01 to TSC-11, 13, 14, 16, 17, 19, 21, 23 |
| Conditional gate (applies only where a data path leaves the Kingdom) | 1 | TSC-24 |
| Preferences | 5 | TSC-12, 15, 18, 20, 22 |
| **Total** | **24** | |

How each constraint can be verified (independent of candidate):

| Verification route | Count | IDs |
|---|---:|---|
| Requires contractual verification | 7 | TSC-01, 02, 13, 14, 15, 20, 24 |
| Requires PoC verification (practical, technical) | 13 | TSC-06, 07, 08, 09, 10, 11, 12, 16, 17, 18, 19, 21, 23 |
| Requires production verification (real infrastructure and configuration) | 4 | TSC-03, 04, 05, 22 |

Resolved inconsistencies:
- **TSC-21 (API keys):** the mandatory part is multiple keys with rotation without downtime. **Scoped keys are a preference**, because LiveKit API keys are full-privilege server credentials and no key scoping is documented. The earlier "Pass" is withdrawn.
- **TSC-23 (peer IP exposure):** an SFU topology is documented to relay media, but each participant's IP remains visible to the SFU and TURN operator, and candidate exchange must be checked in practice. The earlier "Pass (SFU)" is replaced by "Documented; requires PoC verification".
- **TSC-24 (transfer safeguards):** a **conditional gate**, as ANIS-RTC-003 defines it. For LiveKit Cloud and Daily the condition is met by the documented data locations, so the item needs contractual verification. For a Saudi self-hosted deployment it is not triggered only if every path, including support access, stays in the Kingdom, which needs production verification.

**Status per shortlisted candidate.** No item is "Practically verified" in this study. Statuses: **Documented**; **Proposed mitigation**; **Conditional**; **Unknown**; **Contractual** = requires contractual verification; **PoC** = requires PoC verification; **Production** = requires production verification. A documented feature, a Saudi region, self-hosting or a proposed mitigation is not a pass.

| Constraint | LiveKit Cloud (not tested in RTC-04) | LiveKit OSS self-hosted | Daily (not tested) |
|---|---|---|---|
| TSC-01 Processor agreement | Documented (DPA published, two versions); Contractual | Contractual (cloud host) | Contractual (on request) |
| TSC-02 Sub-processor list, notice, objection | Documented (list); notice and objection: Contractual | Contractual (cloud host) | **Unknown** (list not found) |
| TSC-03 Location per data path | Documented: media pinnable; project data in US or EU | Proposed mitigation; Production | Conditional: regions documented; metadata location Unknown |
| TSC-04 Region pinning, no failover outside | Conditional (Scale plan; one Saudi location); signaling and failover Unknown | Proposed mitigation; Production | **Not met** for any KSA-media outcome (documented: no Middle East region) |
| TSC-05 Bounded retention | **Unknown** | Proposed mitigation (ANIS policy); Production | Documented (1–3 days) |
| TSC-06 Signed webhooks, event IDs | Documented; PoC | Documented; PoC | Documented; PoC |
| TSC-07 Verifiable removal and room closure | Documented; PoC | Documented with a limitation (token stays valid); PoC | Documented; PoC |
| TSC-08 Provider-side participant limit | Documented; PoC (simultaneous joins) | Documented; PoC | Documented; PoC |
| TSC-09 No forced recording or egress | Documented | Documented; PoC (egress service not deployed) | Documented |
| TSC-10 Mandatory transport encryption | Documented | Proposed mitigation (TLS and TURN over TLS are ANIS configuration); Production | Documented |
| TSC-11 Scoped tokens, per-track publish rights | Documented; PoC | Documented; PoC | Documented; PoC |
| TSC-13 Export and deletion | Contractual | Proposed mitigation; Contractual (host) | Contractual |
| TSC-14 Breach notice within 72 h | Contractual | Contractual (host) + Proposed mitigation (ANIS runbook) | Contractual |
| TSC-16 Separate Demo and Live | Documented (projects); PoC | Proposed mitigation (separate instances and keys); PoC | Documented; PoC |
| TSC-17 No hidden participant; operator access controlled | Conditional: `hidden` and admin grants exist; never issued (Proposed mitigation); provider staff access Contractual | Conditional: same grants; infrastructure administrators can reach media unless E2EE is used (§19.5); PoC | Unknown; Contractual |
| TSC-19 Vanilla JS via Vite | Documented; PoC | Documented; PoC | Documented; PoC |
| TSC-21 Multiple keys, rotation (scoping = preference) | Conditional: multiple keys documented; scoping Unknown | Conditional: multiple keys in configuration; keys full-privilege; rotation behaviour PoC | Unknown |
| TSC-23 Peer IPs not exposed to each other | Documented (SFU); PoC | Documented (SFU); PoC | Documented (SFU mode); PoC |
| TSC-24 Transfer safeguards (conditional gate) | Condition met; Contractual | Not triggered only if all paths stay in the Kingdom; Production | Condition met; Contractual |

**Effect of the privacy findings on the recommendation** (RTC-ST-F04, F10)
1. ANIS-RTC-003 keeps seven questions separate: personal-data classification, sensitive-data classification, lawful basis, explicit consent where applicable, cross-border transfer requirements, residency obligations and sector-specific rules. All are for counsel.
2. If counsel classifies session data as sensitive, the adopted rules add conditions to transfers (no "limited transfer" or "direct service" exemption; a prior transfer risk assessment). **They do not by themselves prohibit transfers or require Saudi-only hosting.**
3. A general in-Kingdom storage rule exists only in **draft** amendments (consultation closed 5 November 2026; not adopted on 2026-12-06). It is not an adopted obligation.
4. **Saudi-only self-hosting is the conservative planning scenario**, chosen so that the first experiment does not depend on any transfer decision. RTC-DEC-09 stays deferred.
5. Daily stays limited to the foreign-processing outcome: TSC-02 is unknown and TSC-04 is not met where KSA media routing is required.

**Reconciled conditional preference** [PROP, not a provider selection]: the §14.2 table stands. LiveKit OSS is the first RTC-04 candidate by owner decision of 2026-12-06 because it can be run locally with no account, no spending and no data leaving the machine. That choice selects no production hosting model and no residency policy.

No option receives an unconditional recommendation while LQ-RTC-01, LQ-RTC-05, LQ-RTC-06, RTC-DEC-09, AQ-RTC-01 and AQ-RTC-10 are pending.

---

## 15. RTC-04 PoC plan (proposed, not executed)

No PoC may start before budget authorization (AQ-RTC-10) for any paid usage. Free tiers (LiveKit Build, Daily 10,000 minutes) and a local LiveKit OSS instance could support a no-spend PoC, but **account creation needs owner approval**.

### 15.1 Test matrix

| # | Test | Method | Pass criterion (proposed) | Requirements |
|---|---|---|---|---|
| P01 | Audio-only call | Two browsers, audio mode token | Call works; no camera prompt; no video track can be published (attempt via console refused by server) | FR-01, SEC-14, DEV-06, AC-12 |
| P02 | Video call, camera optional | Video mode, camera off then on | Both states work; audio continues | FR-02, FR-18 |
| P03 | RTL UI | Arabic layout, screen reader pass | RTL and WCAG 2.2 AA checks | DEV-11/12 |
| P04 | Permissions | Deny / missing / in-use device | Arabic messages correct | DEV-05 |
| P05 | Device matrix | Windows Chrome/Edge/Firefox; macOS Safari/Chrome/Firefox; Android Chrome; iOS/iPadOS Safari; in-app browsers | Per-platform result recorded; in-app detection works | DEV-01..07 |
| P06 | Third participant | Third identity with valid-looking token; direct join | Refused by provider (`max_participants`) independently of ANIS | CMP-03, AC-02 |
| P07 | Duplicate participation | Same identity, second tab and second device | Older connection removed; never counted twice | FR-20, CMP-14, AC-13 |
| P08 | Token replay / reuse | Reuse token after removal, after expiry, from another identity/room/generation | Refused | CMP-13, SEC-15 |
| P09 | Network switching | Wi-Fi ↔ 4G during call; 10 s drop | Reconnect ≤ 15 s (proposed); state messages shown | DEV-08, NFR-11 |
| P10 | Backgrounding / lock | iOS and Android | Behaviour documented | DEV-09 |
| P11 | Server-side termination | Close room at `ends_at` | Both disconnected; rejoin refused | FR-10, BR-03 |
| P12 | Provider-side revocation | Cancel booking during call | Removal verified; time measured (no SLA) | FR-11/12, NFR-05 |
| P13 | Webhook ordering / dedup | Replay, duplicate, delay, reorder, forged signature | Correct handling; forged rejected | SEC-07, AC-14 |
| P14 | Provider failure | Block provider API; stop queue | Booking commits; fail-closed; alerts | NFR-09, AC-05 |
| P15 | Manual fallback | Admin fallback with verified and unverified termination | LNK only after verified removal; blocked otherwise | FR-13, AC-19 |
| P16 | Quality | `getStats` every 2 s: RTT, packet loss, jitter, `concealedSamples`, frames dropped; MOS proxy (E-model estimate) | p95 RTT ≤ 300 ms; loss ≤ 3 %; jitter ≤ 30 ms; join ≤ 10 s; ≥ 95 % joins (NFR-11 proposed values) | NFR-11, AC-17 |
| P17 | Latency by region | Same tests with `saudiarabia`, `me`, Frankfurt/Mumbai (Daily), self-hosted KSA | Comparative table | §11 |
| P18 | Bandwidth | Measure actual kbps audio/video vs §10 assumptions | Update cost model | §10 |
| P19 | Resource use | Self-hosted node CPU/memory at 10 and 20 rooms incl. 30 % TURN clients | Headroom ≥ 50 % at 20 rooms (proposed) | NFR-06, AC-10 |
| P20 | Security/privacy checks | Inspect tokens (no hidden/admin grants), logs (no tokens/URLs), TLS config, TURN/TLS 443, IP exposure between peers | All pass | ENC-02/08, ADM-02, PRV-01 |
| P21 | Duration enforcement | Sessions of 30, 45, 60 minutes; warnings at 5 and 1 min | Termination at `ends_at` by server time | AC-01, FR-19 |
| P22 | Demo/Live isolation | Demo token against Live project | Refused | SEC-13 |

### 15.2 Measurement method

- Collect `RTCPeerConnection.getStats()` in the browser test harness; export summaries without media or identifiers.
- Network shaping (packet loss, latency, bandwidth caps) with OS or browser throttling tools.
- Provider timings from webhook `createdAt` vs server receipt time.
- Thresholds above are **proposals**; final thresholds follow measurement and owner approval (OQ-RTC-01, OQ-RTC-02).

---

## 16. Sources (accessed 2026-12-06)

| # | Title | Publisher | URL | Used for |
|---|---|---|---|---|
| 1 | LiveKit pricing | LiveKit | https://livekit.com/pricing | Plans, minutes, bandwidth, concurrency, pinning plan |
| 2 | Region pinning | LiveKit | https://docs.livekit.io/deploy/admin/regions/region-pinning/ | Pinning scope (Scale+), media/signaling routing |
| 3 | Regions and endpoints | LiveKit | https://docs.livekit.io/deploy/admin/regions/endpoints.md | `me` and `saudiarabia` groups, redundancy |
| 4 | Authentication tokens | LiveKit | https://docs.livekit.io/frontends/authentication/tokens.md | Grants (`canPublishSources`, `hidden`), TTL, reconnect behaviour |
| 5 | Rooms / participants | LiveKit | https://docs.livekit.io/intro/basics/rooms-participants-tracks/rooms.md ; https://docs.livekit.io/intro/basics/rooms-participants-tracks/participants.md | `max_participants`, delete room, remove participant, duplicate identity |
| 6 | Encryption | LiveKit | https://docs.livekit.io/transport/encryption/ | E2EE and its limits |
| 7 | Webhooks | LiveKit | https://docs.livekit.io/home/server/webhooks/ | Signing, events, ordering, IDs |
| 8 | Data residency | LiveKit | https://docs.livekit.io/deploy/admin/regions/data-residency.md | Project data regions |
| 9 | livekit-server-sdk (PHP) | Packagist (community, agence104) | https://packagist.org/packages/agence104/livekit-server-sdk | PHP server API option |
| 10 | LiveKit server repository | GitHub (LiveKit) | https://github.com/livekit/livekit | Open-source server (Apache-2.0) |
| 11 | Ports and firewall | LiveKit | https://docs.livekit.io/transport/self-hosting/ports-firewall.md | Self-hosted ports, TURN, certificates |
| 12 | Daily Video SDK pricing | Daily | https://www.daily.co/pricing/video-sdk/ | Rates, free minutes, retention, support, add-ons |
| 13 | Room configuration reference | Daily | https://docs.daily.co/reference/rest-api/rooms/get-room.md | `max_participants`, `geo`, `canSend`, ejection |
| 14 | Webhooks | Daily | https://docs.daily.co/reference/rest-api/webhooks | HMAC signing, retries, ordering, dedup |
| 15 | Eject participants | Daily | https://docs.daily.co/reference/rest-api/rooms/session/eject | Removal with ban |
| 16 | Room config overview | Daily | https://docs.daily.co/reference/rest-api/rooms/config | `nbf`, `exp`, `eject_at_room_exp` |
| 17 | Agora RTC pricing | Agora | https://www.agora.io/en/pricing/agora-rtc/ | Rates |
| 18 | Kick user / banning rules | Agora | https://docs.agora.io/en/api-reference/faq/integration/kick_user | Removal, privileges, rate limits |
| 19 | Restrict media zones | Agora | https://docs.agora.io/en/server-gateway/develop/network-geofencing | Geofencing areas |
| 20 | Twilio Video pricing | Twilio | https://www.twilio.com/en-us/video/pricing | Rate |
| 21 | Twilio Video will remain a standalone product | Twilio | https://www.twilio.com/en-us/changelog/-twilio-video-will-remain-a-standalone-product | EOL reversal |
| 22 | JaaS pricing | 8x8 | https://cpaas.8x8.com/en/pricing/jitsi-as-a-service-pricing/ | MAU tiers |
| 23 | Vonage participant pricing article | Vonage | https://api.support.vonage.com/hc/en-us/articles/6646227378204 | Rate (pricing page refused fetch) |
| 24 | Amazon Chime SDK pricing | AWS | https://aws.amazon.com/chime/chime-sdk/pricing/ | Rate |
| 25 | Update on support for Amazon Chime | AWS | https://aws.amazon.com/blogs/messaging-and-targeting/update-on-support-for-amazon-chime | End-user service end; SDK unaffected |
| 26 | Realtime SFU pricing | Cloudflare | https://developers.cloudflare.com/realtime/sfu/pricing/ | Egress pricing |
| 27 | RealtimeKit pricing | Cloudflare | https://developers.cloudflare.com/realtime/realtimekit/pricing/ | Rates |
| 28 | RealtimeKit presets | Cloudflare | https://developers.cloudflare.com/realtime/realtimekit/concepts/preset | Media permissions |
| 29 | Zoom developer pricing | Zoom | https://www.zoom.us/pricing/developer | Video SDK rate |
| 30 | 100ms documentation | 100ms | https://www.100ms.live/docs | Status |
| 31 | Whereby Embedded pricing | Whereby | https://whereby.com/information/embedded/pricing | Rates |
| 32 | (reserved) | — | — | — |
| 33 | Subprocessors; Data Processing Addendum | LiveKit | https://livekit.com/legal/subprocessors ; https://livekit.com/legal/data-processing-addendum | Privacy facts |
| 34 | GDPR compliance | Daily | https://www.daily.co/security/gdpr/ | DPA on request |
| 35 | Oracle Cloud Riyadh region | Oracle | https://www.oracle.com/sa/cloud/cloud-regions/riyadh/ | Saudi regions |
| 36 | OCI pricing / VCN pricing | Oracle | https://www.oracle.com/cloud/pricing/ ; https://www.oracle.com/cloud/networking/virtual-cloud-network/pricing/ | 10 TB free egress; same price across regions |
| 37 | Dammam region access | Google Cloud | https://docs.cloud.google.com/docs/dammam-region-access | CNTXT access condition |
| 38 | Saudi Arabia cloud regions (tracker, secondary) | vision2030.ai | https://vision2030.ai/sectors/technology/saudi-arabia-cloud-regions/ | Launch dates (secondary, to re-verify) |
| 39 | Saudi Arabia East available November 2026 | Microsoft | https://news.microsoft.com/source/emea/2026/08/microsoft-announces-saudi-arabia-east-datacenter-region-will-be-available-in-november-2026/ | Azure status |
| 40 | AWS Saudi region announcements | Amazon / Saudi MCIT | https://www.aboutamazon.com/news/aws/aws-cloud-region-saudi-arabia ; https://mcit.gov.sa/en/node/256504 | AWS status |
| 41 | LiveKit Enterprise listing | AWS Marketplace | https://aws.amazon.com/marketplace/pp/prodview-fkryfo4mzfn62 | Enterprise reference price (as reported by search; not opened) |
| 42 | LiveKit Cloud overview | LiveKit | https://docs.livekit.io/intro/cloud/ | 99.99 % wording, compliance claims |
| 43 | Amazon Chime SDK SLA | AWS | https://aws.amazon.com/chime/chime-sdk/sla/ | SLA reference |

**Sources not reached**: Vonage official pricing page (HTTP 403); Oracle compute price list (HTTP 403); LiveKit SLA legal page (HTTP 404); LiveKit Saudi data-sovereignty field guide (HTTP 404); Daily geographic-regions guide (HTTP 404); Daily meeting-token configuration page (HTTP 404). Open-source licences of mediasoup (ISC), Janus (GPL-3.0), Jitsi (Apache-2.0) and coturn (BSD) are stated from repository knowledge and must be re-verified before any adoption.

---

## 17. Unresolved technical unknowns

| ID | Unknown | Resolution path |
|---|---|---|
| U-01 | LiveKit Cloud retention of logs, analytics and session metadata | Ask provider; DPA schedule review |
| U-02 | Daily subprocessor list, data region of metadata, E2EE support | Ask provider |
| U-03 | Behaviour of `max_participants` on race conditions (two joins at once) | PoC P06 |
| U-04 | Daily duplicate-identity handling and timing of ANIS-side ejection | PoC P07 |
| U-05 | Actual KSA latency to each region and real TURN relay share | PoC P16–P18 |
| U-06 | iOS in-app browser (WhatsApp) WebRTC support level | PoC P05 |
| U-07 | Self-hosted node sizing and Redis need for multi-node | PoC P19 |
| U-08 | Saudi cloud compute prices (OCI, Alibaba, Google via CNTXT, STC) | Price quotes after budget approval |
| U-09 | Azure Saudi Arabia East and AWS Saudi region launch status | Re-verify at decision time |
| U-10 | Whether LiveKit runtime permission update can switch audio-only ↔ video safely (mode switch) | PoC; current design creates a new generation instead |
| U-11 | VAT treatment for the association | Accountant |
| U-12 | Written SLA and support terms for any selected plan | Provider sales contact (after authorization) |

---

## 19. Owner-approved engineering findings RTC-ST-F01 to F10 (revision 0.2)

The owner accepted this study on 2026-12-06 subject to ten engineering findings. This section records the corrections. **Where an earlier section conflicts with this one, this section prevails.** Dispositions: §19.11. Nothing here is practically verified; RTC-04 results are reported in the RTC-04 documents, not here.

### 19.1 RTC-ST-F01 — Token revocation and replay

Short-lived tokens and room generations do **not** by themselves guarantee revocation. Nine different things were conflated:

| Mechanism | What it does | What it does not do |
|---|---|---|
| ANIS authorization revocation | Changes local state; stops the application treating the user as authorized | Does not touch the media server or any issued token |
| Refusal to issue new tokens | Stops new tokens for that user, room or generation | Does not affect a token already issued |
| Active participant removal (`RemoveParticipant`) | Disconnects the current connection | On LiveKit OSS the token stays valid until expiry [DOC #4] |
| Provider-side invalidation of issued tokens | Makes an issued token unusable before expiry | Source #5 states LiveKit Cloud does this on removal; **no equivalent is documented for LiveKit OSS** |
| Token expiration | Stops **new** connections after expiry | "Expiration time only impacts the initial connection, and not subsequent reconnects" [DOC #4]: it does not disconnect anyone |
| SDK reconnection | Resumes an existing session after a network loss | Whether a removed participant can resume is [PoC] |
| Direct connection with a previously issued token | The media server validates signature, expiry, room and identity only | **A generation check performed only by Laravel is never consulted** |
| Room deletion (`DeleteRoom`) | Disconnects everyone in the room | Does not invalidate tokens for that room name |
| Automatic room creation | With auto-create enabled, a valid token for a deleted room can recreate it on join | Must be disabled, and rooms created by API only, for deletion to be meaningful [PoC] |

Mitigation options [PROP; none demonstrated]:

| Option | Effect | Limit |
|---|---|---|
| Short token lifetime | Narrows the replay window | A window remains; a lifetime shorter than the join flow breaks legitimate joins |
| New room name per generation + automatic room creation disabled | An old token can only target the old room, which no longer exists | Does not help while the old room still exists |
| Delete the room and start a new generation when a removal must be durable | Old tokens have no room to join | Disconnects the remaining participant too |
| Webhook-driven reactive removal of unexpected joins | Removes a replayed connection after it joins | Reactive: media may flow briefly; depends on webhook delivery and the application being up |
| API key rotation | Invalidates every token signed with the key | Emergency measure; affects all rooms |
| LiveKit Cloud token revocation on removal | Provider-side invalidation | Cloud only; documented, not tested |

Complete revocation is **not claimed**. Unresolved behaviour is carried into RTC-04 (POC-SEC-04, 05, 06).

### 19.2 RTC-ST-F02 — Duplicate connections and device switching

Six cases, previously merged under "single identity":

| Case | Meaning | Position |
|---|---|---|
| One active connection per identity | The media server keeps one connection per identity per room | Documented for LiveKit ("only the most recent one to join can remain"); [PoC] |
| Legitimate device switching | The same person moves to another device or tab | Policy pending owner review (OQ-RTC-04) |
| Duplicate identity replacement | A newer connection displaces the older one | A side effect of the rule above; the displaced user needs an understandable message |
| Credential sharing | The user gives their account or token to another person | Not prevented by replacement: the sharer is simply displaced (RTC-CMP-13) |
| Stolen-token replay | An attacker connects with a captured token | **Not prevented by replacement**; the attacker displaces the legitimate participant. Controls are those of §19.1 |
| Reconnection after network interruption | The same client resumes | Must not be confused with a second device |

"Newest replaces oldest" is therefore **not** replay prevention. The device-switching policy stays pending. Actual behaviour is tested in RTC-04 (POC-SEC-03).

### 19.3 RTC-ST-F03 — Session termination during infrastructure failure

The Laravel scheduler and queue worker do **not** guarantee termination at `ends_at`. Local booking state is not evidence that media has stopped.

| Failure | Effect on termination |
|---|---|
| Queue worker stopped | The removal or room-delete job is not executed; media continues |
| Scheduler stopped | The `ends_at` trigger and reconciliation do not run; media continues |
| Application unavailable | No trigger, no webhook processing; media continues |
| Media-server API unavailable | The call fails; media may continue if the media plane is still up |
| Delayed removal | Media continues until the call succeeds |

No LiveKit room option for a maximum duration was identified in the documentation reviewed [UNK]. Options for an independent stop [PROP]:
- A small watchdog running beside the media server, independent of the Laravel host, that deletes rooms past an end time stored when the room is created.
- Retry with back-off and reconciliation after recovery, then **verified** termination (participant list empty or room gone) before the booking is treated as ended.
- A client-side timer is a courtesy only and is not a control.

No termination SLA is approved. Whether termination can be guaranteed is an **unresolved engineering risk**, carried into RTC-04 (POC-SEC-09, 10).

### 19.4 RTC-ST-F04 — Sensitive data and residency

See ANIS-RTC-003 §20.4. For this study: sensitivity does not determine hosting; RTC-DEC-09 stays deferred; Saudi-only hosting is a conservative planning scenario (§14.3).

### 19.5 RTC-ST-F05 — Hidden participants and administrative access

| Capability | LiveKit behaviour (documented unless marked) | First-release position |
|---|---|---|
| `hidden` participant grant | A token can make a participant invisible to others [DOC #4] | **Never issued.** Token builder has no code path for it; automated test inspects every issued token |
| `roomAdmin`, `roomCreate`, `roomList`, `roomRecord` grants | Administrative rights carried in a token | Never issued to a browser. Server calls are signed with the API key and stay on the server |
| API key and secret | Full-privilege server credential: can mint any token, including hidden or admin [ASM from the token model] | Whoever holds the secret can join silently. Store outside the web root, restrict access, rotate, never send to the browser |
| Provider dashboard (Cloud) | Console users can view rooms; join capability [UNK] | Named accounts, MFA, least privilege; staff access terms need contractual verification |
| Infrastructure administrators (self-hosted) | Root on the SFU host can read keys and, without E2EE, reach decrypted media in memory or by attaching a client | Limited by host access control and audit. **Not technically prevented** |
| Egress and recording | Separate service; needs the `roomRecord` grant | Not deployed, grant never issued; recording stays excluded |
| Administrative auditability | Server logs and webhooks show joins; a hidden join is still a server-side join event [PoC] | Webhook and log review as detection, not prevention |

It is **not** claimed that operators are technically unable to access media. Only an end-to-end encryption design, which is deferred (RTC-DEC-12), could establish that property. RTC-04: POC-SEC-08.

### 19.6 RTC-ST-F06 — Gate verification

Recount and statuses: §14.3. The gate table in §6 predates the privacy constraints; its "Pass" entries mean "documented" only and are superseded by §14.3.

### 19.7 RTC-ST-F07 — Financial model

The §10.7 TCO is kept as an **economic study scenario**. It mixes cash and effort, so it must not be read as an amount payable by the association. Three categories:

**A. Direct cash expenditure** (external, excluding VAT; VAT treatment unknown). No monitoring service, paid support or separate TURN service is priced.

| Scenario | USD / month | SAR, 12 months | SAR, 36 months | Basis |
|---|---:|---:|---:|---|
| Local PoC on a developer machine (RTC-04) | 0 | 0 | 0 | Open-source software, existing hardware, no account |
| Minimal single-server test infrastructure | Unknown | Unknown | Unknown | Not priced: official Saudi-region compute prices were not obtained |
| LiveKit Cloud Ship, 50 beneficiaries | 50 | 2,250 | 6,750 | Published price [DOC] |
| LiveKit Cloud Ship, 1,000 beneficiaries | 90.08 | 4,054 | 12,161 | Published price [CALC] |
| LiveKit Cloud Scale (region pinning) | 500 | 22,500 | 67,500 | Published price [DOC] |
| Daily, 50 beneficiaries | 0 | 0 | 0 | Inside the free tier, which is not guaranteed to continue |
| Daily, 1,000 beneficiaries | 303.75 | 13,669 | 41,006 | Published price [CALC] |
| Self-hosted, production single server | Estimated 75–300 | 3,375–13,500 | 10,125–40,500 | **Estimate**: half of the two-node assumption; not a quote |
| Self-hosted, production high availability (two nodes) | Estimated 150–600 | 6,750–27,000 | 20,250–81,000 | **Assumption range** from §10.2; not a quote |

Two production servers are **not** required for a PoC or for a first test deployment. A single server has no redundancy, which is a continuity decision (RTC-OPS-14), not a feasibility limit.

**B. One-time implementation effort** (hours; internal engineering effort, not an invoice). The split inside the totals is not estimated separately: development, integration, testing, security review and deployment preparation are all included.

| Item | Low | Medium | High |
|---|---:|---:|---:|
| Common integration, all models | 120 | 200 | 300 |
| Additional self-hosted build | 80 | 160 | 240 |

**C. Recurring operational effort** (hours per month): maintenance, monitoring, incident response, updates and support.

| Model | Low | Medium | High |
|---|---:|---:|---:|
| Managed | 4 | 8 | 12 |
| Self-hosted | 12 | 24 | 40 |

**How to read the money figures**
- **Actual external expenditure** is category A only.
- **Internal engineering effort** is categories B and C in hours.
- **Economic opportunity cost** is B and C multiplied by an hourly rate. The SAR 150 / 250 / 350 rates in §10.6 are **study assumptions, not an approved engineering rate**, and the resulting §10.7 totals are economic values, not invoices.
- **Customer pricing** to the association is not proposed or approved anywhere in this study.

### 19.8 RTC-ST-F08 — Minor beneficiaries

See ANIS-RTC-003 §20.8. For this study: a guardian joining remotely would be a third remote participant and would conflict with the two-participant R1 policy (RTC-CMP-01); a guardian physically present with the beneficiary would not. No guardian workflow is designed and no age rule is adopted.

### 19.9 RTC-ST-F09 — PoC versus production readiness

| Level | What establishes it | Covered by a local RTC-04 PoC? |
|---|---|---|
| Local technical feasibility | Two browsers exchange audio and video through the engine | Yes |
| Functional verification | Controls work in the tested configuration | Partly (tested cases only) |
| Security verification | Negative tests in the tested configuration | Partly; no penetration test, no TLS or TURN in a loopback setup |
| Browser compatibility | Tests on real browsers and devices | Only the desktop browsers installed locally |
| Real-world network performance | Tests over real networks | **No** |
| Production infrastructure readiness | Deployed, monitored, recoverable infrastructure | **No** |
| Regulatory compliance | Legal review and required assessments | **No** |
| Association approval | Association decision (AQ-RTC-01) | **No** |
| Production acceptance | Owner and association acceptance after a pilot | **No** |

A successful local PoC is **not** evidence of Saudi data residency, Saudi network latency, production capacity, a production SLA, mobile-carrier compatibility, legal compliance, production security or readiness for real beneficiaries.

### 19.10 RTC-ST-F10 — Cross-study consistency

| Topic | Corrected position |
|---|---|
| Sensitive data vs residency | Separate questions; no Saudi-only conclusion (§14.3; ANIS-RTC-003 §20.4) |
| Gate counts | 18 mandatory, 1 conditional, 5 preferences in both studies (§14.3) |
| SFU | Preferred architecture for ANIS; P2P is technically possible but a weaker fit (§1, finding 1) |
| Hosting | Limits are those of the current account type, assessed from documentation, not measured (§1, finding 2; §8.1) |
| Documented vs verified | "Pass" in §5–6 means documented; nothing is practically verified in this study |
| Open-source licences | LiveKit server Apache-2.0 (stated in the study sources; verified against the downloaded release in RTC-04). The mediasoup (ISC), Janus (GPL-3.0), Jitsi (Apache-2.0) and coturn (BSD) licences were stated from general knowledge and **not re-read**; they do not affect the shortlist, which contains only LiveKit and Daily |
| Elimination reasons | Unchanged, but each is a documentation-based fit assessment on 2026-12-06, not a tested failure. 100ms and Vonage were eliminated for unverifiable information, not for a proven defect |
| Pricing | Published prices on 2026-12-06; self-hosted compute is an assumption range; Vonage and Oracle price pages were unreachable |
| E2EE | Deferred (RTC-DEC-12). Without E2EE the SFU and its operator can access media; with E2EE, signaling and metadata stay visible, and server-side recording is not possible |
| Future recording | Outside R1. Server-side recording and E2EE are mutually exclusive in practice; a recording design would need its own study |

### 19.11 Dispositions

| Finding | Disposition | Open part |
|---|---|---|
| RTC-ST-F01 | Corrected in documentation (§19.1); **carried forward to RTC-04** | Revocation of issued tokens on LiveKit OSS not demonstrated |
| RTC-ST-F02 | Corrected in documentation (§19.2); carried forward to RTC-04 | Device-switching policy pending owner review (OQ-RTC-04) |
| RTC-ST-F03 | Corrected in documentation (§19.3); carried forward to RTC-04 | Guaranteed termination is an unresolved engineering risk; no SLA |
| RTC-ST-F04 | Corrected in documentation (§14.3) | Pending legal review (LQ-RTC-01, LQ-RTC-05); RTC-DEC-09 deferred |
| RTC-ST-F05 | Corrected in documentation (§19.5); carried forward to RTC-04 | Provider staff access pending contractual verification; operator access pending production verification |
| RTC-ST-F06 | Corrected in documentation (§14.3) | Items pending contractual, PoC and production verification as listed |
| RTC-ST-F07 | Corrected in documentation (§19.7) | Saudi-region compute prices unknown; budget pending association approval (AQ-RTC-10) |
| RTC-ST-F08 | Corrected in documentation (gap recorded, §19.8) | Pending association approval and legal review |
| RTC-ST-F09 | Corrected in documentation (§19.9) | Production levels pending production verification |
| RTC-ST-F10 | Corrected in documentation (§19.10) | Licences of non-shortlisted projects not re-read |

---

## 19A. Addendum A — LiveKit Cloud reassessment (2026-12-07)

A targeted reassessment of LiveKit Cloud against LiveKit OSS was requested by the owner after RTC-04. It is recorded in [Addendum A](ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md) and does not rewrite this study. Points that update statements above:

| Earlier statement | Update |
|---|---|
| RTC-DEC-09 deferred; Saudi-only hosting a conservative planning scenario (findings 8, 9, 11; §14.2; §19.4) | Storage of beneficiary data and the ANIS database in Saudi Arabia is now an owner-confirmed requirement. Cross-border processing of media, signalling and provider telemetry is still undecided |
| Cloud retention of logs and metadata "Not stated [UNK]" (§13.5) | The DPA of 2026-11-24 states: telemetry up to 60 days, observability data up to 30 days, service logs and a truncated-IP event copy processed in the United States |
| `RemoveParticipant` with token revocation on Cloud (finding 4; §19.1) | Confirmed in documentation with its limits: `nbf` cutoff, one-minute default buffer, explicit `revoke_token_ts`, **10-minute retention**. Not tested |
| Prices of 2026-12-06 (§10.2) | Re-read on 2026-12-07: Build, Ship and Scale figures unchanged |
| Hybrid C variant (§8.4) | A separate Option C, LiveKit OSS with a custom Signalling Gateway, was costed in the addendum and is suspended |

The conditional preference of §14.2 stands. The addendum adds that LiveKit Cloud does not, by documentation, remove the two unmet RTC-04 outcomes (replay displacement and no provider-side session deadline). No provider or plan is selected.

**Owner decision, 2026-12-07 (after the addendum):** LiveKit OSS, self-hosted, is the primary technology for continued development (Model B of this study; decision matrix §6). LiveKit Cloud evaluation is suspended and the addendum is a historical reference. This is a development direction, not a production deployment or spending decision; §14.2 remains the record of the conditional study preference.

## 20. Change log

| Version | Date | Change |
|---|---|---|
| 0.1 | 2026-12-06 | First draft of RTC-03 study; pending owner review |
| 0.1 (reconciled) | 2026-12-06 | §14.3 added: shortlist rechecked against ANIS-RTC-003 TSC gates; Daily limited to the foreign-processing outcome; no provider selected |
| 0.2 | 2026-12-06 | Owner findings RTC-ST-F01 to F10 applied: §19 added; §14.3 rewritten with explicit statuses and recounted gates; executive findings 1, 2 and 11, E09, §6 and §7.3 rows corrected. Status: Owner Accepted — Study Basis with Open Dependencies |
| 0.2 + Addendum A | 2026-12-07 | §19A added, pointing to Addendum A (LiveKit Cloud reassessment). No earlier section rewritten; the accepted 0.2 text is unchanged. The addendum is pending owner review |
