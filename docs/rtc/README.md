# ANIS-RTC — Documentation Index

| Field | Value |
|---|---|
| Path | `docs/rtc/README.md` |
| Index type | Subordinate workstream index (DOC-POL-03). The central index remains [`DOCUMENT-REGISTER.md`](../00-governance/DOCUMENT-REGISTER.md) (DOC-POL-02) |
| Created | 2026-12-05 by ANIS-DOC-ORG-03 (documentation migration); updated 2026-12-05 by ANIS-DOC-ORG-03A (missing-source completion), ANIS-DOC-ORG-04 (central register integration), ANIS-DOC-ORG-05A (final documentation corrections, see §12) and ANIS-DOC-ORG-05B (Git isolation and staging review, see §13); updated 2026-12-06 by the RTC-01 v0.2.1 documentation revision (see §14) |
| Status | Index for RTC-01 revision 0.2.2 (2026-12-07: synchronized with RTC-DEC-07 revision of 2026-12-06; 0.2.1 is the **Owner Accepted — Study Baseline** of 2026-12-06); RTC-02 and RTC-03 studies at version 0.2, Owner Accepted — Study Basis with Open Dependencies; RTC-04 isolated proof of concept executed and security-remediated, result **PoC Verification Partial — Specific Limitations Remain** (2026-12-07), pending owner review. RTC documents are registered in DOCUMENT-REGISTER.md as DR-17 to DR-28. Registration is documentary only |

> **RTC is a proposed scope expansion. Documentation migration does not authorize implementation or change the current MVP scope.**
>
> The current approved MVP uses an external meeting link for remote sessions (LNK) and excludes an internal meeting system (Project Overview 12.1). Nothing in this folder changes that.

## 1. Project and RTC scope
- **ANIS-RTC** studies an optional integrated audio and video channel for one-to-one remote sessions inside ANIS, alongside the external meeting link.
- It is proposed through ANIS-CR-004, which is a draft not approved by the owner or the association.
- **Current status of RTC-01:** revision 0.2.1, **Owner Accepted — Study Baseline** (2026-12-06): the common baseline for RTC-02 and RTC-03. This is not implementation acceptance, association approval, legal approval or production readiness. The owner adopted the requirements wording of the RTC-DEV, ENC, ADM, CMP, OUT and OPS groups as a documentation baseline ([Owner Requirements Baseline v1.0](01-requirements/ANIS-RTC-Owner-Requirements-Baseline-v1.0.md)). **Not approved for implementation**; association, legal and financial approvals pending.
- **Not selected:** no provider, SDK, server, deployment model, residency location, retention duration or budget.
- **Not started:** RTC-02 to RTC-10.

## 2. Directory map
```text
docs/rtc/
├── README.md                          this index
├── DOCUMENTATION-GOVERNANCE.md        owner decisions DOC-DEC-001..003 and policies DOC-POL-01..15
├── MIGRATION-MANIFEST.md              file-by-file migration record with SHA-256
├── REGISTER-INTEGRATION-REPORT.md     ANIS-DOC-ORG-04 central register integration report
├── 00-assessment/
│   ├── RTC-00-ASSESSMENT.md
│   ├── RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md
│   └── RTC-00-CORRECTIONS-REPORT.md
├── 01-requirements/
    ├── ANIS-RTC-001.md
    ├── ANIS-CR-004-DRAFT.md
    ├── RTC-DECISION-MATRIX.md
    ├── ANIS-RTC-004-TRACEABILITY.md
    ├── ANIS-RTC-Owner-Requirements-Baseline-v1.0.md   generated owner baseline (v0.2.1), kept as history
    ├── ANIS-RTC-Owner-Requirements-Baseline-v1.1.md   generated owner baseline (v0.2.2): v1.0 plus the extension rules
    ├── reviews/v0.2.1/                review documents 06 to 09 of revision 0.2.1 (07 is the living approvals register)
    ├── reviews/v0.2.2/                review documents 06, 08, 09 of revision 0.2.2 (current)
    ├── reviews/v0.2.0/                review documents 06 to 09 of revision 0.2.0 (historical, unchanged)
    ├── data/                          structured source and generators
    └── archive/v0.1/                  revision 0.1, superseded, byte-identical
├── 02-privacy-security/
│   └── ANIS-RTC-003-Privacy-Security-Study.md        RTC-02 study, version 0.2
├── 03-technology/
│   └── ANIS-RTC-002-Technology-Infrastructure-Cost-Study.md   RTC-03 study, version 0.2
└── 04-proof-of-concept/               RTC-04 isolated PoC documents (PoC source and evidence are outside the repository)
    ├── RTC-04-POC-SETUP-GUIDE.md
    ├── RTC-04-TEST-MATRIX.md
    ├── RTC-04-TECHNICAL-REPORT.md
    ├── RTC-04-SESSION-EXTENSION-ADDENDUM.md
    └── RTC-04-SECURITY-REMEDIATION-REPORT.md
└── 05-integration/                    RTC-05 architecture and design (2026-12-10; documents only, no code)
    ├── RTC-INTEGRATION-READINESS-REVIEW.md   study that led to D-01 to D-14 (Arabic)
    ├── RTC-05-OWNER-DECISION-REGISTER.md     D-01 to D-14, N-01 to N-07 and C-01 with all conditions
    ├── ANIS-RTC-005.md                       architecture
    ├── ANIS-RTC-005-DATABASE.md              database design
    ├── ANIS-RTC-005-CONTRACTS.md             backend and frontend contracts
    ├── ANIS-RTC-005-THREAT-MODEL.md          security architecture and threat model
    ├── ANIS-RTC-005-FRONTEND.md              interface design (no implementation)
    ├── ANIS-RTC-005-INFRASTRUCTURE.md        server requirements for the association (Arabic)
    ├── ANIS-RTC-005-VERIFICATION.md          verification and acceptance plan
    ├── ANIS-RTC-005-SCOPE-TRACEABILITY.md    scope levels and traceability
    ├── RTC-05-IMPLEMENTATION-PLAN.md         revised estimates and critical path
    └── RTC-05-COMPLETION-REPORT.md           RTC-05 report to the owner (Arabic)
```
The Owner Requirements Baseline was created on 2026-12-06 directly in `01-requirements/`, as the owner instruction specified. The earlier expected folder `01-requirements/baselines/` was not created.

## 3. Document inventory (RTC-00 records and current RTC-01 revision 0.2.0)
| Document | Link | Version | Status (as stated in the document) | Generated? |
|---|---|---|---|---|
| RTC-00 Assessment Report | [00-assessment/RTC-00-ASSESSMENT.md](00-assessment/RTC-00-ASSESSMENT.md) | As delivered 2026-12-04 (no version number) | **Conditionally accepted by the owner in principle, with corrections** (see the next row). Not approved beyond that. Some findings were later corrected by the Corrections Report (e.g. RTC-F05: the SRS does mention remote sessions «في الزوم»). Sanitized copy: local paths only | No |
| RTC-00 Owner Conditional Acceptance (historical record) | [00-assessment/RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md](00-assessment/RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md) | Owner message, 2026-12-04 | Historical record of the owner's conditional acceptance of RTC-00 and authorization of RTC-01. Preserved text; only the chat transport wrapper was removed | No |
| RTC-00 Corrections Report | [00-assessment/RTC-00-CORRECTIONS-REPORT.md](00-assessment/RTC-00-CORRECTIONS-REPORT.md) | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | No |
| ANIS-RTC-001 Requirements | [01-requirements/ANIS-RTC-001.md](01-requirements/ANIS-RTC-001.md) | 0.2.2 | 0.2.1 was accepted as the study baseline; 0.2.2 adds the owner-approved extension rules (RTC-EXT-01 to 14) and the effective-session-end wording, and is not separately accepted. Wording owner-adopted for the six groups (78 rows), other rows draft; not approved for implementation | Yes (`gen.py`) |
| ANIS-RTC Owner Requirements Baseline v1.1 | [01-requirements/ANIS-RTC-Owner-Requirements-Baseline-v1.1.md](01-requirements/ANIS-RTC-Owner-Requirements-Baseline-v1.1.md) | 1.1 | The 78 owner-adopted rows unchanged, plus §3A: the 14 owner-approved extension rules; not implementation, association, legal or financial approval | Yes (`gen.py`) |
| ANIS-RTC Owner Requirements Baseline v1.0 | [01-requirements/ANIS-RTC-Owner-Requirements-Baseline-v1.0.md](01-requirements/ANIS-RTC-Owner-Requirements-Baseline-v1.0.md) | 1.0 | History: owner-adopted requirements wording (2026-12-06), generated from revision 0.2.1; unchanged | Yes (0.2.1 generator) |
| ANIS-CR-004 Change Request | [01-requirements/ANIS-CR-004-DRAFT.md](01-requirements/ANIS-CR-004-DRAFT.md) | 0.2.1 | Draft — Pending Owner Review & Association Approval | No |
| RTC Decision Matrix | [01-requirements/RTC-DECISION-MATRIX.md](01-requirements/RTC-DECISION-MATRIX.md) | 0.2.1 (updated 2026-12-07) | Decision statuses unchanged; §3 maps the extension rules to RTC-EXT-01 to 14 | No |
| Traceability Matrix | [01-requirements/ANIS-RTC-004-TRACEABILITY.md](01-requirements/ANIS-RTC-004-TRACEABILITY.md) | 0.2.2 | Every row "Not verified" | Yes (`gen.py`) |
| Findings Disposition Register | [06-Engineering-Findings-Disposition-Register.md](01-requirements/reviews/v0.2.2/06-Engineering-Findings-Disposition-Register.md) (0.2.1 kept in `reviews/v0.2.1/`) | 0.2.2 | 31 addressed in documentation; RTC-F05 visual verification completed — owner accepted | Yes (`gen06.py`) |
| Pending Approvals Register | [07-Pending-Association-and-Legal-Approvals-Register.md](01-requirements/reviews/v0.2.1/07-Pending-Association-and-Legal-Approvals-Register.md) | 0.2.1 | 12 AQ and 6 LQ pending; OQ-RTC-06 resolved; OQ-RTC-08 approved | No |
| Revision Change Log | [08-Revision-Change-Log.md](01-requirements/reviews/v0.2.2/08-Revision-Change-Log.md) | 0.2.2 | 0.2.1 → 0.2.2 (0.2.0 → 0.2.1 in `reviews/v0.2.1/`) | No |
| Revision Validation Report | [09-Revision-Validation-Report.md](01-requirements/reviews/v0.2.2/09-Revision-Validation-Report.md) | 0.2.2 | Self-check, not an independent review (0.2.1 report in `reviews/v0.2.1/`) | No |

**About the traceability ID:** `ANIS-RTC-004` (Traceability & Acceptance) was named by the owner in the RTC-00 conditional acceptance and is now registered as DR-20 (ANIS-DOC-ORG-04, §11). Registering the ID does not approve the document's content.

**Requirement counts in revision 0.2.2:** 149 active requirements = 78 owner-adopted wordings + 14 owner-approved extension rules (RTC-EXT-01 to 14) + 57 draft wordings; 21 acceptance criteria (RTC-AC-21 new); 11 retired IDs (none reused). Verified by regeneration (`reviews/v0.2.2/09`).

**Requirement counts in revision 0.2.1 (history):** 135 active requirements (131 in 0.2.0, plus RTC-CMP-13, CMP-14, OPS-13, OPS-14), 20 acceptance criteria, 11 retired IDs (none reused). 78 rows carry owner-adopted wording. Verified by regeneration (09). They are counts only, not implementation approval.

The 0.2.0 review documents remain in `reviews/v0.2.0/` (their package-name cross-references are resolved by §5). The 0.2.1 documents use repository names.

## 4. Historical revisions
| Revision | Location | Status |
|---|---|---|
| 0.1 | [01-requirements/archive/v0.1/](01-requirements/archive/v0.1/) (4 files, original names and bytes) | **Superseded by 0.2.0.** The archived files keep their original status lines, which were not edited |
| 0.2.0 | Git: development checkpoint `8d5bc7f`; review documents in [01-requirements/reviews/v0.2.0/](01-requirements/reviews/v0.2.0/) | **Superseded by 0.2.1** (2026-12-06); preserved unchanged |
| 0.2.1 | Git: commit `cc1508a`; review documents in [01-requirements/reviews/v0.2.1/](01-requirements/reviews/v0.2.1/) | Owner Accepted — Study Baseline (2026-12-06); superseded as the current text by 0.2.2 |
| 0.2.2 | §3 above | Current revision (2026-12-07); synchronization with RTC-DEC-07 revision of 2026-12-06 only; not separately accepted by the owner |

0.1 files:
- [01-RTC-00-Corrections-Report.md](01-requirements/archive/v0.1/01-RTC-00-Corrections-Report.md)
- [02-ANIS-RTC-001-Requirements-Draft.md](01-requirements/archive/v0.1/02-ANIS-RTC-001-Requirements-Draft.md)
- [03-ANIS-CR-004-Draft.md](01-requirements/archive/v0.1/03-ANIS-CR-004-Draft.md)
- [04-ANIS-RTC-Decision-Matrix-Draft.md](01-requirements/archive/v0.1/04-ANIS-RTC-Decision-Matrix-Draft.md)

## 5. Original package filename mapping
| Review package file (0.2.0) | Repository path (relative to `docs/rtc/`) |
|---|---|
| `01-RTC-00-Corrections-Report.md` | `00-assessment/RTC-00-CORRECTIONS-REPORT.md` |
| `02-ANIS-RTC-001-Requirements-Draft.md` | `01-requirements/ANIS-RTC-001.md` |
| `03-ANIS-CR-004-Draft.md` | `01-requirements/ANIS-CR-004-DRAFT.md` |
| `04-ANIS-RTC-Decision-Matrix-Draft.md` | `01-requirements/RTC-DECISION-MATRIX.md` |
| `05-Requirements-Traceability-Matrix.md` | `01-requirements/ANIS-RTC-004-TRACEABILITY.md` |
| `06-` to `09-…` | `01-requirements/reviews/v0.2.0/` (names unchanged) |

Cross-references inside the documents use the package names (e.g. "file 05", "Validation Report (09)"). Use this table to resolve them. The documents were not rewritten.

**Packages** (kept outside the repository; checksums in MIGRATION-MANIFEST §6):
- `ANIS-RTC-01-Review-Pack.zip` (0.1);
- `ANIS-RTC-01-Review-Pack-v0.2.0.zip` (0.2.0).

## 6. Stage map (RTC-00 to RTC-10)
Stage numbers and document numbers are separate sequences (finding RTC-F29). For example, RTC-02 produces ANIS-RTC-003.

| Stage | Purpose | Document | Folder | Status |
|---|---|---|---|---|
| RTC-00 | Existing system assessment | RTC-00 assessment report; RTC-00 Corrections Report | `00-assessment/` | Conditionally accepted by the owner (principle); corrections at 0.2.0 |
| RTC-01 | Requirements, change request, decisions | ANIS-RTC-001, ANIS-CR-004, decision matrix, ANIS-RTC-004, Owner Requirements Baseline v1.1 | `01-requirements/` | Revision 0.2.2 (2026-12-07). 0.2.1 is the Owner Accepted — Study Baseline (2026-12-06); 0.2.2 incorporates RTC-DEC-07 revision of 2026-12-06 (session extension: RTC-EXT-01 to 14, RTC-AC-21) and is not separately accepted. Not approved for implementation |
| RTC-02 | Privacy, security and legal requirements (incl. recording and retention) | [ANIS-RTC-003](02-privacy-security/ANIS-RTC-003-Privacy-Security-Study.md) | `02-privacy-security/` | Version 0.2 (2026-12-06), **Owner Accepted — Study Basis with Open Dependencies**; findings RTC-ST-F01 to F10 applied. Not legal approval. All AQ/LQ items pending. **Update 2026-12-07 (§20A):** RTC-DEC-09 partly decided (storage in Saudi Arabia, owner-confirmed); cross-border processing still deferred |
| RTC-03 | Architecture, technology and cost evaluation | [ANIS-RTC-002](03-technology/ANIS-RTC-002-Technology-Infrastructure-Cost-Study.md) | `03-technology/` | Version 0.2 (2026-12-06), **Owner Accepted — Study Basis with Open Dependencies**; findings RTC-ST-F01 to F10 applied. Conditional study recommendation only; no provider or hosting model selected. **Update 2026-12-07:** [Addendum A](03-technology/ANIS-RTC-002-ADDENDUM-A-LiveKit-Cloud-Reassessment.md) reassesses LiveKit Cloud against LiveKit OSS from official documentation (not tested); historical reference since the owner selected LiveKit OSS (self-hosted) as the primary development technology on 2026-12-07 (decision matrix §6) |
| RTC-04 | Isolated local proof of concept (LiveKit OSS, synthetic identities) | [Setup guide](04-proof-of-concept/RTC-04-POC-SETUP-GUIDE.md), [Test matrix](04-proof-of-concept/RTC-04-TEST-MATRIX.md), [Technical report](04-proof-of-concept/RTC-04-TECHNICAL-REPORT.md), [Session extension addendum](04-proof-of-concept/RTC-04-SESSION-EXTENSION-ADDENDUM.md), [Security remediation report](04-proof-of-concept/RTC-04-SECURITY-REMEDIATION-REPORT.md), [Security remediation design](04-proof-of-concept/RTC-04-SECURITY-REMEDIATION-DESIGN.md) (2026-12-07, pending owner approval, not implemented), [Admission feasibility spike report](04-proof-of-concept/RTC-04-ADMISSION-FEASIBILITY-SPIKE-REPORT.md), [Engineering acceptance report](04-proof-of-concept/RTC-04-ENGINEERING-ACCEPTANCE-REPORT.md) | `04-proof-of-concept/` | Version 0.3 (2026-12-07). **PoC Verification Partial — Specific Limitations Remain**, pending owner review; see the [security remediation report](04-proof-of-concept/RTC-04-SECURITY-REMEDIATION-REPORT.md). Recorded: «Session Extension — Core Manual Functional Acceptance: Owner Accepted» (not final PoC acceptance). After remediation: 103 automated tests: 92 PASS, 9 PARTIAL, 2 FAIL (before, 2026-12-06: 74 = 67 / 5 / 2). Two mandatory outcomes unmet: a replayed token can briefly displace a connected participant; no server-side deadline when every application process is down. Human audio, physical-device and real-network checks not run. Not production, not a pilot; PoC source and evidence are outside this repository. AQ-RTC-01 and AQ-RTC-10 remain open **Update 2026-12-07 (spike):** remediation design v0.2 conditionally approved by the owner; admission feasibility spike **PASS** (Caddy pre-admission check; copied token refused 40 of 40 with no displacement). No finding closed; full implementation not authorized **2026-12-07:** owner decisions RTC-DEC-17 to 22 recorded; RTC-04 not closed; no finding closed. Next: Linux operational verification (plan only, RTC-DEC-21). **Status (owner, 2026-12-07, RTC-DEC-25): Local PoC Implementation Completed — Linux Operational Verification Pending.** 140 tests = 126 PASS, 12 PARTIAL, 2 FAIL. Not finally closed. |
| RTC-05 | Integration architecture and design (owner decisions D-01 to D-14, N-01 to N-07 and C-01, 2026-12-10) | [Decision register](05-integration/RTC-05-OWNER-DECISION-REGISTER.md), [Architecture](05-integration/ANIS-RTC-005.md), [Database](05-integration/ANIS-RTC-005-DATABASE.md), [Contracts](05-integration/ANIS-RTC-005-CONTRACTS.md), [Threat model](05-integration/ANIS-RTC-005-THREAT-MODEL.md), [Frontend](05-integration/ANIS-RTC-005-FRONTEND.md), [Infrastructure](05-integration/ANIS-RTC-005-INFRASTRUCTURE.md), [Verification](05-integration/ANIS-RTC-005-VERIFICATION.md), [Scope and traceability](05-integration/ANIS-RTC-005-SCOPE-TRACEABILITY.md), [Implementation plan](05-integration/RTC-05-IMPLEMENTATION-PLAN.md), [Completion report](05-integration/RTC-05-COMPLETION-REPORT.md); earlier: [Readiness review](05-integration/RTC-INTEGRATION-READINESS-REVIEW.md) | `05-integration/` | Version 0.2.2 (2026-12-10; accepted content 0.2.1; infrastructure document 0.2.1, accepted content 0.2.0). **RTC-05 — Completed — Owner Accepted (Architecture & Design)** (2026-12-10). Verification conditions RTC05-V01 to V04 recorded for RTC-06 acceptance ([verification plan](05-integration/ANIS-RTC-005-VERIFICATION.md) §4A; not run). Estimate 33–48 person-days: non-binding planning reference. Documents only: no code, migration, dependency, deployment or commit. 22 owner decisions approved (D-01 to D-14, N-01 to N-07, C-01). RTC-DEC-01 revised by D-07 and refined by N-01, N-02 and N-04 (Decision Matrix §9; ANIS-RTC-001 Addendum B). Geographic scope clarified: operation Saudi Arabia ↔ Saudi Arabia, development team in Palestine. Conflict C-01 (setting storage) decided: a fourth, single-purpose table `rtc_settings`; `audit_logs` records changes but is not the source of state. No launch blocker closed; F-01 to F-03 open; REPLAY-02 and SPK-17 FAIL, SPK-15 PARTIAL. Registered in DOCUMENT-REGISTER as DR-29 (N-07, 2026-12-10). Not security, operational or production acceptance; RTC-06 not started; commit pending separate approval. Association and legal approvals pending |
| RTC-06 | Backend integration (branch `feature/rtc-integration`) | [Verification plan](05-integration/ANIS-RTC-005-VERIFICATION.md) §4C to §4F; [decision register](05-integration/RTC-05-OWNER-DECISION-REGISTER.md) §4B | code, `05-integration/` | **RTC-06 — Completed — Accepted with Documented Limitations** (owner, 2026-12-11). RTC05-V01 to V03 PASS. V04 closed under amendment V04-A1: C03 PARTIAL — Accepted Limitation (the rollback as a whole is not atomic), C07 to C09 N/A for this release. Full MariaDB run on the final tree: 2053 tests, 2041 passed, 12 skipped, 0 failed. IT-01 to IT-05 passed on real local LiveKit. Backend only: no operational, security or production acceptance, and `RTC_ENABLED` stays false. CT-01-C04 and media withheld before R4 stay open, mandatory for RTC-07 F1 acceptance. Other launch requirements are unchanged |
| RTC-07 to RTC-10 | Later stages (architecture, integration, UI, recording, operations, security acceptance), as proposed in ANIS-DOC-ORG-01 | — | created when authorized | Not started; not defined in detail **2026-12-07 (RTC-DEC-22):** first-release scope frozen; recording (RTC-08 as proposed) and the other deferred items move after the first release. RTC-05 and RTC-06 still need owner approval to start. **Final scope (RTC-DEC-22 final revision, RTC-DEC-23):** limited screen sharing by the provider is in the first release and belongs to RTC-07 (UI); launch blockers LB-01 to LB-07 belong to the Linux operational verification, LB-08 to RTC-06, LB-10 to the operations stage. Not started; each stage needs separate approval. |

## 7. Source data and generators
| Source | Produces |
|---|---|
| [`data/reqdata.py`](01-requirements/data/reqdata.py) + [`data/gen.py`](01-requirements/data/gen.py) | ANIS-RTC-001 (package file 02), ANIS-RTC-004 traceability (05), consistency statistics |
| `data/reqdata.py` + [`data/gen06.py`](01-requirements/data/gen06.py) | Findings register (06) |

- Generated documents are not edited by hand (DOC-POL-08).
- See [`data/README.md`](01-requirements/data/README.md) for how to regenerate.

## 8. Pending source documents (open findings)
| Document | Expected path | State |
|---|---|---|
| RTC-00 assessment report | `00-assessment/RTC-00-ASSESSMENT.md` | **Migrated by ANIS-DOC-ORG-03A** (path-sanitized copy; MIG-F01 closed) |
| ANIS-RTC Owner Requirements Baseline v1.0 | `01-requirements/ANIS-RTC-Owner-Requirements-Baseline-v1.0.md` | **Created 2026-12-06** from the owner-adopted v0.2.1 wording (generated; not a reconstruction of earlier wording). MIG-F02 closed |
| Wording of RTC-DEV, ENC, ADM, CMP, OUT, OPS | — | **Resolved 2026-12-06** by owner adoption of new wording (EG-01 to EG-06; MIG-F03 closed) |
| Visual verification of SRS pages 11–18 | — | **Completed — owner accepted** (RTC-F05; MIG-F04 closed) |

## 9. Pending approvals
- **Owner:**
  - final acceptance of ANIS-CR-004 (the requirements wording of the six groups is adopted; other rows stay draft);
  - independent review of revision 0.2.1 (not a blocker for RTC-02 and RTC-03);
  - open questions OQ-RTC-01 to 05 at their study stages; OQ-RTC-07 deferred (OQ-RTC-06 resolved, OQ-RTC-08 approved).
- **Association:**
  - CR-004 scope expansion;
  - AQ-RTC-01 to 13, including budget and the written scope of the data-storage requirement (AQ-RTC-13).
- **Legal:** LQ-RTC-01 to 07, including residency (RTC-DEC-09: storage in Saudi Arabia owner-confirmed on 2026-12-07; cross-border processing deferred, LQ-RTC-07).

Details: [07-Pending-Association-and-Legal-Approvals-Register.md](01-requirements/reviews/v0.2.1/07-Pending-Association-and-Legal-Approvals-Register.md). Pending external approvals do not block the RTC-02 and RTC-03 studies.

## 10. Related documents
- Central register: [DOCUMENT-REGISTER.md](../00-governance/DOCUMENT-REGISTER.md)
- Decision log: [DECISION-LOG.md](../00-governance/DECISION-LOG.md): §10.15 documentation decisions DOC-DEC; §10.16 RTC study-decision pointers RTC-DEC-01 to 16.
- Change requests: [CHANGE-REQUESTS.md](../00-governance/CHANGE-REQUESTS.md): ANIS-CR-004 registered as Proposed (§2 and §2.1).
- Governance: [DOCUMENTATION-GOVERNANCE.md](DOCUMENTATION-GOVERNANCE.md)
- Migration record: [MIGRATION-MANIFEST.md](MIGRATION-MANIFEST.md)
- Register integration: [REGISTER-INTEGRATION-REPORT.md](REGISTER-INTEGRATION-REPORT.md)

## 11. Central register integration (ANIS-DOC-ORG-04)
Authority: DOC-DEC-009. Registration is documentary only. **It does not authorize RTC implementation, approve ANIS-CR-004 or change the MVP scope.**

### 11.1 Confirmed identities and classification
| Register ID | Document ID | Artifact | Classification | Supporting artifacts (not separately registered) |
|---|---|---|---|---|
| DR-17 | — (no formal ID) | [RTC-00 Assessment](00-assessment/RTC-00-ASSESSMENT.md) | Primary document (study report) | [Owner conditional acceptance](00-assessment/RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md): historical evidence, kept separate (DOC-DEC-008) |
| DR-18 | — | [RTC-00 Corrections Report](00-assessment/RTC-00-CORRECTIONS-REPORT.md) | Supporting document (of DR-17) | [archive v0.1](01-requirements/archive/v0.1/01-RTC-00-Corrections-Report.md): archived revision |
| DR-19 | ANIS-RTC-001 | [Requirements](01-requirements/ANIS-RTC-001.md) | Primary document | [`data/reqdata.py`](01-requirements/data/reqdata.py): structured source; [`data/gen.py`](01-requirements/data/gen.py), [`data/gen06.py`](01-requirements/data/gen06.py): generator scripts; [archive v0.1](01-requirements/archive/v0.1/02-ANIS-RTC-001-Requirements-Draft.md): archived revision |
| DR-20 | ANIS-RTC-004 | [Traceability & Acceptance](01-requirements/ANIS-RTC-004-TRACEABILITY.md) | Supporting document with its own ID (of DR-19) | generated by `gen.py` |
| DR-21 | ANIS-CR-004 | [Change request draft](01-requirements/ANIS-CR-004-DRAFT.md) | Primary document (change request) | [archive v0.1](01-requirements/archive/v0.1/03-ANIS-CR-004-Draft.md) |
| DR-22 | — | [RTC Decision Matrix](01-requirements/RTC-DECISION-MATRIX.md) | Supporting document (of DR-19, DR-21) | [archive v0.1](01-requirements/archive/v0.1/04-ANIS-RTC-Decision-Matrix-Draft.md) |
| DR-23 | — | [Review artifacts 06–09](01-requirements/reviews/v0.2.0/) | Review artifacts (grouped) | 06 generated by `gen06.py` |
| DR-24 | — | [Governance](DOCUMENTATION-GOVERNANCE.md), [this index](README.md), [migration manifest](MIGRATION-MANIFEST.md), [integration report](REGISTER-INTEGRATION-REPORT.md) | Governance document; documentation index; migration records (grouped) | — |

**Assigned on 2026-12-06 (previously reserved):**
- ANIS-RTC-002: RTC-03 Technology, Infrastructure and Cost Study (DR-26).
- ANIS-RTC-003: RTC-02 Privacy, Security and Legal Study (DR-27).

**Added on 2026-12-06 (no formal document ID):** RTC-04 proof-of-concept documents, grouped as DR-28: setup guide, test matrix and evidence index, consolidated technical report, session extension addendum. **Added on 2026-12-07:** security remediation and final verification report (same group).

**RTC-DEC-07 revised on 2026-12-06:** controlled session extension is an owner-approved R1 policy (decision matrix §3, previous wording preserved there). Association operational approval is pending; booking-engine integration is not started.

**Pending source:** the Owner Requirements Baseline v1.0 is listed in register §3 as missing, not as an existing document.

### 11.2 Registration status
| Item | Result |
|---|---|
| ANIS-CR-004 | Registered in CHANGE-REQUESTS.md as **Proposed — Pending Owner Final Acceptance, Association Approval and Applicable Legal Review**. The draft was not changed |
| RTC study decisions | DECISION-LOG.md §10.16: pointer entries for RTC-DEC-01 to 16 with their source statuses (10 provisionally approved, 3 owner approved, 1 baseline approved with E2EE deferred, 1 partially deferred, 1 deferred) |
| Documentation decisions | DECISION-LOG.md §10.15: DOC-DEC-001 to 003 and 007 to 010. **DOC-DEC-004 to 006 have no source in the available history and are recorded as unverified** (status at ORG-04; corrected by ANIS-DOC-ORG-05A, see §12) |

### 11.3 Outstanding findings (after ANIS-DOC-ORG-04; historical, superseded by §12.3)
| ID | Status |
|---|---|
| MIG-F01 | Closed — RTC-00 assessment preserved |
| MIG-F02 | **Open** — Owner Requirements Baseline v1.0 missing |
| MIG-F03 | Open — candidate wording EG-01 to EG-06 |
| MIG-F04 | Partial — RTC-F05 SRS visual verification |
| MIG-F05 | Closed — ANIS-RTC-004 identity verified (owner-named in the RTC-00 conditional acceptance; no conflict) and registered as DR-20 |
| MIG-F06 | Closed — central register integration verified (REGISTER-INTEGRATION-REPORT §8) |
| MIG-F07 | Mitigated — README §5 mapping; internal textual references remain for a later revision |
| MIG-F08 | Open — enforced OS-level network isolation was not verified during regeneration |
| ORG-04-F01 | Open — meaning of DOC-DEC-004 to 006 not available in the evidence; awaiting owner source |


## 12. Final documentation corrections (ANIS-DOC-ORG-05A)
Authority: DOC-DEC-013, from the owner message «ANIS-DOC-ORG-05A — Final Documentation Corrections». Documentation scope only: **no RTC requirement, decision, change request or implementation is approved.**

### 12.1 Explicit owner approvals
| ID | Decision | Approval date |
|---|---|---|
| DOC-DEC-004 | Accept the ANIS-DOC-ORG-03 documentation migration results while carrying forward outstanding findings | 2026-12-05 |
| DOC-DEC-005 | Authorize narrowly scoped sanitization of sensitive local filesystem paths in the RTC-00 assessment and its preservation inside the project documentation | 2026-12-05 |
| DOC-DEC-006 | Approve ANIS-DOC-ORG-03A as the documentation completion stage preceding central register integration | 2026-12-05 |
| DOC-DEC-011 | Accept the ANIS-DOC-ORG-04 integration results, with final closure pending correction of the documentation decision records | 2026-12-05 |
| DOC-DEC-012 | Subdivide ANIS-DOC-ORG-05 into ORG-05A (Final Documentation Corrections), ORG-05B (Git Isolation & Staging Review) and ORG-05C (Commit & Push, subject to separate authorization gates) | 2026-12-05 |
| DOC-DEC-013 | Authorize execution of ANIS-DOC-ORG-05A only | 2026-12-05 |

All six are category **A2**, documentation governance only. The DECISION-LOG now records 13 documentation decisions (DOC-DEC-001 to 013), version 0.16.1, with A2 at 140. A3, P and the 16 RTC study decisions are unchanged.

**No backdating.** These six decisions were approved explicitly, with their identifiers, on 2026-12-05 (owner message received 19:48 UTC) in the owner message «ANIS-DOC-ORG-05A — Final Documentation Corrections». No numbered approval of DOC-DEC-004 to 006 is claimed before that date. The work they cover was executed earlier: ANIS-DOC-ORG-03 under the ORG-03 authorization, and the RTC-00 path sanitization and ANIS-DOC-ORG-03A under the «ANIS-DOC-ORG-03A — Missing Source Completion» authorization, which carried no DOC-DEC identifiers. Both stages were accepted together under DOC-DEC-007 (ANIS-DOC-ORG-04).

### 12.2 Stage status (at ORG-05A; superseded by §13.2)
| Stage | Status |
|---|---|
| ANIS-DOC-ORG-04 | Accepted by the owner (DOC-DEC-011). Final closure was conditional on correcting the documentation decision records; ORG-05A made those corrections, which are pending owner review |
| ANIS-DOC-ORG-05A | Corrections complete and verified; pending owner review |
| ANIS-DOC-ORG-05B | Git Isolation & Staging Review: **not started, pending separate owner authorization** |
| ANIS-DOC-ORG-05C | Commit & Push: **not started, pending separate owner authorization gates** |

### 12.3 Outstanding findings (after ANIS-DOC-ORG-05A; superseded by §13.3)
| ID | Status |
|---|---|
| MIG-F01 | Closed — RTC-00 assessment preserved |
| MIG-F02 | **Open** — Owner Requirements Baseline v1.0 missing |
| MIG-F03 | Open — candidate wording EG-01 to EG-06 |
| MIG-F04 | Partial — RTC-F05 SRS visual verification |
| MIG-F05 | Closed — ANIS-RTC-004 identity verified |
| MIG-F06 | Closed — central register integration verified |
| MIG-F07 | Mitigated — internal textual references remain for a later revision |
| MIG-F08 | Open — enforced OS-level network isolation was not verified |
| ORG-04-F01 | **Closed by ANIS-DOC-ORG-05A** — all six decision records verified against the explicit owner approvals (DOC-DEC-004 to 006, 011 to 013) |

Checksums: [MIGRATION-MANIFEST.md](MIGRATION-MANIFEST.md) §11.

## 13. Git isolation and staging review (ANIS-DOC-ORG-05B)
Authority: DOC-DEC-017, from the owner message «ANIS-DOC-ORG-05B — Git Isolation & Staging Review». Documentation scope only. **No commit, push, deployment or real-index change is authorized.**

### 13.1 Owner decisions
| ID | Decision | Approval date |
|---|---|---|
| DOC-DEC-014 | Final closure of ANIS-DOC-ORG-04 | 2026-12-05 |
| DOC-DEC-015 | Closure of ANIS-DOC-ORG-05A | 2026-12-05 |
| DOC-DEC-016 | Adoption of the Temporary Git Index isolation strategy for preparing an isolated documentation commit candidate | 2026-12-05 |
| DOC-DEC-017 | Authorization to execute ANIS-DOC-ORG-05B only; no commit, push, deployment or modification of the real Git index | 2026-12-05 |

All four are category **A2**, documentation governance only. Working-tree DECISION-LOG: version 0.16.2, 17 documentation decisions (DOC-DEC-001 to 017), A2 at 144. A3, P and the 16 RTC study decisions are unchanged.

**Checksum and statistics scope.** Register versions, checksums and decision counts in the RTC records describe the **working tree** (which also holds other uncommitted, non-RTC changes). An isolated commit candidate prepared under DOC-DEC-016 may carry different register versions, checksums and counts, computed from the candidate's own content. Those candidate-scope values are kept in external verification evidence and do not replace the historical records here.

### 13.2 Stage status
| Stage | Status |
|---|---|
| ANIS-DOC-ORG-04 | **Closed** (owner-accepted, DOC-DEC-011 and DOC-DEC-014) |
| ANIS-DOC-ORG-05A | **Closed** (owner-accepted, DOC-DEC-015) |
| ANIS-DOC-ORG-05B | Authorized (DOC-DEC-017) and executed; not owner-accepted. **Superseded by the combined development checkpoint** (see §14.3): the temporary-index candidate was not used |
| ANIS-DOC-ORG-05C | **Superseded by the combined development checkpoint** (see §14.3): RTC and governance documentation were committed locally with the application changes in `8d5bc7f`, not in an isolated documentation commit. Not pushed |

### 13.3 Outstanding findings
| ID | Status |
|---|---|
| MIG-F01 | Closed |
| MIG-F02 | **Open** — Owner Requirements Baseline v1.0 missing |
| MIG-F03 | Open — candidate wording EG-01 to EG-06 |
| MIG-F04 | Partial — RTC-F05 SRS visual verification |
| MIG-F05 | Closed |
| MIG-F06 | Closed |
| MIG-F07 | Mitigated — internal textual references remain for a later revision |
| MIG-F08 | Open — enforced OS-level network isolation was not verified |
| ORG-04-F01 | Closed (ANIS-DOC-ORG-05A) |


## 14. RTC-01 revision 0.2.1 (2026-12-06)
Authority: owner instruction «ANIS — RTC-01 v0.2.1 Final Documentation Revision» (received 2026-12-06). Documentation scope only: **no RTC implementation, procurement, SDK installation, deployment or production change is authorized.** Details: [change log](01-requirements/reviews/v0.2.1/08-Revision-Change-Log.md) and [validation report](01-requirements/reviews/v0.2.1/09-Revision-Validation-Report.md).

### 14.1 Owner documentation decisions
| Ref | Decision | Date |
|---|---|---|
| Decision A | Adopt the 74 candidate group requirements, as corrected, as newly adopted v0.2.1 wording (78 rows with the 4 new IDs) | 2026-12-06 |
| Decision B | Include RTC-OUT-10 (administrator connection summary, metadata only) in the first release | 2026-12-06 |
| Corrections | C-01 to C-05, X-01, M-01 and the engineering corrections of the instruction; acceptance of the RTC-F05 visual verification | 2026-12-06 |

These are not new RTC-DEC identifiers and change no decision status. They are not association approval, legal approval, financial authorization or implementation acceptance.

### 14.2 Outstanding findings
| ID | Status |
|---|---|
| MIG-F01 | Closed |
| MIG-F02 | **Closed** — Owner Requirements Baseline v1.0 created 2026-12-06 from the adopted wording (generated, not reconstructed) |
| MIG-F03 | **Closed** — EG-01 to EG-06 resolved by owner adoption of new wording |
| MIG-F04 | **Closed** — RTC-F05 visual verification completed, owner accepted |
| MIG-F05 | Closed |
| MIG-F06 | Closed |
| MIG-F07 | **Closed for the current revision** — 0.2.1 documents use repository names; the preserved 0.2.0 review documents keep package names, resolved by §5 |
| MIG-F08 | **Recorded, no further work package** (owner instruction) — the 0.2.1 regeneration environment is recorded in the validation report; OS-level network isolation was **not** enforced |
| ORG-04-F01 | Closed |

### 14.3 Development checkpoint
- On 2026-12-05 the owner authorized one combined local commit of the application changes together with the RTC and governance documentation («ANIS — Finalize Development Checkpoint», option 2).
- Commit `8d5bc7feb69ca88b27e8dac89b6797419bfcbbaf`, "chore: checkpoint LNK implementation and RTC planning documentation". Not pushed or deployed.
- This replaced the separate ORG-05B candidate and ORG-05C documentation commit. No further commit-isolation work is planned.
- Revision 0.2.1 was accepted by the owner as the study baseline and committed locally on 2026-12-06 in one documentation commit, "docs(rtc): finalize owner-approved RTC-01 study baseline v0.2.1". Not pushed or deployed.
- Classification statistics were completed at closure: release × priority tables for all 135 active rows (R1 88, R1A 1, R1V 1, R1 with future events 2, COND 1, FUT 18, STUDY 18, GOV 6; priorities M 105, S 10, COND 20) and for the 78 adopted rows, in ANIS-RTC-001 and the Owner Requirements Baseline.

### 14.4 LNK verification status (unchanged; referenced by RTC-AC-07)
- LNK-FV-02 was stopped by owner decision on 2026-12-05 and not resumed.
- UAT-05: blocked (no in-person fixture).
- UAT-06 and UAT-07: executed; pending owner acceptance (UAT-07 in-person subcheck not verified).
- UAT-08 to UAT-10: partial.
- Other LNK acceptance items, including the time-dependent UAT-03 and UAT-04: see `docs/03-design/ANIS-BOOKING-ENGINE-001.md` §14.7.
- Incomplete verification is not acceptance.
