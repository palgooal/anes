# ANIS-RTC — Migration Manifest (ANIS-DOC-ORG-03)

| Field | Value |
|---|---|
| Path | `docs/rtc/MIGRATION-MANIFEST.md` |
| Migration | ANIS-DOC-ORG-03 — Documentation Migration & Integrity Verification, 2026-12-05 |
| Authority | Owner decisions DOC-DEC-001 to 003 (see [DOCUMENTATION-GOVERNANCE.md](DOCUMENTATION-GOVERNANCE.md)) |
| Status | Pending Owner Review. Nothing is staged or committed. |
| Source references | `EXT` = the external ANIS-RTC drafts folder on the owner workstation. Full paths are kept only in the external evidence folder, not here. |

## 1. Migrated files

Every file was written with exclusive create (no overwrite) and read back after writing.

| # | Source (relative to EXT) | Destination (relative to `docs/rtc/`) | Version | Approval status | Action | Original size | Destination size | Original SHA-256 | Destination SHA-256 | Integrity |
|---|---|---|---|---|---|---:|---:|---|---|---|
| 1 | `RTC-01-Revision-02-Source-Backup/reqdata.py` | `01-requirements/data/reqdata.py` | v0.2.0 source | Preserved source; not an approval | Copy (byte-identical) | 38,848 | 38,848 | `A0D8985936A47E80F7550AC3CC51F0DB085B64FEAD58B5D0ECD8D79273DF49B0` | `A0D8985936A47E80F7550AC3CC51F0DB085B64FEAD58B5D0ECD8D79273DF49B0` | PASS: byte-identical |
| 2 | `RTC-01-Revision-02-Source-Backup/gen.py` | `01-requirements/data/gen.py` | v0.2.0 source | Preserved source; not an approval | Copy (byte-identical) | 8,733 | 8,733 | `0F51C39ABCC8097081CBAFB714A7B03D7E8DA63FEFF16B331BA8FF42C678A31C` | `0F51C39ABCC8097081CBAFB714A7B03D7E8DA63FEFF16B331BA8FF42C678A31C` | PASS: byte-identical |
| 3 | `RTC-01-Revision-02-Source-Backup/gen06.py` | `01-requirements/data/gen06.py` | v0.2.0 source | Preserved source; not an approval | Copy (byte-identical) | 10,070 | 10,070 | `E8B89139AFC64D62B4C9EC4D372B81FCADB6FC67766BCA7ECC26422321121F56` | `E8B89139AFC64D62B4C9EC4D372B81FCADB6FC67766BCA7ECC26422321121F56` | PASS: byte-identical |
| 4 | `RTC-01/01-RTC-00-Corrections-Report.md` | `01-requirements/archive/v0.1/01-RTC-00-Corrections-Report.md` | 0.1 | Superseded (original status lines retained in the files) | Copy (byte-identical) | 12,775 | 12,775 | `2864D53E97A1395B3E352A5FAB1857626CEA7EC9C23F14DB5C75CD36C857B1B0` | `2864D53E97A1395B3E352A5FAB1857626CEA7EC9C23F14DB5C75CD36C857B1B0` | PASS: byte-identical |
| 5 | `RTC-01/02-ANIS-RTC-001-Requirements-Draft.md` | `01-requirements/archive/v0.1/02-ANIS-RTC-001-Requirements-Draft.md` | 0.1 | Superseded (original status lines retained in the files) | Copy (byte-identical) | 17,434 | 17,434 | `8D31500D67FC00909711493A3056788A765A20EF9B7FF0016E5DFF5CBFF1483A` | `8D31500D67FC00909711493A3056788A765A20EF9B7FF0016E5DFF5CBFF1483A` | PASS: byte-identical |
| 6 | `RTC-01/03-ANIS-CR-004-Draft.md` | `01-requirements/archive/v0.1/03-ANIS-CR-004-Draft.md` | 0.1 | Superseded (original status lines retained in the files) | Copy (byte-identical) | 9,796 | 9,796 | `1D1436937A98F204D0C79EF0EB410572B6CC2E224B6745F4A75342005557F388` | `1D1436937A98F204D0C79EF0EB410572B6CC2E224B6745F4A75342005557F388` | PASS: byte-identical |
| 7 | `RTC-01/04-ANIS-RTC-Decision-Matrix-Draft.md` | `01-requirements/archive/v0.1/04-ANIS-RTC-Decision-Matrix-Draft.md` | 0.1 | Superseded (original status lines retained in the files) | Copy (byte-identical) | 8,471 | 8,471 | `D89FDB6899D5AAF1E3197DA9A1C3842B42BC057F8D62741D65C4E0317F4A9745` | `D89FDB6899D5AAF1E3197DA9A1C3842B42BC057F8D62741D65C4E0317F4A9745` | PASS: byte-identical |
| 8 | `RTC-01-Revision-02/01-RTC-00-Corrections-Report.md` | `00-assessment/RTC-00-CORRECTIONS-REPORT.md` | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | Copy (byte-identical) | 7,925 | 7,925 | `0E46752C56992BB1E2F84BA1CC7A3806439C6CE40A38658D3387D8EFEE2FCA4E` | `0E46752C56992BB1E2F84BA1CC7A3806439C6CE40A38658D3387D8EFEE2FCA4E` | PASS: byte-identical |
| 9 | `RTC-01-Revision-02/02-ANIS-RTC-001-Requirements-Draft.md` | `01-requirements/ANIS-RTC-001.md` | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | Copy (byte-identical) | 42,215 | 42,215 | `D7A94073F68EA49922443E318BA9EBDFD69A78C3CAB8D4AA3AD0488AC02E4413` | `D7A94073F68EA49922443E318BA9EBDFD69A78C3CAB8D4AA3AD0488AC02E4413` | PASS: byte-identical |
| 10 | `RTC-01-Revision-02/03-ANIS-CR-004-Draft.md` | `01-requirements/ANIS-CR-004-DRAFT.md` | 0.2.0 | Draft — Pending Owner Review & Association Approval | Copy (byte-identical) | 8,797 | 8,797 | `5C88C5605531BE2B7D6B1259CE4E678F3B25E479CC4A1E9B8B33FD6E10F1E39B` | `5C88C5605531BE2B7D6B1259CE4E678F3B25E479CC4A1E9B8B33FD6E10F1E39B` | PASS: byte-identical |
| 11 | `RTC-01-Revision-02/04-ANIS-RTC-Decision-Matrix-Draft.md` | `01-requirements/RTC-DECISION-MATRIX.md` | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | Copy (byte-identical) | 6,769 | 6,769 | `4D3889A397203A116C19316208CA1C36F04FEAB67B0604ABF176CFC27758F7D2` | `4D3889A397203A116C19316208CA1C36F04FEAB67B0604ABF176CFC27758F7D2` | PASS: byte-identical |
| 12 | `RTC-01-Revision-02/05-Requirements-Traceability-Matrix.md` | `01-requirements/ANIS-RTC-004-TRACEABILITY.md` | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | Copy (byte-identical) | 16,324 | 16,324 | `3892438970DA3A50FCD68A814BE6D06DFDE09D12F44D6D1028D15BC0EE092FCF` | `3892438970DA3A50FCD68A814BE6D06DFDE09D12F44D6D1028D15BC0EE092FCF` | PASS: byte-identical |
| 13 | `RTC-01-Revision-02/06-Engineering-Findings-Disposition-Register.md` | `01-requirements/reviews/v0.2.0/06-Engineering-Findings-Disposition-Register.md` | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | Copy (byte-identical) | 11,117 | 11,117 | `239B2EEEC79F2573AAD7297E725B844011ED5A1BEF2D980BEBA870E3CAF3EE76` | `239B2EEEC79F2573AAD7297E725B844011ED5A1BEF2D980BEBA870E3CAF3EE76` | PASS: byte-identical |
| 14 | `RTC-01-Revision-02/07-Pending-Association-and-Legal-Approvals-Register.md` | `01-requirements/reviews/v0.2.0/07-Pending-Association-and-Legal-Approvals-Register.md` | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | Copy (byte-identical) | 5,706 | 5,706 | `0B7E4912283400337CB33C539AF29987EDBEC10ED483EFE86C02E5686C263FE9` | `0B7E4912283400337CB33C539AF29987EDBEC10ED483EFE86C02E5686C263FE9` | PASS: byte-identical |
| 15 | `RTC-01-Revision-02/08-Revision-Change-Log.md` | `01-requirements/reviews/v0.2.0/08-Revision-Change-Log.md` | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | Sanitized copy (see §2) | 5,628 | 5,621 | `CE515C04B1EFB13D73616A65F15875D4C9D7DEAF04EDDC5168234EFD4A115F16` | `0595D10335605EB51ADF1BC824BBD4EA5F3E6FF7B3E1157D128F8C3054E554F1` | PASS: only authorized sanitization changes |
| 16 | `RTC-01-Revision-02/09-Revision-Validation-Report.md` | `01-requirements/reviews/v0.2.0/09-Revision-Validation-Report.md` | 0.2.0 | Revised Draft — Pending Independent Review & Owner Acceptance | Sanitized copy (see §2) | 6,036 | 6,045 | `EE4C567465F9F9CB9DD68D49D9C71CC4F0F94A7D603CD1135E4F971AE4D5FF17` | `85D9EF9BB7FCF96124BF9FF02EBF8713FF680EFDC51DDAB51B66594EDD500095` | PASS: only authorized sanitization changes |

## 2. Sanitization record (documents 08 and 09 only)

Authorized scope: remove absolute local filesystem paths; replace the specific UAT booking reference with a generic reference. Findings, statuses, counts and validation results are unchanged.

| ID | Document | Line | Reason | Replacement text |
|---|---|---:|---|---|
| S-01 | `08-Revision-Change-Log.md` | 90 | absolute local path | `<external drafts folder>\RTC-01\` |
| S-02 | `09-Revision-Validation-Report.md` | 74 | absolute local path | `**Repository** (ANIS project repository)` |
| S-03 | `09-Revision-Validation-Report.md` | 76 | absolute local path | `<external drafts folder>\RTC-01-Revision-02\` |
| S-04 | `09-Revision-Validation-Report.md` | 81 | specific UAT booking reference | `UAT-03 booking [UAT-03 booking reference],` |

The original text is preserved in the external package and is not reproduced here. A line diff of each sanitized file against its original shows only these lines changed (08: 1 line; 09: 3 lines).

## 3. Files created by this migration (not copies)

| File | Purpose | SHA-256 at creation |
|---|---|---|
| `README.md` | RTC documentation index | `7A6B2815A540FEE1F4CEE9EF4D3449F4959EC82AF4BDB9CB2AFDC64A65B7327C` (ANIS-DOC-ORG-03; later updated by ANIS-DOC-ORG-03A, see §9) |
| `DOCUMENTATION-GOVERNANCE.md` | Owner decisions and policies | `2FB41B6352ECAE8ADC43E559A38572AD03C72F0798CE036CA7CD53B1E0D179E8` |
| `01-requirements/data/README.md` | Source and generator notes | `D38BE5D3F90498F7A55C6D8721F1E5447CDD668A87F99E4B1E80BF2404CCC129` |
| `MIGRATION-MANIFEST.md` | This manifest | (reported in the delivery report; a file cannot contain its own checksum) |

## 4. Excluded files (kept outside the repository)

| File (relative to EXT) | Size | SHA-256 | Reason |
|---|---:|---|---|
| `RTC-01-Revision-02-Source-Backup/stats.json` | 803 | `A7B2A3132EF6297047A1129BA403023CD88B3B93DCC5FA76D462EA2781EFCA72` | Generated output; reproducible (§5) |
| `RTC-01-Revision-02-Source-Backup/SOURCE-BACKUP-MANIFEST.md` | 4,193 | `BC04C92E4988EE5B383FC9C2866AF30DB561E405DFF9B962271E81939BE900EE` | External preservation record; contains full local paths |
| `ANIS-RTC-01-Review-Pack.zip` | 20,733 | `C6FD0DE828E521912F00731FFD7B5B674B46265CB5A3114F20396AFED0587A03` | Binary duplicate of archive/v0.1 |
| `ANIS-RTC-01-Review-Pack-v0.2.0.zip` | 38,037 | `5A7E9F9CB9B9DE951ADA808439912FC3BA592F2F37B9A426D29F28AF98220BBF` | Binary duplicate of revision 0.2.0 (pre-sanitization) |
| UAT automation scripts and evidence | — | — | Private UAT evidence (DOC-POL-11); out of scope |
| Temporary scratchpad copies | — | — | Superseded by the verified external source backup; not used |

## 5. Regeneration verification

The preserved scripts were inspected (standard library only; no network, database or application access) and run from a temporary copy outside the repository with an empty environment and bytecode writing disabled. The preserved scripts were not modified.

| Output | Compared with | Byte-equal | SHA-256 equal | Line endings |
|---|---|---|---|---|
| `02-ANIS-RTC-001-Requirements-Draft.md` | `01-requirements/ANIS-RTC-001.md` | Yes | Yes | LF, identical |
| `05-Requirements-Traceability-Matrix.md` | `01-requirements/ANIS-RTC-004-TRACEABILITY.md` | Yes | Yes | LF, identical |
| `06-Engineering-Findings-Disposition-Register.md` | `reviews/v0.2.0/06-…` | Yes | Yes | LF, identical |
| `stats.json` | external `stats.json` | Yes | Yes | CRLF (Windows default of json.dump), identical to the original |

Other differences: none. Counts from the regenerated statistics: **131** active requirements, **20** acceptance criteria, **11** retired IDs; identifiers unique; no dangling retired references; no unreferenced acceptance criteria. These counts verify the migration only; they do not approve the requirements.

## 6. Source packages and backups (verified unchanged)

| File (relative to EXT) | Size | SHA-256 |
|---|---:|---|
| `ANIS-RTC-01-Review-Pack.zip` | 20,733 | `C6FD0DE828E521912F00731FFD7B5B674B46265CB5A3114F20396AFED0587A03` |
| `ANIS-RTC-01-Review-Pack-v0.2.0.zip` | 38,037 | `5A7E9F9CB9B9DE951ADA808439912FC3BA592F2F37B9A426D29F28AF98220BBF` |
| `RTC-01-Revision-02-Source-Backup/SOURCE-BACKUP-MANIFEST.md` | 4,193 | `BC04C92E4988EE5B383FC9C2866AF30DB561E405DFF9B962271E81939BE900EE` |

Each ZIP entry was compared with its extracted folder copy before migration: 4 of 4 and 9 of 9 identical.

## 7. Missing sources and outstanding findings

| ID | Item | State |
|---|---|---|
| MIG-F01 | RTC-00 assessment report (`00-assessment/RTC-00-ASSESSMENT.md`) | **Closed by ANIS-DOC-ORG-03A:** migrated as a path-sanitized copy (see §9) |
| MIG-F02 | ANIS-RTC Owner Requirements Baseline v1.0 | **Missing Source — Awaiting Owner Delivery** |
| MIG-F03 | Approved wording of RTC-DEV/ENC/ADM/CMP/OUT/OPS | Evidence gaps EG-01 to EG-06 (candidate wording in ANIS-RTC-001) |
| MIG-F04 | SRS pages 11–18 visual verification | RTC-F05 PARTIAL |
| MIG-F05 | Proposed ID ANIS-RTC-004 for the traceability matrix | Not approved by the file name |
| MIG-F06 | RTC documents, ANIS-CR-004 and DOC-DEC-001..003 not in the official registers | Register integration pending separate authorization |
| MIG-F07 | Internal cross-references use package file names | Resolved through README §5; documents not rewritten |
| MIG-F08 | Regeneration isolation | Regeneration was executed in a temporary environment using inspected scripts without network calls. OS-level network isolation was not enforced. Byte-for-byte regeneration verification passed, but enforced network isolation was not verified. (Open; added by ANIS-DOC-ORG-03A) |

## 8. Rollback list (DOC-POL-15)

Remove only these files, individually, then the empty directories they leave, deepest first. No recursive deletion.

- `docs/rtc/01-requirements/data/reqdata.py`
- `docs/rtc/01-requirements/data/gen.py`
- `docs/rtc/01-requirements/data/gen06.py`
- `docs/rtc/01-requirements/archive/v0.1/01-RTC-00-Corrections-Report.md`
- `docs/rtc/01-requirements/archive/v0.1/02-ANIS-RTC-001-Requirements-Draft.md`
- `docs/rtc/01-requirements/archive/v0.1/03-ANIS-CR-004-Draft.md`
- `docs/rtc/01-requirements/archive/v0.1/04-ANIS-RTC-Decision-Matrix-Draft.md`
- `docs/rtc/00-assessment/RTC-00-CORRECTIONS-REPORT.md`
- `docs/rtc/01-requirements/ANIS-RTC-001.md`
- `docs/rtc/01-requirements/ANIS-CR-004-DRAFT.md`
- `docs/rtc/01-requirements/RTC-DECISION-MATRIX.md`
- `docs/rtc/01-requirements/ANIS-RTC-004-TRACEABILITY.md`
- `docs/rtc/01-requirements/reviews/v0.2.0/06-Engineering-Findings-Disposition-Register.md`
- `docs/rtc/01-requirements/reviews/v0.2.0/07-Pending-Association-and-Legal-Approvals-Register.md`
- `docs/rtc/01-requirements/reviews/v0.2.0/08-Revision-Change-Log.md`
- `docs/rtc/01-requirements/reviews/v0.2.0/09-Revision-Validation-Report.md`
- `docs/rtc/README.md`
- `docs/rtc/DOCUMENTATION-GOVERNANCE.md`
- `docs/rtc/MIGRATION-MANIFEST.md`
- `docs/rtc/01-requirements/data/README.md`
- `docs/rtc/00-assessment/RTC-00-ASSESSMENT.md` (ANIS-DOC-ORG-03A)
- `docs/rtc/00-assessment/RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md` (ANIS-DOC-ORG-03A)

Directories created: `docs/rtc/`, `docs/rtc/00-assessment/`, `docs/rtc/01-requirements/`, `docs/rtc/01-requirements/data/`, `docs/rtc/01-requirements/archive/`, `docs/rtc/01-requirements/archive/v0.1/`, `docs/rtc/01-requirements/reviews/`, `docs/rtc/01-requirements/reviews/v0.2.0/`.

## 9. ANIS-DOC-ORG-03A — Missing source completion (2026-12-05)

Authority: owner authorization «ANIS-DOC-ORG-03A — Missing Source Completion», including narrowly scoped sanitization of absolute local paths in the RTC-00 assessment. Nothing staged or committed.

### 9.1 Recovered sources and provenance
| Record | Provenance | Size | SHA-256 |
|---|---|---:|---|
| RTC-00 assessment (exact text) | The assistant's RTC-00 report as delivered on 2026-12-04 (single message in the session record), extracted verbatim to the external ANIS-DOC-ORG-03 evidence folder as `rtc00-extracted.md`; re-verified equal to the session record | 18,617 | `34882D8536DA53660FD597726468F9187A7F396D8EEA76B7D61205085C65C11F` |
| Owner conditional acceptance (session record text) | Owner message «ANIS-RTC — RTC-00 Conditional Acceptance & RTC-01 Authorization», 2026-12-04T23:49:50Z | 8,110 | `399612055F7C153E845700D89A6C0E6DA479AE8E4D49DD9C062582B5150C1820` |
| Owner conditional acceptance (external evidence copy `rtc00-owner-conditional-acceptance.txt`) | Same text; differs from the session record only by CRLF line endings introduced when the evidence copy was written in ANIS-DOC-ORG-03. Left unchanged | 8,315 | `38C924FE95926C2B1B41FE916FB2932DF1BE92CD7EB9EB2BED691F836CBC9401` |

Evidence limitation: the RTC-00 assessment had no version number or status line of its own. Its status comes from the owner acceptance record: accepted **in principle, with corrections** (RTC-F01 to F07, carried in the Corrections Report). Some statements were later corrected (e.g. RTC-F05 on the SRS); the assessment itself was not edited to reflect that.

### 9.2 Migrated files
| Destination (relative to `docs/rtc/`) | Action | Original size | Destination size | Original SHA-256 | Destination SHA-256 | Integrity |
|---|---|---:|---:|---|---|---|
| `00-assessment/RTC-00-ASSESSMENT.md` | Sanitized copy (S-05, S-06) | 18,617 | 18,543 | `34882D8536DA53660FD597726468F9187A7F396D8EEA76B7D61205085C65C11F` | `E1FCFE648C1C535D2B8D26B938DD9C43B71CF5280DD355F2999DFA8AB0BC4E1D` | PASS: only line 190 changed |
| `00-assessment/RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md` | Preserved record (T-01) | 8,110 | 8,053 | `399612055F7C153E845700D89A6C0E6DA479AE8E4D49DD9C062582B5150C1820` | `628E1FEF63ADF42AD6BD173798BBDF448837D36E7B7B84217BC38155810B8438` | PASS: message body byte-identical |

### 9.3 Changes
| ID | File | Line | Reason | Replacement / change |
|---|---|---:|---|---|
| S-05 | `RTC-00-ASSESSMENT.md` | 190 | absolute local path | `<temporary session scratchpad>\scope-v0.5.txt` |
| S-06 | `RTC-00-ASSESSMENT.md` | 190 | absolute local path | `<temporary session scratchpad>\srs.txt` |
| T-01 | `RTC-00-OWNER-CONDITIONAL-ACCEPTANCE.md` | — | chat transport wrapper | Removed two leading blank lines and the opening and closing paste tags; added one final newline. The owner's text between the tags is unchanged |

The two scratch extraction files named on line 190 no longer form part of any record; they were temporary working files.

### 9.4 Owner requirements baseline
`ANIS-RTC-Owner-Requirements-Baseline-v1.0.md` was not provided and was not found locally. **MIG-F02 remains open.** No file or placeholder was created and `01-requirements/baselines/` does not exist.

## 10. ANIS-DOC-ORG-04 — Central register integration (2026-12-05)

Authority: DOC-DEC-007 to DOC-DEC-010. Nothing staged or committed (DOC-DEC-010). The checksum records in §1 to §9 are historical and were **not changed**. Values below supersede them only for the files named.

### 10.1 Modified RTC documentation
| File | Checksum before ORG-04 | Checksum after ORG-04 | Change |
|---|---|---|---|
| `README.md` | `030CC54F1AA52A20ED08C48BB291434A0838F15EB473509CB2095B2315CA57E9` | `0B590C01B384E92F40FB685C65A3F5086AEDC5F7E3B0B05C7DE46167038043E0` | Register status, directory map, ANIS-RTC-004 note, related documents; new §11 (identities, registration status, findings) |
| `DOCUMENTATION-GOVERNANCE.md` | `2FB41B6352ECAE8ADC43E559A38572AD03C72F0798CE036CA7CD53B1E0D179E8` | `B02290ABC4ADCDB0C72D2DB5E33BD60E84935A6B9ADC146F012B99F9E76E56DE` | DOC-DEC-004 to 006 (unverified) and 007 to 010; closure and Git status; DOC-POL-01 to 15 unchanged |
| `MIGRATION-MANIFEST.md` (this file) | `E6BE576219A9D4904698B62FFC2E5D591C3B6DCD8A96CF77D1B6D0C4CBF3F58B` | **Scope:** a file cannot record its own checksum. The final value is in `REGISTER-INTEGRATION-REPORT.md` §7 and in the external evidence | §10 added; MIG-F05 and MIG-F06 dispositions below |

### 10.2 Newly created file
- `REGISTER-INTEGRATION-REPORT.md`. Its checksum is recorded in the external evidence only, since it reports this manifest's final checksum.

### 10.3 Registration results
- `DOCUMENT-REGISTER.md` 0.5.22 → 0.6.0: new §5 with DR-17 to DR-24; a missing-source row in §3; DR-09 history.
- `CHANGE-REQUESTS.md` 0.3.1 → 0.4.0: ANIS-CR-004 (Proposed) and §2.1.
- `DECISION-LOG.md` 0.15.10 → 0.16.0: §10.15 (DOC-DEC) and §10.16 (RTC-DEC-01 to 16 pointers); statistics updated.
- Details: [REGISTER-INTEGRATION-REPORT.md](REGISTER-INTEGRATION-REPORT.md).

### 10.4 Historical checksum preservation
- **Unchanged and re-verified:**
  - the 16 artifacts migrated in ANIS-DOC-ORG-03 (§1);
  - the 2 RTC-00 records from ANIS-DOC-ORG-03A (§9.2);
  - `01-requirements/data/README.md`.
- No generated requirement, acceptance criterion or candidate statement was modified.

### 10.5 Outstanding findings after ORG-04
| ID | Disposition |
|---|---|
| MIG-F01 | Closed — RTC-00 assessment preserved |
| MIG-F02 | **Open** — Owner Requirements Baseline v1.0 missing |
| MIG-F03 | Open — candidate wording EG-01 to EG-06 |
| MIG-F04 | Partial — RTC-F05 SRS visual verification |
| MIG-F05 | **Closed** — ANIS-RTC-004 identity verified: owner-named in the RTC-00 conditional acceptance, consistent with the companion-document pattern (ANIS-SERVICES-003-TRACEABILITY), no conflict; registered as DR-20 |
| MIG-F06 | **Closed** — central register integration verified (REGISTER-INTEGRATION-REPORT §8) |
| MIG-F07 | Mitigated — README §5 mapping; internal textual references remain for a later revision |
| MIG-F08 | Open — enforced OS-level network isolation was not verified during regeneration |
| ORG-04-F01 | Open (new) — DOC-DEC-004 to 006 have no source in the available evidence |


## 11. ANIS-DOC-ORG-05A — Final documentation corrections (2026-12-05)

Authority: DOC-DEC-013 (execute ORG-05A only). Nothing staged or committed (DOC-DEC-010). The checksum records in §1 to §10 are historical and were **not changed**. Values below supersede them only for the files named.

### 11.1 Modified files
| File | Checksum before ORG-05A | Checksum after ORG-05A | Change |
|---|---|---|---|
| `../00-governance/DECISION-LOG.md` | `CD215F304E8DB614844CEABC5433488B243911D6298C01FADDE8869DEEE9AB6D` | `A85EA677F7AA39C6461E231FB653DC2CB4975B12131D6F0783AC9CFF2CF38C74` | 0.16.0 → 0.16.1: DOC-DEC-004 to 006 replaced with the explicit owner approvals; DOC-DEC-011 to 013 added; A2 134 → 140 |
| `DOCUMENTATION-GOVERNANCE.md` | `B02290ABC4ADCDB0C72D2DB5E33BD60E84935A6B9ADC146F012B99F9E76E56DE` | `990994FFAC72B45CA1A50C2BF73CD0A94F10C695307530476D73B3F920F27FAC` | §1: the six decisions, no-backdating note, stage status |
| `README.md` | `0B590C01B384E92F40FB685C65A3F5086AEDC5F7E3B0B05C7DE46167038043E0` | `3DC585B321B453C07C78DBED55A9D1E0C3564CF30C3DFF368F1ABBF3A9D93A60` | Header; §11 marked historical; new §12 |
| `REGISTER-INTEGRATION-REPORT.md` | `575002E91B0C0104A5B07B7BC1B5B742C9D7CA545BA2B8AC705E071783820A92` | External evidence only | Status notes; new §10 |
| `MIGRATION-MANIFEST.md` (this file) | `D1F566052BD825C3425EA5E51ABF32621CD0042910BFDF4D87AE66371ED0A757` | External evidence only | §11 added |

**No circular checksums:** this manifest and the integration report record only each other's pre-ORG-05A values. Their final values are kept in the external verification evidence.

### 11.2 Not modified
- `DOCUMENT-REGISTER.md` and `CHANGE-REQUESTS.md`.
- The 16 artifacts migrated in ANIS-DOC-ORG-03, the 2 RTC-00 records, `01-requirements/data/README.md` and the structured source and generator scripts.
- The 16 RTC study decisions (DECISION-LOG §10.16), the RTC requirements and the acceptance criteria.

### 11.3 Decision records and stage status
- **Decision records:** DOC-DEC-004, 005, 006, 011, 012 and 013 were approved explicitly by the owner on 2026-12-05 and are recorded as A2 documentation decisions. They are not backdated. Details: [REGISTER-INTEGRATION-REPORT.md](REGISTER-INTEGRATION-REPORT.md) §10.
- **ORG-04:** accepted (DOC-DEC-011), with closure conditional on these corrections.
- **ORG-05A:** complete and pending owner review.
- **ORG-05B and ORG-05C:** pending separate authorization.

### 11.4 Findings after ORG-05A
| ID | Disposition |
|---|---|
| MIG-F01 | Closed |
| MIG-F02 | **Open** — Owner Requirements Baseline v1.0 missing |
| MIG-F03 | Open — candidate wording EG-01 to EG-06 |
| MIG-F04 | Partial — RTC-F05 SRS visual verification |
| MIG-F05 | Closed |
| MIG-F06 | Closed |
| MIG-F07 | Mitigated — internal references remain for a later revision |
| MIG-F08 | Open — enforced OS-level network isolation was not verified |
| ORG-04-F01 | **Closed by ANIS-DOC-ORG-05A** — all six decision records verified |

## 12. ANIS-DOC-ORG-05B — Owner closure decisions and Git isolation review (2026-12-05)

Authority: DOC-DEC-017 (execute ORG-05B only). Nothing staged or committed; the real Git index is not modified (DOC-DEC-016, 017). The checksum records in §1 to §11 are historical and were **not changed**.

### 12.1 Modified files (working-tree scope)
| File | Checksum before ORG-05B | Checksum after ORG-05B | Change |
|---|---|---|---|
| `../00-governance/DECISION-LOG.md` | `A85EA677F7AA39C6461E231FB653DC2CB4975B12131D6F0783AC9CFF2CF38C74` | `BF87B7DA5A912FEFF79B840BC8DA4BBD5B411DB28F9820447AA39FF348189B68` | 0.16.1 → 0.16.2: DOC-DEC-014 to 017 added; A2 140 → 144 |
| `DOCUMENTATION-GOVERNANCE.md` | `990994FFAC72B45CA1A50C2BF73CD0A94F10C695307530476D73B3F920F27FAC` | `C24B5E8D60C2CEE2584E508BC66A975C85FB2A34782AA8CF9E343FC21DC61A8B` | §1: DOC-DEC-014 to 017, stage status, scope note |
| `README.md` | `3DC585B321B453C07C78DBED55A9D1E0C3564CF30C3DFF368F1ABBF3A9D93A60` | `41C1DB3794FB6F64E5F6B5C05779AD2A0F567DC523022F7BF14CE789B289FB4C` | Header; §12 marked historical; new §13 |
| `REGISTER-INTEGRATION-REPORT.md` | `074FBA02D08653984C78D3CF6E6F567A5F63654C2725668940E4D0CF7E34B714` | External evidence only | Status closed; new §11 |
| `MIGRATION-MANIFEST.md` (this file) | `22CD5846F820754A6D72B259E0BBD08F2BEA2BED90204B77F7EEEFCBCE32427F` | External evidence only | §12 added |

### 12.2 Checksum scopes
- **Working-tree scope:** all checksums in §1 to §12 of this manifest.
- **Candidate scope:** an isolated commit candidate (DOC-DEC-016) contains the shared registers without the other uncommitted, non-RTC changes, so its register files have different versions, checksums and decision counts. Candidate-scope values are kept in the external verification evidence only. They do not replace, and are not presented as, the original migration checksums.

### 12.3 Stage status
- ORG-04: **closed** (DOC-DEC-014). ORG-05A: **closed** (DOC-DEC-015).
- ORG-05B: executed under DOC-DEC-017; pending owner review, not accepted.
- ORG-05C: not started; pending separate authorization.

### 12.4 Findings
Unchanged from §11.4: MIG-F02, F03 and F08 open; MIG-F04 partial; MIG-F07 mitigated; MIG-F01, F05, F06 and ORG-04-F01 closed.
