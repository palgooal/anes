# ANIS-DOC-ORG-04 — Central Documentation Register Integration Report

| Field | Value |
|---|---|
| Path | `docs/rtc/REGISTER-INTEGRATION-REPORT.md` |
| Task | ANIS-DOC-ORG-04 — Central Documentation Register Integration |
| Executed | 2026-12-05 |
| Authority | Owner decisions DOC-DEC-007 to DOC-DEC-010 |
| Status | **Closed.** Accepted by the owner (DOC-DEC-011); final closure approved (DOC-DEC-014) after the ANIS-DOC-ORG-05A corrections (§10), which were closed by DOC-DEC-015 (§11). Nothing staged, committed, pushed or deployed (DOC-DEC-010) |

> Registration is documentary only. It does not authorize RTC implementation, approve ANIS-CR-004, or change the current MVP scope.

## 1. Owner authorization
| ID | Decision |
|---|---|
| DOC-DEC-007 | Closure of ANIS-DOC-ORG-03 and ANIS-DOC-ORG-03A, with outstanding findings carried forward |
| DOC-DEC-008 | Retention of RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md as a separate historical record |
| DOC-DEC-009 | Central register integration without waiting for the missing owner requirements baseline |
| DOC-DEC-010 | No staging, commit, push or deployment until owner review |

## 2. Document identity mapping
| Register ID | Document ID | Artifact | Classification |
|---|---|---|---|
| DR-17 | — | [RTC-00 Assessment](00-assessment/RTC-00-ASSESSMENT.md) (+ [owner conditional acceptance](00-assessment/RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md), historical evidence) | Primary document |
| DR-18 | — | [RTC-00 Corrections Report](00-assessment/RTC-00-CORRECTIONS-REPORT.md) | Supporting document |
| DR-19 | ANIS-RTC-001 | [Requirements](01-requirements/ANIS-RTC-001.md) (+ structured source, generators, archived v0.1) | Primary document |
| DR-20 | ANIS-RTC-004 | [Traceability & Acceptance](01-requirements/ANIS-RTC-004-TRACEABILITY.md) | Supporting document with its own ID |
| DR-21 | ANIS-CR-004 | [Change request draft](01-requirements/ANIS-CR-004-DRAFT.md) | Primary document |
| DR-22 | — | [RTC Decision Matrix](01-requirements/RTC-DECISION-MATRIX.md) | Supporting document |
| DR-23 | — | [Review artifacts 06–09](01-requirements/reviews/v0.2.0/) | Review artifacts (grouped) |
| DR-24 | — | [Governance](DOCUMENTATION-GOVERNANCE.md), [index](README.md), [manifest](MIGRATION-MANIFEST.md), this report | Governance, index, migration records (grouped) |

**Identity checks**
- **New register IDs:** DR-17 to DR-24 continue the existing sequence (DR-01 to DR-16), and no existing ID was reused or renumbered. The RTC-00 assessment had itself suggested "DR-17 onward".
- **ANIS-RTC-004:** named "Traceability & Acceptance" by the owner in the RTC-00 conditional acceptance. It follows the companion-document pattern of ANIS-SERVICES-003-TRACEABILITY and conflicts with nothing.
- **Reserved IDs:** ANIS-RTC-002 (RTC-03 output) and ANIS-RTC-003 (RTC-02 output) are reserved and not assigned.
- **Grouped artifacts:** the structured source, the generators, the v0.1 archive and the review artifacts are grouped under their parent documents, so they need no document IDs of their own.
- **Earlier path suggestion:** the RTC-00 assessment suggested paths under `docs/02-requirements` and `docs/03-design`. DOC-DEC-002 superseded them with `docs/rtc/`, and the assessment text was not changed.

**Pending source:** the Owner Requirements Baseline v1.0 is registered in DOCUMENT-REGISTER §3 as missing, not as a document.

## 3. CR-004 registration
- **Registered:** CHANGE-REQUESTS.md §2, status **Proposed — Pending Owner Final Acceptance, Association Approval and Applicable Legal Review**.
- **Boundaries (§2.1):** the entry separates:
  - the current MVP scope;
  - LNK, which stays unchanged;
  - the proposed audio and video capability;
  - future recording, excluded from the first release;
  - pending association and legal approvals;
  - pending technology and infrastructure decisions;
  - pending financial approval.
- **Explicit statements in the entry:**
  - RTC is not in the approved implementation scope;
  - registration authorizes no development or procurement;
  - RTC must not block the MVP launch.
- **Draft:** the CR-004 draft was not changed.

## 4. Decision registration and provenance
**Documentation decisions (DECISION-LOG §10.15)**
- DOC-DEC-001 to 003 come from the owner message «ANIS-DOC-ORG-03 — Documentation Migration & Integrity Verification».
- DOC-DEC-007 to 010 come from «ANIS-DOC-ORG-04 — Central Documentation Register Integration».
- All are category A2, documentation scope only.

**DOC-DEC-004 to 006: provenance incomplete at ORG-04 (corrected by ANIS-DOC-ORG-05A, see §10)**
- No text for these identifiers exists in the available authorization and execution history.
- The ANIS-DOC-ORG-03A authorization exists, but it carried no DOC-DEC numbers.
- They are recorded as "not verified", with no meaning attributed, and are not counted in the statistics (finding ORG-04-F01).

**RTC study decisions (DECISION-LOG §10.16)**
- **Source:** the owner message «ANIS — RTC-01 Consolidated Revision & Owner Decisions» (2026-12-05). The detail is in the Decision Matrix.
- **Status lines:** copied as stated in the source.
- **Categories:**
  - A3 (provisionally approved): RTC-DEC-01 to 08, 13, 14;
  - A2 (owner approved, study scope): RTC-DEC-10, 15, 16, and the security baseline of 12;
  - P (pending): RTC-DEC-09 (deferred), 11 (partially deferred) and the E2EE part of 12.
- **Not implementation approvals:** none is recorded as a final implementation approval or as association approval.
- **Candidate wording:** the candidate requirement wording (EG-01 to EG-06) is not treated as an approved baseline.
- **Evidence limitation:** the decision source is preserved outside the repository. The Decision Matrix records the decisions; the original message itself is not in Git.

## 5. Register versions
| Register | Before | After | Change |
|---|---|---|---|
| DOCUMENT-REGISTER.md | 0.5.22 | 0.6.0 | §5 DR-17 to DR-24; §3 missing-source row; DR-09 history and notes (append only); header |
| CHANGE-REQUESTS.md | 0.3.1 | 0.4.0 | ANIS-CR-004 row and §2.1; change log 0.4.0; header (append only) |
| DECISION-LOG.md | 0.15.10 | 0.16.0 | §10.15 and §10.16; A2, A3 and P statistics; change log 0.16.0; header (append only) |

## 6. Changed files
| File | Before (SHA-256) | After (SHA-256) |
|---|---|---|
| `docs/00-governance/DOCUMENT-REGISTER.md` | `CAB5750803B619EF18CAA23BE55EA2059F10F5B0BA0586D2F30ED751BC8F58DB` | `3FF8F00A8284DB8C1D051BDDB6BBE63E4567C447CE62D81AC2695E6A6B03259F` |
| `docs/00-governance/CHANGE-REQUESTS.md` | `C06C5CBA74EA84383D0ECFDBCB1BB03A7B40978DE79E43D87144D143D94E93F9` | `E761A025E55318E32567DFD29DD52E3C38433C319C59242B5C5A91DEFAB48124` |
| `docs/00-governance/DECISION-LOG.md` | `B8578D245CE314CC88C28CC7DC5724EF85B8D798ABACFD8639D77C5ACDEEAD2B` | `CD215F304E8DB614844CEABC5433488B243911D6298C01FADDE8869DEEE9AB6D` |
| `docs/rtc/README.md` | `030CC54F1AA52A20ED08C48BB291434A0838F15EB473509CB2095B2315CA57E9` | `0B590C01B384E92F40FB685C65A3F5086AEDC5F7E3B0B05C7DE46167038043E0` |
| `docs/rtc/DOCUMENTATION-GOVERNANCE.md` | `2FB41B6352ECAE8ADC43E559A38572AD03C72F0798CE036CA7CD53B1E0D179E8` | `B02290ABC4ADCDB0C72D2DB5E33BD60E84935A6B9ADC146F012B99F9E76E56DE` |
| `docs/rtc/MIGRATION-MANIFEST.md` | `E6BE576219A9D4904698B62FFC2E5D591C3B6DCD8A96CF77D1B6D0C4CBF3F58B` | `D1F566052BD825C3425EA5E51ABF32621CD0042910BFDF4D87AE66371ED0A757` |
| `docs/rtc/REGISTER-INTEGRATION-REPORT.md` | (new) | recorded in external evidence |

## 7. Manifest checksum (at ORG-04)
`MIGRATION-MANIFEST.md` final SHA-256: `D1F566052BD825C3425EA5E51ABF32621CD0042910BFDF4D87AE66371ED0A757` (20,884 bytes).

## 8. Verification results
| Check | Result |
|---|---|
| New register paths resolve | Pass |
| Register IDs unique; none reused | Pass (24 rows, 24 unique) |
| Reserved IDs not reassigned | Pass |
| CR-004 remains Proposed | Pass |
| RTC decisions keep their source status and scope | Pass |
| Existing official statuses unchanged | Pass: every changed pre-existing line is an append, a version number or a statistics count (character-level check) |
| Missing baseline not shown as existing | Pass |
| RTC relative links resolve | Pass |
| No sensitive information introduced | Pass |
| 16 migrated artifacts, 2 RTC-00 records, `data/README.md` byte-identical | Pass |
| Generated requirements and acceptance criteria unchanged | Pass |
| Pre-existing staged and unstaged changes intact | Pass: no staged files; only the 6 authorized files changed and 1 created |

Raw comparison evidence is kept outside the repository.

## 9. Outstanding findings and approval dependencies
**Findings**
- **Open:**
  - MIG-F02, the owner baseline;
  - MIG-F03, candidate wording;
  - MIG-F08, network isolation not enforced;
  - ORG-04-F01, DOC-DEC-004 to 006 (at ORG-04; closed by ORG-05A, see §10.4).
- **Partial:** MIG-F04.
- **Mitigated:** MIG-F07.
- **Closed:** MIG-F01, MIG-F05, MIG-F06.

**Approval dependencies**
- Owner final acceptance of RTC-01 0.2.0 and of CR-004.
- Association approval of the scope and policies.
- Legal review, including residency.
- Technical feasibility verification (RTC-03 and RTC-04).
- Financial approval after the MVP launch.

## 10. ANIS-DOC-ORG-05A — Final documentation corrections (2026-12-05)
Authority: DOC-DEC-013. §1 to §9 above record ORG-04 as executed and are kept unchanged except for the status notes that point here.

### 10.1 Corrected decision provenance
| ID | Decision | Approval date |
|---|---|---|
| DOC-DEC-004 | Accept the ANIS-DOC-ORG-03 documentation migration results while carrying forward outstanding findings | 2026-12-05 |
| DOC-DEC-005 | Authorize narrowly scoped sanitization of sensitive local filesystem paths in the RTC-00 assessment and its preservation inside the project documentation | 2026-12-05 |
| DOC-DEC-006 | Approve ANIS-DOC-ORG-03A as the documentation completion stage preceding central register integration | 2026-12-05 |
| DOC-DEC-011 | Accept the ANIS-DOC-ORG-04 integration results, with final closure pending correction of the documentation decision records | 2026-12-05 |
| DOC-DEC-012 | Subdivide ANIS-DOC-ORG-05 into ORG-05A (Final Documentation Corrections), ORG-05B (Git Isolation & Staging Review) and ORG-05C (Commit & Push, subject to separate authorization gates) | 2026-12-05 |
| DOC-DEC-013 | Authorize execution of ANIS-DOC-ORG-05A only | 2026-12-05 |

- **Category:** all six are A2, documentation governance only. None is an RTC implementation approval.
- **Recorded in:** DECISION-LOG.md §10.15 (version 0.16.0 → 0.16.1) and [DOCUMENTATION-GOVERNANCE.md](DOCUMENTATION-GOVERNANCE.md) §1.
- **Dates:** **No backdating.** These six decisions were approved explicitly, with their identifiers, on 2026-12-05 (owner message received 19:48 UTC) in the owner message «ANIS-DOC-ORG-05A — Final Documentation Corrections». No numbered approval of DOC-DEC-004 to 006 is claimed before that date. The work they cover was executed earlier: ANIS-DOC-ORG-03 under the ORG-03 authorization, and the RTC-00 path sanitization and ANIS-DOC-ORG-03A under the «ANIS-DOC-ORG-03A — Missing Source Completion» authorization, which carried no DOC-DEC identifiers. Both stages were accepted together under DOC-DEC-007 (ANIS-DOC-ORG-04).

### 10.2 Decision statistics (DECISION-LOG §11)
| Category | Before | After |
|---|---|---|
| A2 | 134 | 140 (DOC-DEC-001 to 013 counted as 13) |
| A3 | 24 | 24 (unchanged) |
| P | 3 decisions + items | unchanged |

Recounted from the register's breakdown; no counting error found.

### 10.3 Stage status (at ORG-05A; superseded by §11.2)
| Stage | Status |
|---|---|
| ANIS-DOC-ORG-04 | Accepted by the owner (DOC-DEC-011). Final closure was conditional on correcting the documentation decision records; ORG-05A made those corrections, which are pending owner review |
| ANIS-DOC-ORG-05A | Corrections complete and verified; pending owner review |
| ANIS-DOC-ORG-05B | Git Isolation & Staging Review: **not started, pending separate owner authorization** |
| ANIS-DOC-ORG-05C | Commit & Push: **not started, pending separate owner authorization gates** |

### 10.4 ORG-04-F01 disposition
**Closed.** All six records were checked against the owner message: identifier, meaning, A2 category, documentation scope and approval date match in DECISION-LOG §10.15 and in DOCUMENTATION-GOVERNANCE §1.

### 10.5 Findings after ORG-05A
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

### 10.6 Checksums
- **This report:** before ORG-05A `575002E91B0C0104A5B07B7BC1B5B742C9D7CA545BA2B8AC705E071783820A92`.
- **Manifest:** before ORG-05A `D1F566052BD825C3425EA5E51ABF32621CD0042910BFDF4D87AE66371ED0A757`.
- **Final values:** the post-ORG-05A checksums of this report and of the manifest are kept in the external verification evidence only. Neither file records the other's final value, so there is no circular dependency.
- **Other files:** listed in [MIGRATION-MANIFEST.md](MIGRATION-MANIFEST.md) §11.

## 11. ANIS-DOC-ORG-05B — Owner closure decisions (2026-12-05)
Authority: DOC-DEC-017. Sections 1 to 10 are kept as executed.

### 11.1 Decisions
| ID | Decision | Approval date |
|---|---|---|
| DOC-DEC-014 | Final closure of ANIS-DOC-ORG-04 | 2026-12-05 |
| DOC-DEC-015 | Closure of ANIS-DOC-ORG-05A | 2026-12-05 |
| DOC-DEC-016 | Adoption of the Temporary Git Index isolation strategy for preparing an isolated documentation commit candidate | 2026-12-05 |
| DOC-DEC-017 | Authorization to execute ANIS-DOC-ORG-05B only; no commit, push, deployment or modification of the real Git index | 2026-12-05 |

All four are A2, documentation governance only. Working-tree DECISION-LOG 0.16.1 → 0.16.2; A2 140 → 144 (working-tree scope).

### 11.2 Stage status
| Stage | Status |
|---|---|
| ANIS-DOC-ORG-04 | **Closed** (owner-accepted, DOC-DEC-011 and DOC-DEC-014) |
| ANIS-DOC-ORG-05A | **Closed** (owner-accepted, DOC-DEC-015) |
| ANIS-DOC-ORG-05B | Authorized (DOC-DEC-017) and executed; **not owner-accepted**, pending owner review |
| ANIS-DOC-ORG-05C | Commit & Push: **not started, pending separate owner authorization gates** |

### 11.3 Scope of recorded values
**Checksum and statistics scope.** Register versions, checksums and decision counts in the RTC records describe the **working tree** (which also holds other uncommitted, non-RTC changes). An isolated commit candidate prepared under DOC-DEC-016 may carry different register versions, checksums and counts, computed from the candidate's own content. Those candidate-scope values are kept in external verification evidence and do not replace the historical records here.

### 11.4 Checksums
- **This report:** before ORG-05B `074FBA02D08653984C78D3CF6E6F567A5F63654C2725668940E4D0CF7E34B714`.
- **Manifest:** before ORG-05B `22CD5846F820754A6D72B259E0BBD08F2BEA2BED90204B77F7EEEFCBCE32427F`.
- **Final values:** the post-ORG-05B checksums of this report and of the manifest are kept in the external verification evidence only (no circular dependency).
- **Other files:** [MIGRATION-MANIFEST.md](MIGRATION-MANIFEST.md) §12.
