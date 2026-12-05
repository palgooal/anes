# ANIS-RTC — Documentation Governance

| Field | Value |
|---|---|
| Path | `docs/rtc/DOCUMENTATION-GOVERNANCE.md` |
| Date | 2026-12-05 |
| Basis | Owner approval recorded in «ANIS-DOC-ORG-03 — Documentation Migration & Integrity Verification» (ANIS-DOC-ORG-02 Owner Approved) |
| Scope | Documentation organization and maintenance for the RTC workstream, RTC-00 to RTC-10 |
| Status | Policies owner-approved. This file records them. The official governance registers were not modified during ANIS-DOC-ORG-03 and 03A. Under DOC-DEC-009, ANIS-DOC-ORG-04 entered these decisions in DECISION-LOG §10.15. ANIS-DOC-ORG-05A (DOC-DEC-013) recorded DOC-DEC-004 to 006 and 011 to 013 from explicit owner approvals. ANIS-DOC-ORG-05B (DOC-DEC-017) recorded DOC-DEC-014 to 017 |

## 1. Owner decisions
| ID | Decision | Status |
|---|---|---|
| DOC-DEC-001 | Closure of ANIS-DOC-ORG-01A — Source Preservation | Owner approved |
| DOC-DEC-002 | Adoption of the revised RTC documentation structure (`docs/rtc/`, as in [README.md](README.md) §2) | Owner approved |
| DOC-DEC-003 | Adoption of documentation governance policies DOC-POL-01 to DOC-POL-15 | Owner approved |
| DOC-DEC-004 | Accept the ANIS-DOC-ORG-03 documentation migration results while carrying forward outstanding findings | Owner approved 2026-12-05 (ORG-05A) |
| DOC-DEC-005 | Authorize narrowly scoped sanitization of sensitive local filesystem paths in the RTC-00 assessment and its preservation inside the project documentation | Owner approved 2026-12-05 (ORG-05A) |
| DOC-DEC-006 | Approve ANIS-DOC-ORG-03A as the documentation completion stage preceding central register integration | Owner approved 2026-12-05 (ORG-05A) |
| DOC-DEC-007 | Closure of ANIS-DOC-ORG-03 and ANIS-DOC-ORG-03A, with outstanding findings carried forward | Owner approved |
| DOC-DEC-008 | Retention of `RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md` as a separate historical record | Owner approved |
| DOC-DEC-009 | Central documentation register integration without waiting for the missing owner requirements baseline | Owner approved |
| DOC-DEC-010 | No staging, commit, push or deployment until owner review | Owner approved |
| DOC-DEC-011 | Accept the ANIS-DOC-ORG-04 integration results, with final closure pending correction of the documentation decision records | Owner approved 2026-12-05 (ORG-05A) |
| DOC-DEC-012 | Subdivide ANIS-DOC-ORG-05 into ORG-05A (Final Documentation Corrections), ORG-05B (Git Isolation & Staging Review) and ORG-05C (Commit & Push, subject to separate authorization gates) | Owner approved 2026-12-05 (ORG-05A) |
| DOC-DEC-013 | Authorize execution of ANIS-DOC-ORG-05A only | Owner approved 2026-12-05 (ORG-05A) |
| DOC-DEC-014 | Final closure of ANIS-DOC-ORG-04 | Owner approved 2026-12-05 (ORG-05B) |
| DOC-DEC-015 | Closure of ANIS-DOC-ORG-05A | Owner approved 2026-12-05 (ORG-05B) |
| DOC-DEC-016 | Adoption of the Temporary Git Index isolation strategy for preparing an isolated documentation commit candidate | Owner approved 2026-12-05 (ORG-05B) |
| DOC-DEC-017 | Authorize execution of ANIS-DOC-ORG-05B only; no commit, push, deployment or modification of the real Git index | Owner approved 2026-12-05 (ORG-05B) |

These are owner decisions on **documentation organization**. They do not approve any RTC requirement, decision, change request or implementation.

**Status after DOC-DEC-007 to 010 (ANIS-DOC-ORG-04, 2026-12-05):**
- **ORG-03 and ORG-03A:** closed. Their open findings are carried forward (README §11.3).
- **RTC-00 conditional acceptance:** kept as a separate historical record (`00-assessment/RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md`).
- **Central register integration:** authorized and performed. DOCUMENT-REGISTER 0.6.0 (DR-17 to DR-24), CHANGE-REQUESTS 0.4.0 (ANIS-CR-004 Proposed), DECISION-LOG 0.16.0 (§10.15, §10.16).
- **Git:** staging, committing, pushing and deploying remain prohibited until owner review (DOC-DEC-010).
- **Correction (ANIS-DOC-ORG-05A, 2026-12-05):** DOC-DEC-004 to 006 were recorded as unverified during ORG-04 (finding ORG-04-F01). The owner has since approved them explicitly, together with DOC-DEC-011 to 013. **No backdating.** These six decisions were approved explicitly, with their identifiers, on 2026-12-05 (owner message received 19:48 UTC) in the owner message «ANIS-DOC-ORG-05A — Final Documentation Corrections». No numbered approval of DOC-DEC-004 to 006 is claimed before that date. The work they cover was executed earlier: ANIS-DOC-ORG-03 under the ORG-03 authorization, and the RTC-00 path sanitization and ANIS-DOC-ORG-03A under the «ANIS-DOC-ORG-03A — Missing Source Completion» authorization, which carried no DOC-DEC identifiers. Both stages were accepted together under DOC-DEC-007 (ANIS-DOC-ORG-04). ORG-04-F01 is closed.
- **Stage status after ORG-05A:** ORG-04 accepted (DOC-DEC-011), with closure conditional on these corrections; ORG-05A complete and pending owner review; ORG-05B and ORG-05C not started and pending separate authorization (DOC-DEC-012, 013).
- **Stage status after ORG-05B decisions (2026-12-05):** ORG-04 closed (DOC-DEC-014); ORG-05A closed (DOC-DEC-015); ORG-05B authorized (DOC-DEC-017) and pending owner review, not accepted; ORG-05C not started. The Git isolation strategy is a temporary index outside the repository (DOC-DEC-016); the real index is not modified.
- **Checksum and statistics scope.** Register versions, checksums and decision counts in the RTC records describe the **working tree** (which also holds other uncommitted, non-RTC changes). An isolated commit candidate prepared under DOC-DEC-016 may carry different register versions, checksums and counts, computed from the candidate's own content. Those candidate-scope values are kept in external verification evidence and do not replace the historical records here.
- **Documentation approval versus implementation approval:** registering or approving how RTC documents are organized is a documentation decision only. Implementing RTC needs, at minimum: owner final acceptance, association approval of ANIS-CR-004 and of the requirements, applicable legal review, and financial approval.

## 2. Policies
| ID | Policy |
|---|---|
| DOC-POL-01 | `docs/` is the central project documentation location |
| DOC-POL-02 | [`DOCUMENT-REGISTER.md`](../00-governance/DOCUMENT-REGISTER.md) is the central document index |
| DOC-POL-03 | Major workstreams may maintain subordinate indexes (for RTC: [`README.md`](README.md)) |
| DOC-POL-04 | Documents carry identifiers, versions and approval statuses |
| DOC-POL-05 | Migration does not promote a draft to an approved document |
| DOC-POL-06 | Historical revisions are preserved in Git or archives |
| DOC-POL-07 | Structured sources and generators are preserved with generated documents |
| DOC-POL-08 | Generated documents are not edited independently of their source |
| DOC-POL-09 | Documentation links use relative paths |
| DOC-POL-10 | Owner, association and legal approvals remain separate |
| DOC-POL-11 | Secrets, personal data and sensitive test evidence are excluded |
| DOC-POL-12 | Documentation changes use independent commits |
| DOC-POL-13 | Full SHA-256 checksums are recorded for migrated files |
| DOC-POL-14 | External originals are retained |
| DOC-POL-15 | Rollback is restricted to explicitly identified migration-created files; broad recursive deletion is prohibited |

## 3. Approval levels (DOC-POL-10)
| Level | Meaning | Example |
|---|---|---|
| Owner-approved study decision | Guides studies and drafts only. It authorizes no implementation and no spending | RTC-DEC-10 (devices baseline) |
| Owner internal approval for development | The existing ANIS convention: "Approved (Internal — Owner, for Development) — Pending Association Approval" | ANIS-SERVICES-001 1.0.0 |
| Association-approved implementation requirement | Needs association approval of the scope (for RTC: ANIS-CR-004) and of the requirement | None for RTC |
| Legal or privacy review | Advisory to the association and the owner | LQ-RTC-01 to 06 |

RTC drafts stay in `docs/rtc/` and are not moved into the official folders (`01-scope`, `02-requirements`, `03-design`) unless the required approvals exist (DOC-POL-05).

## 4. Existing ANIS naming and versioning conventions
- **Folders:** numbered categories (`00-governance`, `01-scope`, `02-requirements`, `03-design`) and `sources/` for preserved source files. RTC uses numbered stage folders (`00-assessment`, `01-requirements`, …), created only when a stage is authorized.
- **File names:** uppercase document ID, without the version (`ANIS-SERVICES-001.md`), and a suffix for companion documents (`ANIS-SERVICES-003-TRACEABILITY.md`). Preserved sources keep a version in the file name (`00-PROJECT-OVERVIEW-v1.1.0.md`). RTC archives use `archive/vX.Y/` with the original names.
- **Identifiers:**
  - documents `ANIS-<AREA>-NNN`;
  - decisions `ANIS-DEV-DEC-0xx`;
  - conflicts `CNF-DEV-xx`;
  - change requests `ANIS-CR-00x`;
  - register entries `DR-xx`.
- **RTC identifiers:**
  - `ANIS-RTC-NNN` documents;
  - `RTC-DEC-NN` study decisions;
  - `RTC-Fnn` findings;
  - `RTC-<GROUP>-NN` requirements;
  - `RTC-AC-NN` acceptance criteria;
  - `AQ-` / `LQ-` / `OQ-RTC-NN` questions;
  - `DOC-DEC-NNN` / `DOC-POL-NN` documentation governance.
- **Retired IDs** are never reused.
- **Versions:** semantic versions in each document's header table, with a change log section. Official documents are in Arabic. RTC drafts are in English for review, and the official versions are to follow the Arabic convention after approval.
- **Status:** each document states its own status. Registers and indexes copy statuses; they never upgrade them.
- **Commits:** conventional style, e.g. `docs(rtc): …`, documentation only, staged by explicit path (DOC-POL-12).

## 5. Working rules for RTC-00 to RTC-10
1. **New stage:** create its folder only when the stage is authorized, and add it to the README stage map.
2. **New revision of a document:**
   - commit the current revision first, or archive it under `archive/vX.Y/`;
   - then replace it and update the README and the change log.
3. **Superseded documents:** keep the original bytes. Mark them superseded in the README only.
4. **Review history:** keep review documents per revision under `reviews/vX.Y.Z/`.
5. **Traceability:** requirements, acceptance criteria, decisions and findings are kept in `data/reqdata.py` and regenerated (DOC-POL-07, 08).
6. **Sensitive content (DOC-POL-11):**
   - no absolute local paths, credentials, tokens, OTP values, meeting URLs, personal data, beneficiary data or UAT evidence in Git;
   - sanitized copies record every change and both checksums.
7. **Backups:** Git is the primary copy. The external drafts folder, the packages and the source backup are retained as secondary copies (DOC-POL-14).
8. **One source of truth:**
   - after migration, `docs/rtc/` is authoritative for RTC documentation;
   - the external folders are frozen backups.
   - Official registers receive pointer entries only, under a separate authorization.
9. **Rollback (DOC-POL-15):** remove only the files listed in [MIGRATION-MANIFEST.md](MIGRATION-MANIFEST.md) §8, one by one, and never by recursive deletion.
