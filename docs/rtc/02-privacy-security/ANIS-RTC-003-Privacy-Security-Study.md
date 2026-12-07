# ANIS-RTC-003 — RTC Privacy, Security and Legal Study (RTC-02)

| Field | Value |
|---|---|
| Document ID | ANIS-RTC-003 |
| Stage | RTC-02 — Privacy, recording and retention study (stage and document numbers are separate sequences; RTC-02 produces ANIS-RTC-003) |
| Version | 0.2 |
| Status | **Owner Accepted — Study Basis with Open Dependencies** — accepted by the owner on 2026-12-06 as the basis for the authorized isolated technical experiment (RTC-04), with ten engineering findings (RTC-ST-F01 to F10). Not production approval, legal approval, association approval, provider selection or spending authorization. Not legal advice. Corrections and dispositions: §20. Where an earlier section conflicts with §20, §20 prevails |
| Date | 2026-12-06 |
| Research date | 2026-12-06 (all web sources accessed on this date) |
| Baseline | ANIS-RTC-001 revision 0.2.1, **Owner Accepted — Study Baseline** (2026-12-06); RTC Decision Matrix 0.2.1 (RTC-DEC-01 to 16); Pending Association and Legal Approvals Register 0.2.1 (AQ-RTC, LQ-RTC, OQ-RTC); ANIS-CR-004 Draft 0.2.1 |
| Related | [ANIS-RTC-001](../01-requirements/ANIS-RTC-001.md); [RTC-DECISION-MATRIX](../01-requirements/RTC-DECISION-MATRIX.md); [Register 07 v0.2.1](../01-requirements/reviews/v0.2.1/07-Pending-Association-and-Legal-Approvals-Register.md); [ANIS-CR-004](../01-requirements/ANIS-CR-004-DRAFT.md); ANIS-RTC-002 (RTC-03 output, not yet created) |
| Authorities | OWN = project owner; ASSOC = association (controller); LEGAL = qualified legal or privacy counsel (advisory) |
| Language | English study draft; the official version follows the project Arabic convention after approval |
| Changes to other documents | None. This study proposes; it does not modify the baseline, the decision statuses or the approval registers |

## 0. How to read this study

**Statement labels** used throughout:

| Label | Meaning |
|---|---|
| **[FACT]** | Documented fact: read in an official source on the research date, or in the project baseline or code |
| **[ASSUMPTION]** | Working assumption of this study; to be confirmed |
| **[PROPOSAL]** | Recommendation of this study; proposed, not adopted |
| **[UNKNOWN]** | Not established; needs a source, a test, the association or counsel |

**Regulatory classification** (section 2):

| Class | Meaning |
|---|---|
| Confirmed requirement | The rule exists in an official text read on the research date and its trigger is met on the documented facts |
| Potentially applicable | The rule exists, but whether ANIS meets its trigger depends on facts not yet confirmed |
| Recommended practice | Not binding on the documented facts; adopted as good practice |
| Needs qualified legal advice | Interpretation required; this study does not conclude |
| Needs association confirmation | Depends on facts only the association can state |

**Boundaries.** All AQ-RTC, LQ-RTC and open OQ-RTC items remain **Pending**. RTC-DEC-09 (data residency) remains **Deferred**. RTC-DEC-12 E2EE remains **deferred**. Article numbers are cited only where they were read in the source on the research date. Proposals are labelled P-xxx and are **proposed, not adopted**; no new RTC-xxx identifier is created.

---

## 1. Executive summary

| # | Finding | Label |
|---|---|---|
| 1 | The Saudi Personal Data Protection Law (PDPL, Royal Decree M/19 of 9/2/1443H, amended by Royal Decree M/148 of 5/9/1444H) and its Implementing Regulation are in force and apply to the association as controller of beneficiary data. | [FACT] |
| 2 | The project overview describes ANIS as organizing religious and spiritual support and counselling for palliative-care patients and their companions; the booking form collects a hospital name, age and gender. RTC sessions therefore very likely reveal **health data** (the PDPL definition covers physical, mental and psychological health) and possibly **religious belief** — both categories of **sensitive data** under the PDPL. | [FACT] for the definitions and the documented service; final classification **needs qualified legal advice** |
| 3 | If counsel classifies the data as sensitive, the Implementing Regulation attaches conditions: explicit consent **where consent is the lawful basis** (Art. 11(2)), a written impact assessment (Art. 25), health-data safeguards (Art. 26), and possibly a data-protection officer (Art. 32(1)(c)). Legitimate interest cannot be used for sensitive data (Art. 16). **Consent is not assumed to be the only possible lawful basis**; the applicable basis is for counsel (§20.4) | [FACT] for the rules; classification and basis **need legal advice** |
| 4 | Breach notification to the competent authority within **72 hours** of awareness, where harm is possible, is a confirmed obligation (Implementing Regulation Art. 24). A processor contract with the minimum content of Art. 17 (including breach notice, sub-processor approval and cross-border exposure) is required for any RTC provider. | [FACT] |
| 5 | Transfers outside the Kingdom are allowed under the Transfer Regulation, subject to its conditions. For **sensitive data** the "limited transfer" and "direct service" exemptions are not available and a **prior risk assessment** is required for sensitive or continuous transfers (Transfer Regulation Art. 4(2), Art. 7(1)). **This conditions transfers; it does not by itself prohibit them or require Saudi-only hosting.** A managed RTC provider outside KSA would likely need a documented safeguard and a transfer risk assessment (§20.4) | [FACT] for the rules; application **needs legal advice** |
| 6 | SDAIA published **draft** amendments to the Implementing Regulation (consultation 6 October – 5 November 2026) that would add a general in-Kingdom storage obligation, make registration mandatory for controllers processing sensitive data or transferring data abroad, and require 72-hour notification regardless of likely harm. No evidence of adoption was found on the research date. | [FACT] (secondary source); status [UNKNOWN] |
| 7 | NCA ECC-2:2024 is mandatory for government entities, their affiliates and CNI operators; it is **recommended practice** for ANIS on the documented facts. NCA NCNICC-1:2025 (non-CNI private sector) may apply depending on whether a non-profit association counts as a "private sector entity" and on its size tier — **needs legal advice**. | Mixed; see section 2 |
| 8 | Health-sector telemedicine rules (MoH licensing, Saudi Health Council / NHIC) apply to licensed telemedicine services; whether a spiritual-support service for patients falls in scope was not established. Official MoH texts could not be read on the research date. | Potentially applicable; **needs association confirmation and legal advice** |
| 9 | WebRTC mandates DTLS-SRTP (RFC 8827). With an SFU or managed media server, media is decrypted at the server unless application-level E2EE (SFrame, RFC 9605; W3C Encoded Transform, Working Draft) is used. HTTPS and DTLS-SRTP are **not** E2EE. | [FACT] |
| 10 | Even with only opaque IDs (RTC-PRV-01), the RTC provider necessarily processes IP addresses, device and network metadata and the media itself. Pseudonymous identifiers are not anonymous. The baseline wording of RTC-PRV-01 understates what the provider receives. | [FACT] (technical); see section 16 |
| 11 | A Saudi media region alone does not establish residency: signaling, TURN, logs, analytics, backups, support access and sub-processors can sit elsewhere. Residency must be assessed per data path (section 5). RTC-DEC-09 stays deferred. | [FACT] / [PROPOSAL] |
| 12 | Booking validation accepts ages 0–130, so minor beneficiaries are possible; guardian rules exist in the Implementing Regulation (Art. 13). The RTC baseline does not yet address minor beneficiaries. | [FACT]; policy **needs association confirmation** |
| 13 | 24 technology-selection constraints (TSC) are proposed for RTC-03: **18 mandatory gates, 1 conditional gate (TSC-24) and 5 preferences** (section 13; recount in §20.6) | [PROPOSAL] |
| 14 | A pre-pilot compliance package is proposed: legal opinion on sensitivity and legal basis, DPIA, transfer risk assessment (if any data leaves KSA), processor agreement, privacy-notice update, breach runbook, registration and DPO determination. | [PROPOSAL] |
| 15 | No recording in R1 remains the lowest-risk option; future recording multiplies obligations (consent, at-rest encryption, retention, backup expiry, rights handling) and is incompatible with E2EE when recorded server-side. | [PROPOSAL] |

---

## 2. Applicable regulatory findings

Research date for every item: **2026-12-06**. Source numbers refer to section 15.

### 2.1 Personal Data Protection Law (PDPL) and Implementing Regulation

| ID | Finding | Source | Classification | Notes |
|---|---|---|---|---|
| REG-01 | The PDPL applies to processing of personal data in the Kingdom; amended by Royal Decree M/148. The Implementing Regulation (Art. 1) cites the law as M/19 dated 9/2/1443H, amended by M/148 dated 5/9/1444H | S1, S2 | Confirmed requirement | Effective dates not shown on the portal pages read |
| REG-02 | Sensitive data (PDPL Art. 1(11)) includes religious belief and health data; health data (Art. 1(13)) covers physical, mental or psychological health and related health services | S1 | Needs qualified legal advice (application) | Service context in section 3.2 |
| REG-03 | Controller (Art. 1(18)) determines purpose and means; processor (Art. 1(19)) processes on the controller's behalf | S1 | Confirmed requirement | Association = controller [ASSUMPTION, to confirm] |
| REG-04 | Consent is the general basis (PDPL Art. 5(1)); exceptions in Art. 6; legitimate interest excludes sensitive data (PDPL Art. 6(4); Implementing Regulation Art. 16(1)(c)) | S1, S2 | Needs qualified legal advice | Which basis the association uses for sessions is undocumented |
| REG-05 | Consent must be free, documented (time and method) and separate per purpose; **explicit** consent required for sensitive data (Implementing Regulation Art. 11(1), 11(2)(a)) | S2 | Potentially applicable (if consent is the basis and data is sensitive) | Affects RTC consent screen and future recording |
| REG-06 | Withdrawal of consent at any time; processing stops without unjustified delay; earlier lawful processing unaffected; withdrawal no harder than consent (Implementing Regulation Art. 12) | S2 | Confirmed requirement (where consent is used) | Relevant to future recording (LQ-RTC-02) |
| REG-07 | Legal guardian acts for persons lacking capacity; consent must not harm the subject's interests (Implementing Regulation Art. 13; Art. 3(3)) | S2 | Needs association confirmation | Minors possible (section 3.3) |
| REG-08 | Notice at or before collection: controller identity, DPO contact, legal basis and purpose, retention or how it is determined, rights, withdrawal, whether mandatory (Implementing Regulation Art. 4(1)) | S2 | Confirmed requirement | Drives section 9; RTC-PRV-08 |
| REG-09 | Data-subject rights: access (Art. 5), copy (Art. 6), correction (Art. 7), destruction (Art. 8); response within 30 days, extendable by 30 with notice (Art. 3) | S2 | Confirmed requirement | Provider must support export/delete (TSC-13) |
| REG-10 | Destruction when no longer needed, on withdrawal or on request, including copies and backups, subject to legal requirements (Implementing Regulation Art. 8) | S2 | Confirmed requirement | Relevant to logs, telemetry, future recordings |
| REG-11 | Retain the minimum data needed (Implementing Regulation Art. 19(2)) | S2 | Confirmed requirement | RTC-PRV-07 |
| REG-12 | Processor selection: sufficient guarantees; contract content (purpose, data categories, duration, breach notice without undue delay, cross-border exposure, named sub-processors); instructions; periodic verification; sub-processor prior approval with objection (Implementing Regulation Art. 17; PDPL Art. 8) | S1, S2 | Confirmed requirement | TSC-01, TSC-02 |
| REG-13 | Security: technical, organizational and administrative measures; follow NCA controls or recognized best practice if not bound by them (Implementing Regulation Art. 23) | S2 | Confirmed requirement | Links to section 2.2 |
| REG-14 | Breach notification to the competent authority within 72 hours of awareness where harm is possible; content (Art. 24(1)(a)–(e)); late information with reasons (24(2)); records (24(3)); data-subject notice without undue delay where harm is likely (24(5)); PDPL Art. 20 | S1, S2 | Confirmed requirement | TSC-14; P-SEC-14 |
| REG-15 | Impact assessment required where processing involves sensitive data, links datasets, involves vulnerable persons at scale, systematic monitoring, emerging technology, or likely serious harm (Implementing Regulation Art. 25) | S2 | Potentially applicable (likely triggered by sensitive data) | P-PRV-01 |
| REG-16 | Health data safeguards: role separation and access levels, documented processing stages and responsible persons, processors bound to the same measures, minimum processing (Implementing Regulation Art. 26) | S2 | Potentially applicable | Matches RTC-ADM-12, ADM-13 direction |
| REG-17 | DPO required where core activities involve sensitive data, regular and systematic monitoring, or (public entity) large-scale processing (Implementing Regulation Art. 32(1)); PDPL Art. 30(2) | S1, S2 | Potentially applicable — needs legal advice | Whether spiritual support of patients is a "core activity involving sensitive data" |
| REG-18 | Records of processing activities kept for the processing period plus five years (Implementing Regulation Art. 33) | S2 | Confirmed requirement | RTC adds a new processing activity |
| REG-19 | National Register of Controllers (PDPL Art. 30(4)(c); Implementing Regulation Art. 34). Current SDAIA rules (August 2024, per secondary source) require registration of public entities, controllers whose main activity is processing, and controllers processing high-risk sensitive data | S1, S2, S7 | Needs qualified legal advice | Registration rules text not read directly |
| REG-20 | Penalties: up to SAR 5 million fine for violations (PDPL Art. 36(1)); imprisonment up to 2 years and/or SAR 3 million for disclosing sensitive data with intent to harm or for gain (Art. 35(1)) | S1 | Confirmed (context) | Risk-impact input |

### 2.2 Transfer of personal data outside the Kingdom

| ID | Finding | Source | Classification | Notes |
|---|---|---|---|---|
| REG-21 | Transfers governed by PDPL Art. 29 and the Transfer Regulation; destination must offer protection no lower than the law (PDPL Art. 29(2)(b)) | S1, S3 | Confirmed requirement (if any transfer) | Publication date of Transfer Regulation not shown on page; secondary sources date it to 2024 |
| REG-22 | Bases: adequacy list (Art. 3(1)); appropriate safeguards — standard contractual clauses, binding common rules, certification (Art. 4(1)) | S3 | Confirmed requirement (if any transfer) | TSC-24 |
| REG-23 | Exemptions (Art. 4(2)): limited transfers, direct services to the data subject, research and others; the limited-transfer, direct-service and research exemptions **exclude sensitive data**; safeguards still required; review every two years (Art. 4(4)) | S3 | Needs qualified legal advice | Likely unavailable for RTC media if data is sensitive |
| REG-24 | **Prior risk assessment** required for transfers under Art. 4 and for transfers of sensitive data or continuous / large-scale transfers (Art. 7(1)); content Art. 7(2)(a)–(f), including minimum-data measures | S3, S4 | Potentially applicable (likely) | SDAIA publishes a risk-assessment guideline (S4; not read in full) |
| REG-25 | Onward transfers covered (Art. 5) | S3 | Confirmed requirement (if any transfer) | Sub-processors abroad |
| REG-26 | Whether remote access from abroad (for example provider support staff) is a "transfer" is **not addressed** in the pages read | S2, S3 | Needs qualified legal advice | Section 5 treats it as potential transfer |

### 2.3 Draft amendments (not in force on the evidence found)

| ID | Finding | Source | Classification | Notes |
|---|---|---|---|---|
| REG-27 | SDAIA published draft amendments to the Implementing Regulation; consultation 6 October – 5 November 2026; would take effect 60 days after Official Gazette publication | S5 | Needs qualified legal advice (monitor) | No evidence of adoption found on 2026-12-06 |
| REG-28 | Draft Art. 23: controllers would store personal data inside the Kingdom; transfers still possible under the law | S5 | Needs qualified legal advice | Could narrow DEC-09 options; DEC-09 stays deferred |
| REG-29 | Draft Art. 34: registration mandatory for controllers processing sensitive data or data of persons lacking legal capacity, or transferring data abroad | S5 | Needs qualified legal advice | Several triggers plausibly met by ANIS |
| REG-30 | Draft: 72-hour breach notification regardless of likely harm; DPO where core activities are based on sensitive data | S5 | Needs qualified legal advice | Plan for the stricter version (P-SEC-14) |

### 2.4 Cybersecurity (NCA)

| ID | Finding | Source | Classification | Notes |
|---|---|---|---|---|
| REG-31 | ECC-2:2024 mandatory scope: government entities and affiliates (inside or outside KSA) and private entities owning, operating or hosting CNI; in-country hosting control removed and localization referred to NDMO/SDAIA | S8, S9 (secondary); S10 official PDF located but text not extractable | Recommended practice for ANIS (on documented facts) | ANIS is not documented as government, affiliate or CNI [ASSUMPTION] |
| REG-32 | CCC-2:2024 applies to cloud service providers and cloud service tenants within its scope; in-scope entities comply with ECC and CCC; old in-Kingdom provisions removed | S11 (secondary); official PDF located, not read | Recommended practice (tenant scope wording for 2024 not verified) | Useful checklist for provider evaluation |
| REG-32a | NCNICC-1:2025 (Non-CNI Private Sector Entities Cybersecurity Controls): applies to private-sector entities in KSA that are not CNI; Category A (large) and B (SME, 6–249 employees or SAR 3–200 million revenue) | S12, S13 (secondary) | Needs qualified legal advice | Whether a non-profit association is a "private sector entity", and its tier, unknown |
| REG-33 | Implementing Regulation Art. 23(2): follow NCA controls, or recognized best practice where not bound | S2 | Confirmed requirement | Makes ECC/NCNICC at least the reference baseline |

### 2.5 Health sector and non-profit regulator

| ID | Finding | Source | Classification | Notes |
|---|---|---|---|---|
| REG-34 | MoH telemedicine licensing (introduced 2018–2019, per secondary sources): telemedicine services provided by MoH-licensed facilities; Saudi Telemedicine Unit of Excellence within NHIC | S14 (secondary); S15 official PDF located, text not extractable, marked valid until March 2022 | Potentially applicable — needs association confirmation | Applies if sessions constitute health or telemedicine services. Do not assume ANIS is a licensed provider |
| REG-35 | Health data is treated as high risk; MoH, Saudi Health Council and other health requirements may apply in addition to the PDPL; no specific health-sector in-Kingdom hosting rule was found | S16 (secondary) | Potentially applicable | [UNKNOWN] whether NHIC policies bind a non-provider charity |
| REG-36 | National Center for Non-Profit Sector (NCNP): no data-handling rules for associations were found | — (search only) | Needs association confirmation | The association should check its own regulator obligations |

---

## 3. Data classification

### 3.1 Data categories

Sensitivity column: **P** = personal data; **P-S?** = personal data, potentially sensitive (legal confirmation needed); **S-ctx** = sensitive by context (reveals that a person is a palliative-care patient or companion receiving spiritual support); **Secret** = security secret, not personal data in itself.

| # | Category | Examples | Personal? | Sensitivity | R1 | Notes |
|---|---|---|---|---|---|---|
| D-01 | Beneficiary identity | Name, phone, e-mail, city, age, gender, hospital (booking form) | Yes | P-S? / S-ctx (hospital + service imply health status) | Existing (not new to RTC) | RTC must not send these to the provider (RTC-PRV-01) |
| D-02 | Provider (counsellor) identity | Name, account, assignment | Yes | P | Existing | Provider staff are data subjects too |
| D-03 | Booking information | Service, times, mode (audio/video), status, assignment | Yes (linkable) | S-ctx | Existing + mode | Mode choice is new RTC data |
| D-04 | Audio and video streams | Voice, face, surroundings, speech content | Yes | **P-S?** — content may reveal health, psychological state, religious belief, family matters | R1 (transit only, no recording) | Most sensitive item; processed by SFU/media server in clear unless E2EE |
| D-05 | Connection metadata | Join/leave times, durations, interruptions, telemetry status (RTC-OUT-04 to 06) | Yes (linked to booking) | S-ctx | R1 | Shows that a session took place and how long |
| D-06 | IP address and device information | IP, ICE candidates (including local addresses), user agent, OS, device labels, network type, quality stats | Yes | P | R1 | Unavoidably processed by signaling, TURN and media servers |
| D-07 | Room and participant identifiers | Room ID, opaque participant ID, generation number (RTC-SEC-15) | **Yes — pseudonymous, not anonymous** (ANIS can re-link) | P (S-ctx when linked) | R1 | LQ-RTC-05 |
| D-08 | Access tokens and grants | Provider JWT or equivalent, TURN credentials | Linked to a person while valid | Secret | R1 | Never logged (RTC-ENC-08) |
| D-09 | Audit records | Access granted/revoked, removals, fallback, rate-limit refusals (RTC-SEC-11, ADM-11) | Yes | S-ctx | R1 | No content, tokens or URLs |
| D-10 | Diagnostics and logs | Provider logs, application logs, error traces, webhook payloads | Yes (IDs, IPs) | P / S-ctx | R1 | Retention per SCOPE-PND-18 (pending) |
| D-11 | Provider analytics / quality dashboards | Per-session quality, geolocation estimates, browser stats | Yes | P | R1 (provider-side) | Often enabled by default at providers [ASSUMPTION] |
| D-12 | Webhook events | Participant joined/left, room finished | Yes (pseudonymous) | P | R1 | Authenticated (RTC-SEC-07) |
| D-13 | Consent and preference records | Mode choice, notice acknowledgement, future recording consent | Yes | S-ctx | R1 (notice), FUT (recording) | Evidence of consent (Implementing Regulation Art. 11(1)) |
| D-14 | Future recordings | Audio/video files, transcripts | Yes | **P-S? (highest)** | **Outside R1** | Section 10 |
| D-15 | Secrets and keys | Provider API secret, webhook secret, TURN shared secret, future recording keys | No (security) | Secret | R1 | RTC-ENC-06 |

### 3.2 Why sensitivity is likely (needs legal confirmation)

- **[FACT]** The project overview (section 1) describes ANIS as organizing religious and spiritual consultation and support for palliative-care patients and their companions; the overview lists the patient as the beneficiary and confidential counselling notes as restricted.
- **[FACT]** The booking form requires a hospital name, age and gender.
- **[FACT]** The PDPL defines health data to include psychological health and related health services, and lists religious belief and health data as sensitive (Art. 1(11), 1(13)).
- **[ASSUMPTION]** Session content and even the fact of a session can reveal that a person is a palliative-care patient (health) and seeks religious support (belief).
- **Consequence [PROPOSAL]:** plan the RTC design and the provider contract **as if** the data were sensitive until counsel decides otherwise (LQ-RTC-05 extended; section 14).

### 3.3 Minors and persons lacking capacity

- **[FACT]** Booking validation accepts ages 0 to 130; nothing in the RTC baseline restricts RTC to adults.
- **[FACT]** The Implementing Regulation (Art. 13) lets a legal guardian act and consent in the subject's interest.
- **[UNKNOWN]** Whether the association serves minors remotely, and whether a guardian must be present or consent. This is a new association question (section 12, proposed AQ-extension under AQ-RTC-08).

### 3.4 Pseudonymous is not anonymous

- **[FACT]** RTC-PRV-01 already treats opaque IDs as potentially personal data.
- **[PROPOSAL]** Treat D-05, D-06, D-07, D-10, D-11, D-12 as personal data in all contracts and retention rules. A provider holding only an opaque ID still holds the IP address and the media; ANIS holds the key to re-identification.

---

## 4. Data flows

### 4.1 Diagram

```mermaid
flowchart LR
    subgraph Users["Participants' devices"]
        B["Beneficiary browser<br/>(mic, optional camera)"]
        P["Provider browser<br/>(mic, optional camera)"]
    end

    subgraph ANIS["ANIS - association controller"]
        APP["Laravel app<br/>join policy, token issuance,<br/>outbox, audit"]
        DB[("ANIS database<br/>booking, room state,<br/>audit, connection summary")]
        LOG[("App logs / monitoring")]
    end

    subgraph RTC["RTC provider or self-hosted stack - processor (to confirm)"]
        SIG["Signaling service<br/>(WebSocket/HTTPS)"]
        TURN["STUN / TURN relay<br/>(UDP, TCP, TLS 443)"]
        SFU["SFU / media server<br/>decrypts SRTP unless E2EE"]
        API["Provider server API<br/>rooms, removal"]
        WH["Webhook sender"]
        PLOG[("Provider logs,<br/>analytics, backups")]
        SUP["Provider support /<br/>sub-processors"]
    end

    REC[("Future recording storage<br/>OUTSIDE R1 - not built")]

    B -- "HTTPS: page, join request" --> APP
    P -- "HTTPS: page, join request" --> APP
    APP -- "short-lived token<br/>(room, identity, generation)" --> B
    APP -- "short-lived token" --> P
    APP <--> DB
    APP --> LOG
    APP -- "server API over HTTPS<br/>(after commit, outbox)" --> API
    B -- "WSS signaling + token" --> SIG
    P -- "WSS signaling + token" --> SIG
    B -. "DTLS-SRTP media (direct or relayed)" .-> TURN
    P -. "DTLS-SRTP media" .-> TURN
    TURN -.-> SFU
    B -. "DTLS-SRTP media" .-> SFU
    P -. "DTLS-SRTP media" .-> SFU
    SIG --- SFU
    SFU --> PLOG
    SIG --> PLOG
    TURN --> PLOG
    WH -- "signed HTTPS webhook" --> APP
    SUP -. "remote support access<br/>(potential transfer)" .-> PLOG
    SFU -. "egress disabled in R1" .-> REC
```

**Notes.** [FACT] In WebRTC, each media leg is protected by DTLS-SRTP (RFC 8827). [FACT/technical] With an SFU, the DTLS-SRTP session terminates at the SFU, so the SFU can access clear media unless an application-level E2EE layer (SFrame) is added. A TURN relay forwards encrypted packets and does not hold the SRTP keys. A peer-to-peer topology is not excluded by the baseline, but it exposes each participant's IP address to the other and is not assumed here [ASSUMPTION; RTC-03 decides].

### 4.2 Component table

Roles: **C** = controller; **P** = processor; **SP** = sub-processor; role assignments are **[ASSUMPTION — to confirm contractually]**.

| Component | Data processed | Path | Possible storage | Third-party access | Cross-border potential | Role | Retention / deletion responsibility |
|---|---|---|---|---|---|---|---|
| Beneficiary browser | D-04, D-06, D-08, D-13 | Local capture; HTTPS to ANIS; WSS to signaling; DTLS-SRTP to TURN/SFU | Device-only preference (RTC-FR-04); browser cache | Persons physically present (RTC-CMP-10); browser extensions | Location of the user | Data subject's device | User; ANIS clears tokens on leave [PROPOSAL] |
| Provider browser | Same as above | Same | Same | Same | Same | Processing on behalf of the association (staff/volunteer) [ASSUMPTION] | Association policy for provider devices [PROPOSAL] |
| Laravel app (ANIS) | D-01–D-03, D-05, D-07–D-09, D-12, D-13, D-15 | HTTPS | ANIS database, logs | Hosting company (cPanel/WHM) staff | Depends on current hosting location [UNKNOWN] | C (association); developer/hosting as P | Association (SCOPE-PND-18 pending) |
| Signaling service | D-06, D-07, D-08, session descriptions, ICE candidates | WSS/HTTPS | Logs | RTC provider staff, SPs | High for managed services | P / SP | Provider per DPA; documented periods (TSC-05) |
| STUN/TURN relay | D-06, encrypted media packets | UDP/TCP/TLS 443 | Connection logs (IP, ports, bytes, times) | Provider or hosting operator | High if relays are global or "nearest region" | P / SP | Provider / operator |
| SFU / media server | **Clear media in memory** (D-04) unless E2EE; D-06, D-07 | DTLS-SRTP | None if recording/egress disabled; quality stats | Provider staff with infrastructure access | High for managed; none if self-hosted in KSA | P | Provider / operator; verify no media persistence (TSC-09) |
| Provider server API | D-07, room configuration | HTTPS from ANIS | Room records | Provider | High | P | Provider |
| Webhooks | D-07, D-05 events | HTTPS to ANIS (signed) | Provider event logs; ANIS DB | Provider | High | P (sender), C (ANIS receiver) | Both, per DPA |
| Monitoring / analytics | D-05, D-06, D-10, D-11 | Provider dashboards; any ANIS monitoring tool | Provider analytics stores | Provider, monitoring vendor | High | P / SP | Provider; ANIS for own monitoring |
| Provider support and SPs | Any provider-held data on access | Remote access | — | Support staff, cloud host, CDN | Potential transfer (REG-26) | SP | Provider; SP list (TSC-02) |
| Backups (ANIS and provider) | Copies of the above | — | Backup media | Backup vendor | Depends | P / SP | Backup expiry (RTC-PRV-06 principle, applied to logs) [PROPOSAL] |
| Future recording storage | D-14 | Egress from SFU | Object storage | Storage vendor | Depends | P / SP | **Outside R1** (RTC-DEC-03) |

**Existing cross-border context [FACT].** ANIS already uses the WhatsApp Cloud API (a foreign platform) and has an optional Google Sheets synchronization. These are outside the RTC scope but should be included in the same transfer assessment so that RTC is not assessed in isolation [PROPOSAL].

---

## 5. Data residency scenarios (RTC-DEC-09 remains deferred)

A **Saudi media region alone is not proof of residency.** Each row below must be evidenced separately in RTC-03 (TSC-03).

| Data path | Scenario A — Saudi-hosted (self-hosted or provider KSA region) | Scenario B — Regional outside KSA (for example a Gulf or nearby region) | Scenario C — International managed service |
|---|---|---|---|
| Media routing (SFU) | In KSA if every media node is pinned to KSA; verify that failover does not leave KSA | Outside KSA; transfer of D-04 (likely sensitive) | Usually "nearest region" routing; may cross several countries; cascading between regions possible |
| Signaling | Must also be pinned; often centralized at providers [UNKNOWN] | Outside KSA | Often a global control plane |
| TURN | Must be pinned; global anycast TURN defeats residency | Outside KSA | Global relays by default |
| Metadata storage (rooms, participants, events) | KSA only if the control-plane database is in KSA | Outside | Often in the provider's home country |
| Logs and analytics | Must be confirmed; logs often shipped to central tools | Outside | Outside; often third-party analytics SPs |
| Backups | Must be in KSA and expire | Outside | Outside |
| Future recording | KSA storage possible (outside R1) | Outside | Outside |
| Remote support access | Foreign support staff may still access → potential transfer (REG-26) | Same | Same |
| Transfer-regulation exposure | Lowest; residual for SPs and support access | Transfer Regulation applies; safeguard + risk assessment likely (REG-22–24) | Same as B, with more SPs and onward transfers |
| Draft Art. 23 localization exposure (if adopted) | Aligned | Needs transfer justification | Needs transfer justification |
| Operational fit with current cPanel/WHM hosting | Self-hosting an SFU/TURN needs dedicated servers, UDP ports, TLS and patching — not typical of shared hosting [ASSUMPTION; RTC-03] | No ANIS servers needed | No ANIS servers needed |

**Study position [PROPOSAL]:** keep all three scenarios open for RTC-03; require each candidate to fill this table with evidence; counsel decides acceptability (LQ-RTC-01). No country, region or provider is selected.

---

## 6. Security architecture

### 6.1 Encryption — three distinct properties (RTC-ENC-03)

| Property | What it protects | Who can still see content | R1 status |
|---|---|---|---|
| **Transport encryption** — HTTPS (TLS) for pages/APIs; WSS for signaling; DTLS-SRTP for media; TLS for TURN | Data on the network against outsiders | Every server that terminates the connection: ANIS app, signaling server, **SFU/media server** | Mandatory (RTC-ENC-01, ENC-02) |
| **Encryption at rest** | Stored data (DB, logs, backups, future recordings) | Anyone holding the storage keys (operator, provider) | DB/backups: per hosting [UNKNOWN]; recordings: FUT (RTC-ENC-07) |
| **End-to-end encryption (E2EE)** — SFrame / Encoded Transform with keys only at endpoints | Media content against the media server and provider | Only the endpoints; metadata stays visible (RFC 9605: key ID and counter in clear) | Deferred (RTC-DEC-12; ENC-04, ENC-05) |

**Rule [FACT, RTC-ENC-02/03]:** HTTPS or DTLS-SRTP must never be described as end-to-end encryption. With an SFU, the server decrypts SRTP. User-facing text must say "encrypted in transit" only [PROPOSAL: exact Arabic wording reviewed under ENC-03].

**E2EE limits [FACT/technical]:** depends on browser support for Encoded Transform (W3C Working Draft, 25 June 2026) or legacy insertable streams; key management is out of SFrame's scope; adds CPU cost on low-end phones; prevents server-side recording, transcription and server-side quality features; does not hide metadata (RTC-ENC-12).

### 6.2 Controls

| Area | Control | Baseline mapping | Status |
|---|---|---|---|
| HTTPS | HTTPS only, HSTS, secure cookies on all RTC pages and APIs | RTC-ENC-01 | Baseline |
| Media transport | DTLS-SRTP mandatory; no plain RTP; no NULL ciphers (RFC 8827 §6.5) | RTC-ENC-02 | Baseline; verify per provider |
| Secure TURN | TURN over TLS on port 443 available for restrictive networks; short-lived TURN credentials (time-limited HMAC style) issued server-side; no static TURN passwords in the browser | RTC-ENC-02, SEC-02 | [PROPOSAL] P-SEC-03 |
| Token issuance | Server-side only, after RTC-BR-01 checks; room-, identity- and generation-scoped; least privilege (audio-only cannot publish video); expiry bounded by session end | RTC-SEC-01, SEC-02, SEC-14, SEC-15 | Baseline |
| Token expiry | Short TTL for the join token (proposal: minutes, not hours); renewal re-checks policy | RTC-SEC-03 | [PROPOSAL] P-SEC-02 |
| Replay and credential sharing | One-time or identity-bound tokens; duplicate identity replaces/refuses; shared token refused and audited | RTC-CMP-13, CMP-14, FR-20 | Baseline; OQ-RTC-04 open |
| Room- and participant-scoped grants | Grants cannot list rooms, admin rooms, record, or join other rooms | RTC-SEC-02 | Baseline |
| Max participants | Provider-side cap of 2 or grant-level enforcement | RTC-CMP-01–03 | Baseline (TSC-08) |
| Revocation | Local revoke in booking transaction; generation increment; provider removal after commit | RTC-FR-11, SEC-05, SEC-15 | Baseline |
| Actual disconnection | **Token expiry ≠ disconnection.** Removal through provider server API, verified by state or event; unverified removal alerts and retries | RTC-SEC-04, FR-12, NFR-05 | Baseline (TSC-07) |
| Webhook authentication | Signature verification (HMAC or signed JWT), timestamp window, replay rejection, idempotency by event ID, out-of-order tolerance, stale-generation ignore | RTC-SEC-07, OUT-07, OUT-12 | Baseline (TSC-06) |
| Rate limiting | Per user, booking and IP on token, preflight and join; audited | RTC-SEC-12 | Baseline |
| Secrets and keys | Provider secrets server-side only; separate from `APP_KEY`; rotation; separate Demo/Live; never in logs | RTC-ENC-06, ENC-08, SEC-13 | Baseline (STUDY) |
| Audit logging | Identifiers only; no media, tokens, URLs, keys; tamper-evident storage proposed | RTC-SEC-11, ADM-11 | Baseline; P-SEC-09 |
| Metadata exposure | Documented per component (section 4.2); minimized; reviewed pre-launch | RTC-ENC-12, PRV-07 | Baseline |
| Admin access | No joining, no silent monitoring, no remote control of devices; diagnostics without media | RTC-ADM-01–03, ADM-12, ADM-13 | Baseline |
| Provider-console access | Provider dashboard accounts limited, MFA, named users; disable any "hidden participant" or console-join feature | RTC-ADM-02 (extension) | [PROPOSAL] P-SEC-08 |
| Demo/Live isolation | Separate projects, credentials, namespaces, webhook secrets; no Live credentials in Demo | RTC-SEC-13 | Baseline |
| Fail-closed | Unknown state refuses access | RTC-SEC-06, NFR-09 | Baseline |
| Client-side hardening | Content-Security-Policy restricting connect-src/media to the selected provider domains; Permissions-Policy for camera/microphone; no third-party scripts on RTC pages | RTC-NFR-04 (vanilla JS) | [PROPOSAL] P-SEC-10 |
| IP exposure | Force relay or SFU topology so participants do not learn each other's IP; filter host candidates where feasible | — | [PROPOSAL] P-PRV-05 |

---

## 7. Proposed security and privacy requirements (proposed, not adopted)

These proposals refine or add to the baseline. They are **not** RTC requirements until the owner adopts them through the normal revision process.

| ID | Proposal | Maps to existing | Type | Approval needed |
|---|---|---|---|---|
| P-PRV-01 | Complete a written data-protection impact assessment (Implementing Regulation Art. 25) for RTC before any pilot; share relevant parts with the processor (Art. 25(3)) | RTC-PRV-01, PRV-02, PRV-08 | R1 gate | LEGAL, ASSOC |
| P-PRV-02 | Record the legal basis for RTC processing; if consent and sensitive data, capture **explicit**, documented consent (time, method) separate from booking consent | RTC-PRV-08; REG-05 | R1 | LEGAL |
| P-PRV-03 | Clarify RTC-PRV-01: the provider receives opaque IDs **plus** IP address, device/network metadata and media; minimization applies to every optional field (no names, phone, hospital, service name or Arabic display names sent to the provider) | RTC-PRV-01 | Wording refinement | OWN |
| P-PRV-04 | Define retention for RTC metadata, telemetry, webhook payloads and provider logs (both ANIS-side and provider-side); destroy including backups (Art. 8) | RTC-PRV-07; SCOPE-PND-18 | R1 | ASSOC, LEGAL |
| P-PRV-05 | Topology must not disclose one participant's IP address to the other (SFU or forced relay) | RTC-ENC-12 | R1 | OWN (RTC-03) |
| P-PRV-06 | Update the record of processing activities (Art. 33) for RTC | — | R1 | ASSOC |
| P-PRV-07 | Determine registration in the National Register of Controllers and DPO appointment, including under the draft amendments | — | Pre-pilot | LEGAL, ASSOC |
| P-PRV-08 | Minor-beneficiary policy for RTC (eligibility, guardian consent, presence) | RTC-CMP-05, CMP-10; AQ-RTC-08 | Pre-pilot | ASSOC, LEGAL |
| P-PRV-09 | Data-subject rights procedure covering provider-held RTC data (access, copy, destruction within 30 days, Art. 3) | — | R1 | ASSOC |
| P-PRV-10 | Device-side hygiene: no RTC media or tokens in local storage beyond device preferences (RTC-FR-04); token cleared on leave | RTC-FR-04, ENC-08 | R1 | OWN |
| P-SEC-01 | Processor agreement meeting Implementing Regulation Art. 17 before any data is sent to a provider (including a PoC with real personal data) | RTC-OPS-01 (timing) | Gate | ASSOC, LEGAL |
| P-SEC-02 | Join-token TTL short (minutes) and bounded by `ends_at`; renewal revalidates | RTC-SEC-02, SEC-03 | R1 | OWN |
| P-SEC-03 | TURN over TLS/443 available; time-limited TURN credentials; TURN restricted from relaying to private/internal addresses (self-hosted) | RTC-ENC-02 | R1 | OWN |
| P-SEC-04 | PoC and testing use synthetic data only until the DPA and DPIA exist | RTC-OPS-01 | Gate | OWN |
| P-SEC-05 | Verified-removal evidence recorded in audit (verified/unverified) and alerting thresholds approved with OQ-RTC-01 | RTC-FR-12, NFR-05, SEC-11 | R1 | OWN |
| P-SEC-06 | Webhook endpoint: HTTPS only, signature + timestamp (window to be set), secret per kind (Demo/Live), reject unsigned, constant-time comparison | RTC-SEC-07, SEC-13 | R1 | OWN |
| P-SEC-07 | Secret rotation procedure and incident rotation (provider key, webhook secret, TURN secret) documented in the runbook | RTC-ENC-06, OPS-09 | R1 | OWN |
| P-SEC-08 | Provider-console governance: named accounts, MFA, least privilege, console audit log reviewed; no console feature that joins or observes rooms | RTC-ADM-02, ADM-12 | R1 | ASSOC (AQ-RTC-07) |
| P-SEC-09 | Audit records append-only for application roles; access to audit restricted and itself audited | RTC-SEC-11, ADM-11 | R1 | OWN |
| P-SEC-10 | RTC pages: strict CSP, Permissions-Policy, no third-party analytics or tag scripts | RTC-NFR-04 | R1 | OWN |
| P-SEC-11 | Pre-launch security review includes TURN/SFU configuration, token scopes, webhook handling and Demo/Live separation tests | RTC-ENC-12 (SR) | R1 | OWN |
| P-SEC-12 | Provider SDK supply chain: pin versions, subresource integrity or self-hosted bundle via Vite, review changelog before upgrade | RTC-NFR-04 | R1 | OWN |
| P-SEC-13 | No media-derived processing in R1 (no transcription, AI noise analysis in the cloud, emotion detection) unless separately approved | RTC-DEC-03 spirit | R1 | ASSOC |
| P-SEC-14 | Breach runbook: detect, assess, notify the competent authority within 72 hours (plan for the stricter draft: regardless of harm), notify data subjects where required; processor must notify the association without undue delay with a fixed maximum | RTC-OPS-09; REG-14, REG-30 | Pre-pilot | ASSOC, LEGAL |
| P-SEC-15 | Transfer risk assessment (Transfer Regulation Art. 7) and safeguard (Art. 4(1)) completed before any data path leaves KSA | RTC-PRV-02 | Gate (if applicable) | LEGAL |

---

## 8. Privacy risk register

Scales: Likelihood L/M/H; Impact L/M/H/VH (VH = sensitive-data exposure of palliative-care patients). Ratings are study estimates [ASSUMPTION] before RTC-03 measurements.

| # | Risk | Affected data | L | I | Mitigation | Residual | Verification | Responsible | Approval dependency |
|---|---|---|---|---|---|---|---|---|---|
| PR-01 | Unauthorized participation (wrong person joins; stale link; reassigned provider) | D-04 | M | VH | Server-side join policy, generation, 2-participant cap provider-side, revocation + verified removal (RTC-BR-01, SEC-15, CMP-03, FR-12) | L | AT; PoC; SR | OWN / developer | AQ-RTC-01 |
| PR-02 | Interception on the network | D-04, D-06 | L | VH | HTTPS, WSS, DTLS-SRTP, TURN/TLS (ENC-01, ENC-02) | L | PE; packet capture in PoC | OWN | — |
| PR-03 | Media accessed at the SFU/provider (insider, compromise, lawful access abroad) | D-04 | L–M | VH | DPA, SP control, residency choice, no egress; E2EE evaluation (ENC-04) | M without E2EE; L with E2EE | PE; contract review | OWN / ASSOC | LQ-RTC-06, LQ-RTC-01 |
| PR-04 | Credential or token sharing | D-04 | M | H | Identity-bound tokens, short TTL, duplicate refusal, audit (CMP-13, CMP-14) | L | AT | OWN | OQ-RTC-04 |
| PR-05 | Administrator misuse (silent joining, viewing metadata without need) | D-04, D-05 | L | VH | ADM-01–03, ADM-12, OUT-10 authorization, audit, P-SEC-08 | L | AT; audit review | ASSOC | AQ-RTC-07, AQ-RTC-09 |
| PR-06 | Metadata exposure (who met whom, when, how long; IPs) | D-05, D-06, D-07, D-11 | M | H | Minimization (P-PRV-03), retention limits (P-PRV-04), no extra analytics, IP hiding (P-PRV-05) | M | DR; SR | OWN | LQ-RTC-05 |
| PR-07 | Provider outage during a session | Service availability | M | M | Manual fallback (FR-13), booking preserved, no automatic outcome (OUT-03) | L–M | MT; runbook drill | OWN | AQ-RTC-06 |
| PR-08 | Unlawful or undocumented cross-border transfer | All provider-held data | M–H (for B/C) | H | Residency evidence (section 5), transfer safeguard + risk assessment (P-SEC-15), SP list | L–M | LR | LEGAL / ASSOC | LQ-RTC-01; DEC-09 |
| PR-09 | Insecure TURN (open relay, static credentials, relay to internal network) | D-06, infrastructure | M (self-hosted) | H | Time-limited credentials, TLS, deny private ranges, patching (P-SEC-03) | L | SR; config scan | Operator | — |
| PR-10 | Webhook spoofing or replay (false "left"/"joined", forced removals) | D-05, outcome integrity | M | M–H | Signatures, timestamps, idempotency, generation checks (SEC-07); advisory-only status (OUT-02) | L | AT | OWN | — |
| PR-11 | Demo/Live misconfiguration (real data in Demo, Demo credentials reaching Live rooms) | All | M | H | SEC-13 separation, kind checks, separate secrets, deployment checklist | L | AT; DR | OWN | — |
| PR-12 | Minor beneficiaries without guardian arrangement | D-01, D-04 | [UNKNOWN] | H | Association policy, guardian consent (Art. 13), age-based eligibility (P-PRV-08) | Depends on policy | AR; LR | ASSOC | New AQ (section 12) |
| PR-13 | Others physically present on either side (family, hospital staff) | D-04 | H | M–H | Pre-join notice, provider checks at start, CMP-10 policy, mute/camera control | M (cannot be enforced technically) | MT; notice review | ASSOC | AQ-RTC-08, LQ-RTC-04 |
| PR-14 | Covert recording by a participant (screen/phone recording) | D-04 | M | H | Notice and terms; cannot be technically prevented in browsers | M | Notice review | ASSOC | LQ-RTC-04 |
| PR-15 | Breach not notified in time | All | L | H | Breach runbook (P-SEC-14), processor notice clause | L | Drill | ASSOC | LEGAL |
| PR-16 | Secrets leaked in logs or front-end | D-08, D-15 | M | H | ENC-08, server-only issuance, log scrubbing, rotation (P-SEC-07) | L | AT; SR | OWN | — |
| PR-17 | Provider-side retention longer than ANIS policy | D-05, D-06, D-10, D-11 | H | M | TSC-05, contract limits, deletion on termination (TSC-13) | M | PE; contract | ASSOC | AQ-RTC-12 (by analogy), SCOPE-PND-18 |
| PR-18 | Misleading encryption claims to users | Trust, compliance | M | M | ENC-03 wording review | L | MT (UI text) | OWN | — |
| PR-19 | Inference of health status from booking + session metadata at the provider | D-03, D-05 | L | H | Do not send service names or booking text to the provider (P-PRV-03) | L | DR | OWN | LQ-RTC-05 |
| PR-20 | Shared or hospital devices left logged in | D-01, D-08 | M | M | Short sessions, token cleared on leave (P-PRV-10), logout guidance | L–M | MT | OWN | — |

---

## 9. Proposed privacy-notice changes (content points, not legal wording)

Required before any pilot (RTC-PRV-08; LQ-RTC-04). Wording by counsel and the association; Arabic official text.

- That selected bookings may use an in-site audio or video session as an alternative to the external meeting link; that the beneficiary chooses audio or video and may keep the camera off.
- Who the controller is and how to contact it (and the DPO if one is appointed) (Implementing Regulation Art. 4(1)).
- What data the RTC session processes: audio, optional video, connection times and duration, technical device and network data, IP address; that content is **not recorded** in the first release.
- That sessions are **encrypted in transit**; no claim of end-to-end encryption unless and until adopted and verified (RTC-ENC-03).
- That a named category of technical service provider (processor) carries the media, the countries or regions where processing may occur, and the safeguards in place — after DEC-09 is decided.
- The legal basis and, if consent is used, how to give and withdraw it.
- That connection information is advisory and does not by itself decide attendance or session outcome (RTC-OUT-02, OUT-03).
- That administrators cannot join or listen to sessions, and may remove an unauthorized participant without joining (RTC-ADM-03, BR-09).
- Retention periods (or how they are set) for connection metadata and audit records.
- Physical-presence notice: ask participants to join from a private place and inform the other side if anyone else is present; recording by participants is not permitted (subject to association policy; RTC-CMP-10).
- What happens on technical failure: manual switch to the external link; reschedule with consent.
- Data-subject rights and how to exercise them; response times.
- For minors or persons lacking capacity: guardian role (if the association serves them remotely).
- For providers (counsellors): a separate staff notice covering their own connection data and audit records.

---

## 10. Future recording considerations (outside R1)

Recording is **not** part of R1 (RTC-DEC-03). These points inform AQ-RTC-11, AQ-RTC-12, LQ-RTC-02 and LQ-RTC-03 only.

| Topic | Consideration | Baseline link |
|---|---|---|
| Independent consent | Explicit, session-specific consent of both parties; likely explicit consent for sensitive data (REG-05) | RTC-PRV-04; DEC-04 |
| Refusal | Refusal never blocks the session | RTC-PRV-04 |
| Withdrawal | Either party may withdraw at any time; processing stops without unjustified delay (Art. 12); fate of earlier segments needs legal policy | RTC-PRV-04; LQ-RTC-02 |
| Verified termination | Recording stop confirmed by provider state/event, as for participant removal | RTC-PRV-04; FR-12 pattern |
| Indicators | Persistent, unmistakable on-screen recording indicator for both sides; audible announcement option | RTC-PRV-04 |
| Access authorization | Provider own sessions; admin with permission and reason; no automatic access | RTC-PRV-05; ADM-12 |
| Encryption at rest | Mandatory; keys separate from `APP_KEY` and from RTC API keys | RTC-ENC-07, ENC-06 |
| Key management | Who holds keys (association vs provider); rotation; crypto-shredding as deletion aid | RTC-ENC-06 |
| Retention and deletion | Short uniform period; **no value selected; 30 days remains a study scenario only**; automated deletion with retry and alerts | RTC-PRV-06; DEC-06; AQ-RTC-12 |
| Backup expiry | Backups expire within the retention logic; restoration must not resurrect deleted recordings | RTC-PRV-06; LQ-RTC-03 |
| Legal requests | Procedure for lawful requests and preservation holds; provider transparency on government requests (TSC-20) | — (gap) |
| Data-subject rights | Access/copy requests may cover recordings; beneficiary "no direct access by default" must be reconciled with legal rights (Art. 5, 6) | RTC-PRV-05 |
| Transfers | Recordings stored abroad would be a sensitive-data transfer (REG-23, REG-24) | RTC-PRV-02 |
| E2EE incompatibility | Server-side recording requires clear media at the server; recording and E2EE cannot coexist unless recording is done by an endpoint holding keys | RTC-ENC-11 |
| DPIA | Recording would require updating the DPIA (Art. 25) | P-PRV-01 |

---

## 11. Mapping to LQ-RTC-01 to 06 (all remain Pending)

| LQ | Study findings | Remains for counsel |
|---|---|---|
| LQ-RTC-01 Data residency | PDPL in force has no general localization (secondary sources); transfers allowed under the Transfer Regulation with safeguards; sensitive data excluded from key exemptions; prior risk assessment likely; draft Art. 23 would add in-Kingdom storage; residency must be evidenced per data path (section 5) | Whether RTC media/metadata abroad is permissible; which safeguard; whether remote support access is a transfer; impact of draft amendments if adopted |
| LQ-RTC-02 Recording basis and consent | Explicit consent for sensitive data (Art. 11(2)); withdrawal rules (Art. 12); earlier processing unaffected by withdrawal | Basis for recording; treatment of segments before withdrawal; whether recording is proportionate at all |
| LQ-RTC-03 Retention, backups, restoration | Minimum retention (Art. 19(2)); destruction including backups (Art. 8(2)); notice of periods (Art. 4(1)) | Retention values; legal-hold rules; backup-restore procedure acceptability |
| LQ-RTC-04 Privacy notice | Minimum notice content (Art. 4(1)); SDAIA privacy-policy guideline exists (S6, not read in full); content points in section 9 | Final wording; physical-presence notice; whether notice is sufficient or consent required |
| LQ-RTC-05 Pseudonymous IDs and metadata | PDPL definitions; technical analysis: IDs are re-identifiable by ANIS; IPs and media processed regardless | Formal status; whether metadata is itself sensitive (health inference); **extend to: is session data sensitive overall?** |
| LQ-RTC-06 E2EE and metadata | Transport encryption ≠ E2EE (RFC 8827, RFC 9605); SFrame leaves key ID and counter visible; metadata remains | Whether E2EE is expected as an "appropriate measure" for sensitive data (Art. 23, Art. 26); any lawful-access constraints on E2EE |

---

## 12. Relevant association questions (all remain Pending)

| AQ | Why it matters for privacy/security | Proposed point to investigate (not an answer) |
|---|---|---|
| AQ-RTC-01 | Scope approval gates all processing | Approve together with the DPIA outcome |
| AQ-RTC-02 | Pilot model limits data volume | Small pilot reduces "large-scale" exposure |
| AQ-RTC-03 | Video adds face and surroundings | Audio-first reduces sensitivity in the first phase |
| AQ-RTC-05 | Gender rules may affect video sessions | No privacy rule found that mandates matching; association decides |
| AQ-RTC-06 | Fallback must not leak links (no URLs via WhatsApp) | Confirm runbook |
| AQ-RTC-07 | Admin and provider-console access | Include provider-console governance (P-SEC-08) |
| AQ-RTC-08 | Companions, guardians, physical presence | **Extend to minor beneficiaries** (guardian presence/consent; P-PRV-08) |
| AQ-RTC-09 | Admin connection summary shows metadata | Confirm who may see it and why (purpose limitation) |
| AQ-RTC-10 | Budget for DPA review, DPIA, legal opinion | Include compliance costs in TCO |
| AQ-RTC-11 / AQ-RTC-12 | Recording and retention | Keep out of R1 |
| New (proposed for the register, not created here) | (a) Is the association, or is any partner hospital, a licensed health provider, and are sessions part of a healthcare service? (b) Does the association already have a DPO, privacy policy, register entry or breach procedure? (c) Does the association serve minors? (d) Which lawful basis does the association use for beneficiary data? (e) Any NCNP or donor obligations on data handling? | To be added to register 07 by the owner if accepted |

---

## 13. Mandatory technology-selection constraints for RTC-03

**Gate** = a candidate that fails is excluded (or must present an approved compensating measure). **Preference** = scored, not excluding. Applies to managed, self-hosted and hybrid models; for self-hosted, "provider" means the hosting/infrastructure operator and the ANIS operations owner.

| ID | Constraint | Type | Basis |
|---|---|---|---|
| TSC-01 | A data-processing agreement is available covering the Implementing Regulation Art. 17 minimum content (purpose, categories, duration, instructions, breach notice, sub-processor approval, cross-border exposure, audit/verification) | **Gate** | REG-12 |
| TSC-02 | Published sub-processor list with advance notice of changes and a right to object | **Gate** | REG-12; Art. 17(5) |
| TSC-03 | Documented processing location for each data path: media, signaling, TURN, metadata, logs, analytics, backups, support access | **Gate** | Section 5; RTC-PRV-02 |
| TSC-04 | Ability to pin media, TURN and signaling to a chosen region (including KSA if available) and to prevent failover outside it | **Gate** (keeps DEC-09 options open) | DEC-09; REG-28 |
| TSC-05 | Documented retention of metadata, logs and analytics; configurable or contractually bounded; deletion of backups | **Gate** | REG-10, REG-11; RTC-PRV-07 |
| TSC-06 | Webhook signing (HMAC or signed token) with timestamp, and unique event IDs | **Gate** | RTC-SEC-07 |
| TSC-07 | Server-side API to remove a participant and to close a room, with verifiable resulting state or event | **Gate** | RTC-FR-12, SEC-04 |
| TSC-08 | Max-participants enforcement provider-side (room limit) or by non-forgeable grants | **Gate** | RTC-CMP-03 |
| TSC-09 | No forced recording, egress, transcription or media persistence; can be disabled at project level | **Gate** | RTC-DEC-03; P-SEC-13 |
| TSC-10 | Transport encryption mandatory (DTLS-SRTP, no plain RTP), TLS for signaling, TURN over TLS/443 available | **Gate** | RTC-ENC-02 |
| TSC-11 | Server-issued, short-lived, room- and identity-scoped tokens with per-track publish permissions (audio-only enforceable) | **Gate** | RTC-SEC-02, SEC-14 |
| TSC-12 | E2EE option (SFrame / Encoded Transform) or a documented roadmap | Preference | RTC-ENC-04; DEC-12 deferred |
| TSC-13 | Ability to export and delete customer data on request and at contract end, with confirmation | **Gate** | REG-09, REG-10 |
| TSC-14 | Contractual breach-notification commitment with a fixed maximum delay compatible with the association's 72-hour obligation | **Gate** | REG-14, REG-30 |
| TSC-15 | Independent security evidence (SOC 2 Type II or ISO/IEC 27001 certificate, current) for the service or, for self-hosting, the infrastructure host | Preference (strong); absence requires compensating evidence approved by OWN | REG-13 |
| TSC-16 | Separate projects/credentials/webhook secrets for Demo and Live | **Gate** | RTC-SEC-13 |
| TSC-17 | No hidden or silent participant capability, or it can be disabled; provider staff access to live rooms technically restricted and logged | **Gate** | RTC-ADM-02, ADM-12 |
| TSC-18 | Client SDK usable without third-party analytics/telemetry or with it disabled; no tracking cookies | Preference | P-SEC-10; PRV-07 |
| TSC-19 | Works with Blade + vanilla JS (no required Livewire/Alpine/Vue/React); SDK can be bundled via Vite | **Gate** (carried from RTC-NFR-04) | ANIS-DEV-DEC-010 |
| TSC-20 | Transparency on government/legal requests and commitment to notify the customer where lawful | Preference | Section 10 |
| TSC-21 | API key management: multiple keys and rotation without downtime. **Key scoping is a preference**, not part of the gate (LiveKit API keys are full-privilege; §20.6) | **Gate** (scoping: preference) | RTC-ENC-06, ENC-08 |
| TSC-22 | Console/admin audit logs available to the customer | Preference | P-SEC-08 |
| TSC-23 | Topology that does not expose a participant's IP to the other participant (SFU or forced relay). The IP stays visible to the SFU and TURN operator; a pass needs practical verification of candidate exchange | **Gate** | P-PRV-05 |
| TSC-24 | Where any data path is outside KSA: support for a Transfer Regulation safeguard (standard contractual clauses or equivalent) and information needed for the transfer risk assessment | **Conditional gate** (applies only where a data path, including support access, leaves the Kingdom) | REG-22, REG-24 |

**Counts (reconciled with ANIS-RTC-002 §14.3).** 24 constraints: **18 mandatory gates** (TSC-01 to 11, 13, 14, 16, 17, 19, 21, 23), **1 conditional gate** (TSC-24) and **5 preferences** (TSC-12, 15, 18, 20, 22). TSC-19 is carried from RTC-NFR-04 (architecture, not privacy). Verification route: 7 need contractual verification (TSC-01, 02, 13, 14, 15, 20, 24), 13 need PoC verification (TSC-06 to 12, 16 to 19, 21, 23), 4 need production verification (TSC-03, 04, 05, 22). A constraint is not passed because a feature is documented, a region is in Saudi Arabia, the system is self-hosted or a mitigation is proposed.

---

## 14. Items requiring qualified legal review

| # | Item | Related |
|---|---|---|
| L-01 | Is RTC session data (content, metadata, the fact of a session) sensitive data (health and/or religious belief) under PDPL Art. 1(11), 1(13)? | LQ-RTC-05 (extended) |
| L-02 | Lawful basis for RTC processing; is explicit consent required (Art. 11(2)(a))? | P-PRV-02 |
| L-03 | Is a DPIA mandatory (Art. 25), and its required content | P-PRV-01 |
| L-04 | DPO obligation (Art. 32(1)(c)) and registration in the National Register of Controllers (current rules and draft Art. 34) | P-PRV-07 |
| L-05 | Permissibility of media, TURN, signaling, logs and backups outside KSA; safeguard choice; transfer risk assessment; whether remote support access is a transfer | LQ-RTC-01; DEC-09 |
| L-06 | Effect of the draft Implementing Regulation amendments (localization, breach notice regardless of harm) if adopted | REG-27–30 |
| L-07 | Applicability of NCNICC-1:2025 to a non-profit association and its tier; ECC as reference | REG-32a |
| L-08 | Whether sessions fall within MoH telemedicine/telehealth regulation or health-sector data rules (with association facts) | REG-34, REG-35 |
| L-09 | Minor beneficiaries: guardian consent and presence | REG-07; P-PRV-08 |
| L-10 | Processor agreement review against Art. 17; liability and sub-processor terms | TSC-01 |
| L-11 | Privacy notice wording; physical-presence and participant-recording prohibition | LQ-RTC-04 |
| L-12 | E2EE expectation and lawful-access considerations | LQ-RTC-06 |
| L-13 | Future recording basis, withdrawal and retention | LQ-RTC-02, LQ-RTC-03 |
| L-14 | Retention of RTC metadata and audit records (SCOPE-PND-18) | P-PRV-04 |

---

## 15. Sources

All accessed 2026-12-06.

| # | Title | Publisher | URL | Used for |
|---|---|---|---|---|
| S1 | Personal Data Protection Law (portal rendering) | SDAIA (Data Governance Platform) | https://dgp.sdaia.gov.sa/wps/portal/pdp/knowledgecenter/details/PDPL | Definitions, consent, processor, breach, transfer, DPO, penalties (articles read) |
| S2 | Implementing Regulation of the PDPL | SDAIA | https://dgp.sdaia.gov.sa/wps/portal/pdp/knowledgecenter/details/PDPL2 | Art. 3, 4, 8, 11–13, 16, 17, 19, 23–26, 32–34 (read) |
| S3 | Regulation on Personal Data Transfer outside the Kingdom | SDAIA | https://dgp.sdaia.gov.sa/wps/portal/pdp/knowledgecenter/details/RegulationonPersonalDataTransferOutsidetheKingdom | Art. 3–7 (read) |
| S4 | Knowledge Center (list of PDPL instruments and guidelines, incl. transfer risk-assessment guideline) | SDAIA | https://dgp.sdaia.gov.sa/wps/portal/pdp/knowledgecenter | Existence of guidelines (contents not read in full) |
| S5 | The SDAIA publishes draft amendments to the Implementing Regulations of the PDPL (8 Oct 2026) | Clyde & Co (secondary) | https://www.clydeco.com/en/insights/2026/10/sdaia-publishes-draft-amendments-to-the-pdpl | Draft amendments, consultation dates |
| S6 | Guideline for Elaborating and Developing a Privacy Policy (listed) | SDAIA | https://dgp.sdaia.gov.sa/wps/portal/pdp/knowledgecenter/details/ElaborationandDevelopingPrivacyPolicyGuideline | Referenced for notice work (not read) |
| S7 | Saudi Arabia's PDPL becomes enforceable (10 Sep 2024) | Clyde & Co (secondary) | https://www.clydeco.com/en/insights/2024/09/saudi-arabia-s-personal-data-protection-law-become | National Register rules, DPO rules (summary) |
| S8 | Saudi Arabia's Essential Cybersecurity Controls 2024 (ECC-2) (16 Jan 2025) | Clyde & Co (secondary) | https://www.clydeco.com/en/insights/2025/01/saudi-arabia-essential-cybersecurity-controls | ECC-2 scope, localization moved to NDMO |
| S9 | Web search summaries on ECC-2:2024 scope | Various (secondary) | https://www.bdemerson.com/article/nca-ecc | "Encouraged for others" wording (not verified in official text) |
| S10 | Essential Cybersecurity Controls ECC-2:2024 (EN PDF) | NCA | https://cdn.nca.gov.sa/api/files/public/upload/86e09090-44e4-481f-bc28-355673607654_ECC--2024-EN.pdf | Located; text could not be extracted |
| S11 | Cloud Cybersecurity Controls CCC-2:2024 (EN PDF) and search summaries | NCA / secondary | https://cdn.nca.gov.sa/api/files/public/upload/6d5408a3-d8e6-4e96-963b-2c7198e5b7c2_CCC-2-2024-EN-.pdf | CCC scope (secondary; PDF not read) |
| S12 | Kingdom of Saudi Arabia issues new Cybersecurity Controls for the Private Sector (27 Mar 2026) | CMS (secondary) | https://cms.law/en/int/legal-updates/kingdom-of-saudi-arabia-issues-new-cybersecurity-controls-for-the-private-sector | NCNICC-1:2025 scope and tiers |
| S13 | NCNICC (AR PDF) | NCA | https://cdn.nca.gov.sa/api/files/public/upload/721bed5c-5304-497c-a5ac-a92a049e6306_NCNICC-AR-.pdf | Located only; not read |
| S14 | Telemedicine regulation search summaries (Al Tamimi and others) | Secondary | https://www.tamimi.com/law-update-articles/the-regulation-and-licensing-of-telemedicine-in-saudi-arabia | Licensing context (page itself unreachable: redirect) |
| S15 | Legal Regulations for Telehealth Services (PDF) | Ministry of Health | https://www.moh.gov.sa/en/Ministry/Rules/Documents/Legal-Regulations-for-Telehealth-Services.pdf | Located; text not extractable |
| S16 | Health-data localization search summaries (Chambers 2025/2026, Two Birds 2025, Al Tamimi 2026) | Secondary | https://cm.twobirds.com/en/insights/2025/saudi-arabia-health-data-under-the-personal-data-protection-law | No health-specific hosting rule found |
| S17 | RFC 8827 WebRTC Security Architecture (Jan 2021) | IETF / RFC Editor | https://www.rfc-editor.org/rfc/rfc8827.html | DTLS-SRTP mandatory, no plain RTP (§6.5) |
| S18 | RFC 9605 Secure Frame (SFrame) (Aug 2024) | IETF / RFC Editor | https://www.rfc-editor.org/rfc/rfc9605.html | E2EE model, visible header metadata, key management out of scope |
| S19 | WebRTC Encoded Transform (Working Draft, 25 Jun 2026) | W3C | https://www.w3.org/TR/webrtc-encoded-transform/ | Browser E2EE API status |
| S20 | ANIS project baseline (RTC-001 0.2.1, Decision Matrix, Register 07, CR-004, project overview, booking validation code) | Project repository | Relative links in the header | Baseline facts |

**Unreachable or unreadable:** NCA website (connection refused); NCA and MoH PDFs (binary, text not extracted); Al Tamimi pages (redirect); Qanoniah (403); Akin Gump (403); Two Birds registration article (402); DLA Piper telehealth (redirect). NCNP: no relevant source found.

---

## 16. Observations on the baseline (no change made)

| # | Observation | Effect | Proposed handling |
|---|---|---|---|
| OB-01 | RTC-PRV-01 states that the provider receives "only an opaque participant ID and room ID"; technically the provider also processes IP addresses, device/network metadata and the media | Wording understates processing | P-PRV-03 at next revision |
| OB-02 | The baseline does not mention DPIA, breach notification, processor agreement, registration or DPO | Gaps, not contradictions | P-PRV-01, P-PRV-07, P-SEC-01, P-SEC-14 |
| OB-03 | Minor beneficiaries are possible (age 0–130) but not addressed in RTC requirements or AQ-RTC-08 | Gap | P-PRV-08; extend AQ-RTC-08 |
| OB-04 | The documented service (spiritual support for palliative-care patients; hospital field) makes sensitive data more likely than a generic "counselling" framing suggests | Raises the compliance bar | Section 3.2; L-01 |
| OB-05 | Draft localization (Art. 23) could constrain DEC-09 scenarios B and C if adopted | Risk to RTC-03 options | Keep DEC-09 deferred; TSC-04 |
| OB-06 | Existing WhatsApp Cloud API and optional Google Sheets sync already involve foreign processors; RTC transfer assessment should not be isolated | Scope note | Section 4.2 |

---

## 17. Proposed pre-pilot privacy and security checklist (proposed, not adopted)

None of these items is approved; each is a proposed gate before any RTC pilot with real beneficiaries. Owner adoption would occur through the normal revision of ANIS-RTC-001.

| # | Item | Owner of the item | Evidence | Depends on |
|---|---|---|---|---|
| C-01 | Legal opinion on sensitivity, lawful basis, DPO and registration | ASSOC (with LEGAL) | Written opinion | L-01 to L-04 |
| C-02 | DPIA completed and approved | ASSOC | DPIA document | P-PRV-01 |
| C-03 | Residency scenario decided (DEC-09) | LEGAL → ASSOC | Decision record | LQ-RTC-01; section 5 |
| C-04 | Transfer safeguard and risk assessment (only if any path leaves KSA) | ASSOC (with LEGAL) | Assessment per Transfer Regulation Art. 7 | P-SEC-15 |
| C-05 | Processor agreement signed; sub-processor list reviewed | ASSOC | Signed DPA | TSC-01, TSC-02 |
| C-06 | Privacy notice (beneficiary) and staff notice updated | ASSOC (with LEGAL) | Published notice | Section 9; LQ-RTC-04 |
| C-07 | Record of processing activities updated | ASSOC | ROPA entry | P-PRV-06 |
| C-08 | Breach runbook and contact chain (association, developer, provider) | ASSOC / OWN | Runbook; drill record | P-SEC-14; RTC-OPS-09 |
| C-09 | Retention values for RTC metadata, telemetry and audit approved | ASSOC | Policy | P-PRV-04; SCOPE-PND-18 |
| C-10 | Pre-launch security review passed (token scopes, TURN, webhooks, Demo/Live, CSP, removal verification) | OWN | Review report | P-SEC-11; RTC-ENC-12 |
| C-11 | Encryption claims in UI reviewed (no "end-to-end" unless adopted) | OWN | UI text review | RTC-ENC-03 |
| C-12 | Minor-beneficiary and physical-presence policies approved | ASSOC | Policy | AQ-RTC-08; P-PRV-08 |
| C-13 | Provider-console accounts configured (named, MFA, least privilege) and hidden-participant features disabled | OWN | Configuration record | P-SEC-08; TSC-17 |
| C-14 | Monitoring and alerting for unverified removals, webhook failures and outbox backlog active | OWN | Dashboard and alert test | RTC-OPS-08 |

## 18. Recommended next steps

| # | Step | Who | When |
|---|---|---|---|
| N-01 | Owner reviews this draft; accepts, amends or rejects proposals P-PRV-xx, P-SEC-xx and TSC-xx | OWN | Before RTC-03 scoring |
| N-02 | Feed TSC-01 to TSC-24 into the RTC-03 evaluation template (gates first) | OWN / RTC-03 | RTC-03 |
| N-03 | Prepare a short question pack for counsel from section 14 | OWN | After owner review |
| N-04 | Propose the new association questions in section 12 for register 07 | OWN | Next register revision |
| N-05 | Re-check the status of the draft Implementing Regulation amendments on the SDAIA portal and the Official Gazette | OWN / LEGAL | Before C-03 |
| N-06 | Retry the unreachable official sources (NCA ECC/CCC/NCNICC texts, MoH telehealth rules) and update section 2 | Study author | Next revision |
| N-07 | Keep RTC-DEC-09 deferred and all AQ/LQ items pending until the respective authorities answer | All | Ongoing |

## 19. Reconciliation with ANIS-RTC-002 (technology study, 2026-12-06)

Provider facts from ANIS-RTC-002 that affect this study (details and sources there, §5, §13–14):
- **Topology:** ANIS-RTC-002 recommends an SFU, not peer-to-peer. This satisfies TSC-23: participant IPs are not exposed to each other, though they are still visible to the SFU and TURN operator. It also allows provider-side participant limits and removal.
- **Hosting:** the current cPanel/WHM hosting cannot run the media plane. Any option adds a processor (a managed RTC provider or a cloud host), so the Art. 17 processor agreement and the sub-processor review apply in every scenario.
- **LiveKit Cloud:**
  - Media can be pinned to `saudiarabia` (Scale plan; one location, no redundancy) or `me` (Saudi Arabia and the UAE).
  - **Project data (analytics, logs) is stored in the US or EU only.** Scenario 1 (§5) is therefore not achievable with LiveKit Cloud unless that data is disabled and counsel accepts the remainder; scenario 2 or 3 transfer rules apply otherwise.
  - DPA and sub-processor list are published. Retention of logs and metadata is not stated (TSC-05 open).
  - Webhooks are signed JWT with a body hash. E2EE is available; signaling is not end-to-end encrypted.
  - A `hidden` participant grant exists and must never be issued (TSC-17; RTC-ADM-03).
- **LiveKit self-hosted in a Saudi cloud region:** can keep media, signaling, TURN, metadata, logs and backups in the Kingdom (scenario 1) under ANIS policy. Removing a participant does not invalidate their token, so short token lifetimes and room generations are required (RTC-SEC-15).
- **Daily:** no Middle East region (nearest Mumbai or Frankfurt) and sub-processor list not found (TSC-02 open). Metrics retained 1–3 days. HMAC-signed webhooks. E2EE position unknown.

**Consequences recorded here**
- The cross-border transfer analysis (§5, TSC-24) is triggered by LiveKit Cloud and Daily in every plan. Only the self-hosted Saudi option avoids it, and then only if remote support access also stays in the Kingdom.
- Sensitivity does not determine hosting. If counsel classifies the data as sensitive, a managed provider outside the Kingdom would need the transfer conditions of §20.4 to be met; the self-hosted Saudi option is kept as the **conservative planning scenario**, not as a legal conclusion (ANIS-RTC-002 §14.3).
- The existing foreign processors (WhatsApp Cloud API, optional Google Sheets sync) should be included in the same transfer assessment (§16).
- All LQ-RTC and AQ-RTC items remain Pending. RTC-DEC-09 remains deferred.

## 20. Owner-approved engineering findings RTC-ST-F01 to F10 (revision 0.2)

The owner accepted this study on 2026-12-06 subject to ten engineering findings. **Where an earlier section conflicts with this one, this section prevails.** Technical detail for F01 to F03, F05 to F07, F09 and F10 is in ANIS-RTC-002 §14.3 and §19; this section records the privacy and legal side.

### 20.1 RTC-ST-F01 to F03 — Revocation, duplicates and termination (security view)

- **Revocation (F01).** Section 6 and proposals P-SEC describe short-lived tokens and room generations. These limit exposure; they do **not** guarantee that a previously issued token cannot be used directly against the media server. Complete revocation is not claimed until demonstrated (ANIS-RTC-002 §19.1).
- **Duplicates (F02).** One active connection per identity is not replay prevention: a stolen token used by an attacker displaces the legitimate participant. Risk PR entries on credential sharing and unauthorized participation keep their residual risk until RTC-04 results are known (ANIS-RTC-002 §19.2).
- **Termination (F03).** Local booking state is not evidence that media has stopped. Media may continue past the end time if the scheduler, queue worker, application or media-server API is unavailable. This is a privacy risk as well as an engineering one (processing beyond the authorized session) and is unresolved (ANIS-RTC-002 §19.3).

### 20.4 RTC-ST-F04 — Sensitive data and residency

Seven questions that earlier sections partly merged. Each is answered separately; none determines another automatically.

| # | Question | What this study can say | Who decides |
|---|---|---|---|
| 1 | Is it personal data? | Yes for identities, booking data, IP addresses, device data, connection metadata and media. Pseudonymous identifiers remain personal data | Study finding; LEGAL to confirm (LQ-RTC-05) |
| 2 | Is it sensitive data? | Likely for session content (health, including psychological health; religious belief), given the palliative-care and spiritual-support context. Not established for every data category (for example connection metadata alone) | LEGAL |
| 3 | What is the lawful basis? | Not determined. Consent is one basis; the PDPL also provides other bases (Art. 6), and legitimate interest is excluded for sensitive data (Implementing Regulation Art. 16). **Consent is not assumed to be the only option** | LEGAL, ASSOC |
| 4 | Is explicit consent needed? | Where consent is the basis for sensitive data, it must be explicit (Implementing Regulation Art. 11(2)). Whether consent is the basis is question 3 | LEGAL |
| 5 | What do cross-border transfers require? | Adopted rules: transfers are permitted under conditions; for sensitive data the two exemptions are unavailable and a prior risk assessment is required. **Not a prohibition** | LEGAL |
| 6 | Is there a residency (in-Kingdom storage) obligation? | **No adopted general obligation was found.** A general in-Kingdom storage rule appears only in **draft** amendments (consultation 6 October – 5 November 2026; not adopted on 2026-12-06; secondary source) | LEGAL; RTC-DEC-09 deferred |
| 7 | Do sector-specific rules apply? | Health-sector and NCA rules are potentially applicable only; official texts were not readable | LEGAL, ASSOC |

Consequences:
- **Sensitive data does not automatically establish a mandatory Saudi-only hosting requirement.**
- Adopted regulations and draft amendments are kept apart throughout; a draft is not treated as an obligation.
- **Saudi-only hosting is retained as a conservative planning scenario**, not as an adopted legal conclusion. RTC-DEC-09 stays deferred.

### 20.5 RTC-ST-F05 — Hidden participants and administrative access

- The first release must not issue hidden-participant grants or allow silent administrative participation (RTC-ADM-02, ADM-03). The grant exists in LiveKit, so this is a control on token issuance, not a property of the product.
- Anyone holding the server API secret can mint any token, including a hidden one. Secret custody is therefore a privacy control (RTC-ENC-06, ENC-08).
- Provider dashboard access (managed) and infrastructure administrator access (self-hosted) are separate exposure paths. **It is not claimed that operators are technically unable to access media**: without end-to-end encryption (deferred, RTC-DEC-12) the media server handles decrypted media.
- Recording and egress stay excluded; the recording grant is never issued and no egress service is deployed.
- Auditability: join events and server logs allow detection of unexpected participants; detection is not prevention.
- Detail and test: ANIS-RTC-002 §19.5; RTC-04 POC-SEC-08.

### 20.6 RTC-ST-F06 — Gate counts and statuses

Section 13 is corrected: 18 mandatory gates, 1 conditional gate (TSC-24) and 5 preferences. TSC-21 gates on multiple keys and rotation; key scoping is a preference. TSC-23 needs practical verification. Candidate statuses use the vocabulary Documented / Proposed mitigation / Conditional / Unknown / Requires contractual verification / Requires PoC verification / Practically verified, and are listed in ANIS-RTC-002 §14.3. No constraint is practically verified by either study.

### 20.8 RTC-ST-F08 — Minor beneficiaries and persons lacking legal capacity

The gap is recorded here; nothing is decided and no workflow is designed.

| Topic | Position |
|---|---|
| Fact | Booking validation accepts ages 0–130, so a minor beneficiary is possible. The RTC baseline and AQ-RTC-08 do not address minors or persons lacking legal capacity |
| Eligibility for remote sessions | Unknown; association policy |
| Guardian consent | The Implementing Regulation provides for a legal guardian acting for a person lacking capacity (Art. 13). How this applies to remote sessions and to any consent used as lawful basis needs legal advice |
| Guardian authorization | Who may book or authorize a session for a minor, and how that is evidenced, is undefined |
| Age-related privacy requirements | Not established; needs legal advice |
| Two-participant policy | A guardian joining **remotely** would be a third remote participant and conflict with the R1 policy of exactly two (RTC-CMP-01). A guardian **physically present** with the beneficiary would fall under the physical-presence notice and policy (RTC-CMP-10), not the remote-participant limit |
| Constraints | **No age restriction is adopted** and no guardian workflow is implemented or proposed for R1 |
| Status | **Unresolved association and legal dependency.** Proposed as an extension of AQ-RTC-08 and as legal item L-09; the registers are not modified by this study |

### 20.9 RTC-ST-F09 — PoC versus compliance

A successful local proof of concept shows technical feasibility in a loopback environment with synthetic identities. It is **not** evidence of Saudi data residency, legal compliance, production security, or readiness for real beneficiaries, and it answers none of LQ-RTC-01 to 06 or AQ-RTC-01 to 12 (ANIS-RTC-002 §19.9). The PoC uses no real personal data.

### 20.10 RTC-ST-F10 — Cross-study consistency

- Residency: this study and ANIS-RTC-002 now state the same position (§20.4).
- Gates: identical counts and classifications in both studies (§20.6).
- E2EE: deferred. Without it, the media server and its operator can access media; with it, signaling and metadata remain visible and server-side recording is not possible.
- Future recording: outside R1; no retention period is selected; 30 days remains a study scenario.
- Sources: where official texts were unreachable (NCA, MoH, some SDAIA documents), the uncertainty is kept and the item stays "potentially applicable" or "needs legal advice".
- Baseline: observations on RTC-PRV-01 wording and the missing obligations (section 16) remain **proposals**; the accepted RTC-01 baseline and the sixteen owner decisions are not changed.

### 20.11 Dispositions

| Finding | Disposition in this study | Open part |
|---|---|---|
| RTC-ST-F01 | Corrected in documentation (§20.1) | Carried forward to RTC-04 |
| RTC-ST-F02 | Corrected in documentation (§20.1) | Carried forward to RTC-04; policy pending owner review |
| RTC-ST-F03 | Corrected in documentation (§20.1) | Carried forward to RTC-04; unresolved risk |
| RTC-ST-F04 | Corrected in documentation (§20.4; findings 3 and 5) | **Pending legal review** (LQ-RTC-01, LQ-RTC-05); RTC-DEC-09 deferred |
| RTC-ST-F05 | Corrected in documentation (§20.5) | Carried forward to RTC-04; pending contractual and production verification |
| RTC-ST-F06 | Corrected in documentation (§13, §20.6) | Pending contractual, PoC and production verification |
| RTC-ST-F07 | Not applicable to this study (ANIS-RTC-002 §19.7) | — |
| RTC-ST-F08 | Corrected in documentation (gap recorded, §20.8) | **Pending association approval and legal review** |
| RTC-ST-F09 | Corrected in documentation (§20.9) | Pending production verification |
| RTC-ST-F10 | Corrected in documentation (§20.10) | Unreachable official sources remain unread |

## 20A. Update of 2026-12-07 — residency requirement and managed-provider data flow

Recorded after the owner instruction «ANIS RTC — LiveKit OSS vs Cloud: Targeted Architecture Reassessment». Earlier sections are not rewritten; where they say RTC-DEC-09 "remains deferred", read them with this section.

**Residency.** Storage inside Saudi Arabia of beneficiary personal information, the ANIS production database, booking and beneficiary-related records, and database backups and beneficiary-related audit records is an **owner-confirmed requirement**, based on the association's position as communicated to the owner. It is not formal association approval and not a legal conclusion; this study's finding that no adopted general in-Kingdom storage obligation was found (§20.4) is unchanged. Cross-border **processing** of live media, signalling and TURN traffic, session metadata, IP addresses, pseudonymous identifiers, provider telemetry and logs, and subprocessor or support access stays **pending** (LQ-RTC-01, LQ-RTC-05, new LQ-RTC-07; new AQ-RTC-13). The storage requirement is not permission for cross-border processing.

**Managed provider (LiveKit Cloud), from its documentation of 2026-12-07; not tested.**

| Point | Finding |
|---|---|
| Media and signalling | Can be pinned to a `saudiarabia` region on the Scale plan; one location, no failover. Media is not retained |
| Project data | Stored in the United States or the European Union only; fixed at project creation |
| Telemetry | Up to 60 days, longer for billing, usage and security records; service logs and a truncated-IP event copy processed in the United States |
| Role | The provider is a **controller** for telemetry and account data, a processor for content |
| Transfer terms | DPA written for the EEA, the UK and Switzerland; no Saudi-specific transfer terms found |
| Subprocessors | Infrastructure subprocessors all listed as United States entities |
| What the provider would hold under a minimal-data design | Random room and participant identifiers, IP address, IP-derived location, device, operating system, browser, join and leave times, sources published. **Pseudonymous, not anonymous** (§3.4): timing and IP address can identify a beneficiary and reveal the relationship with the service |

**Minimal-data rules for any managed provider (proposed, not adopted):** no names, phone numbers, email addresses, medical information, session notes or booking details; random per-session identifiers not reused across sessions; mapping held only in the Saudi-hosted ANIS database; recording, transcription, agents and provider observability off.

**Effect on §5 scenarios.** Self-hosted LiveKit in a Saudi region meets the storage requirement under every reading. A managed provider meets it only if provider-held pseudonymous session records are not counted as beneficiary-related records (AQ-RTC-13) and cross-border processing is found lawful (LQ-RTC-07). Details and sources: [ANIS-RTC-002 Addendum A](../03-technology/ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md) §2, §3, §6.

## 21. Revision history

| Version | Date | Change |
|---|---|---|
| 0.1 | 2026-12-06 | First draft of the RTC-02 privacy, security and legal study; pending owner review |
| 0.1 (reconciled) | 2026-12-06 | §19 added: provider facts from ANIS-RTC-002 and their effect on residency and transfer analysis |
| 0.2 | 2026-12-06 | Owner findings RTC-ST-F01 to F10 applied: §20 added; executive findings 3, 5 and 13, TSC-21, TSC-23, TSC-24 and the gate counts corrected; §19 consequence on hosting corrected. Status: Owner Accepted — Study Basis with Open Dependencies |
| 0.2 + update | 2026-12-07 | §20A added: RTC-DEC-09 storage requirement (owner-confirmed) and managed-provider data flow from LiveKit documentation. Earlier sections unchanged; the update is pending owner review |
