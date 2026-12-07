# ANIS-RTC — RTC-01 Revision Change Log (0.2.1 → 0.2.2)

| Field | Value |
|---|---|
| From | Revision 0.2.1, committed in `cc1508a` (study baseline accepted by the owner on 2026-12-06). Its review documents stay in `../v0.2.1/` |
| To | Revision 0.2.2 |
| Date | 2026-12-07 |
| Trigger | Owner instruction «ANIS RTC-04 PoC — Security Remediation and Final Verification» §10: synchronize the requirements baseline with RTC-DEC-07 revision of 2026-12-06 («ANIS RTC PoC — Session Extension») |
| Authorization | Documentation synchronization only. **No new business policy, no RTC implementation in ANIS, no procurement, no deployment** |
| Owner acceptance | The owner accepted 0.2.1 as the study baseline. The regenerated 0.2.2 documents have **not** been separately accepted |

## 1. Documents
| Document | 0.2.1 | 0.2.2 | How |
|---|---|---|---|
| `data/reqdata.py` | 0.2.1 source | New field `c22`; RTC-EXT group (14 rows); six rows and two acceptance criteria reworded to the effective session end; RTC-AC-21; RTC-DEC-07 status text | Edited (authoritative source) |
| `data/gen.py` | Writes baseline v1.0 | Version 0.2.2; RTC-EXT section; column "0.2.2"; third wording status; writes baseline **v1.1** with §3A; reconciliation assertion extended | Edited |
| `data/gen06.py` | Register 0.2.1 | Register 0.2.2: RTC-F10 text follows the revised decision; note on the relation to the RTC-04 proof of concept | Edited |
| `ANIS-RTC-001.md` | 0.2.1 | 0.2.2 | Generated |
| `ANIS-RTC-004-TRACEABILITY.md` | 0.2.1 | 0.2.2 | Generated |
| `ANIS-RTC-Owner-Requirements-Baseline-v1.1.md` | — | New | Generated |
| `ANIS-RTC-Owner-Requirements-Baseline-v1.0.md` | 1.0 | **Unchanged**, kept as history | Not touched |
| `reviews/v0.2.2/06-Engineering-Findings-Disposition-Register.md` | `../v0.2.1/06…` | New file; the 0.2.1 register is unchanged | Generated |
| `RTC-DECISION-MATRIX.md` | 0.2.1 + §3 | §3.2 maps each rule to its requirement identifier; §3.4 records that the amendments are now incorporated | Edited by hand |
| `reviews/v0.2.1/07-Pending-Association-and-Legal-Approvals-Register.md` | Living register | AQ-RTC-04 refers to RTC-EXT-01 to 14 | Edited by hand; stays in place because other documents link to it |

## 2. Requirement changes
| Item | Change | Reason |
|---|---|---|
| RTC-EXT-01 to RTC-EXT-14 | **New.** One row per owner rule EXT-R01 to EXT-R14, same order, same meaning. Release R1, priority M, decision RTC-DEC-07, finding RTC-F10, acceptance RTC-AC-21, external approval AQ-RTC-04 | Stable identifiers and verification methods for the approved extension rules |
| RTC-FR-09 | «only until `ends_at`» → «only until the effective session end» | Decision Matrix §3.4 |
| RTC-FR-10 | Terminates at the effective session end; «extension deferred» removed; no grace and no rejoin kept | Decision Matrix §3.4 |
| RTC-FR-19 | Warnings before the effective session end; countdown follows an extension | Decision Matrix §3.4 |
| RTC-NFR-13 | Server time also authoritative for the extension window and the effective end | Decision Matrix §3.4 |
| RTC-BR-01 | Media until the effective session end | Decision Matrix §3.4 |
| RTC-BR-03 | Access ends at the effective session end; «extension deferred» replaced by the controlled extension | Decision Matrix §3.4 |
| RTC-AC-03, RTC-AC-06 | «`ends_at`» → effective session end | Follow the rows above |
| RTC-AC-21 | **New** acceptance criterion for the extension rules | Acceptance coverage for RTC-EXT |
| RTC-FR-11, RTC-FR-12 | Unchanged (administrative termination overrides an extension: RTC-EXT-11) | — |

Nothing was removed, retired, renumbered or weakened. No priority, release or acceptance link was lowered or lost. The 78 owner-adopted rows are byte-for-byte the same wording.

## 3. Counts
| Item | 0.2.1 | 0.2.2 |
|---|---:|---:|
| Active requirements | 135 | 149 |
| — owner-adopted wording (2026-12-06) | 78 | 78 |
| — owner-approved extension rules (RTC-EXT) | 0 | 14 |
| — draft wording | 57 | 57 |
| Retired identifiers | 11 | 11 |
| Acceptance criteria | 20 | 21 |
| Release R1 rows | 88 | 102 |
| Priority M rows | 105 | 119 |

## 4. Not changed by this revision
- Security behaviour found in the RTC-04 proof of concept (token replay, explicit revocation, independent deadline enforcement, the automatic-room-creation guard) is **not** turned into new requirement rows here. Existing rows already state the obligations (RTC-SEC-02, SEC-04, SEC-05, SEC-06, SEC-15, FR-12, AC-19). The PoC results and the design consequences are in `../../../04-proof-of-concept/`. Adding or sharpening requirement rows from them is an owner decision.
- Association, legal and financial approvals: unchanged and pending.
