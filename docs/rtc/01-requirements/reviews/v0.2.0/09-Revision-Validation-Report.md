# ANIS-RTC — RTC-01 Revision 0.2.0 Validation Report

| Field | Value |
|---|---|
| Status | Revised Draft — Pending Independent Review & Owner Acceptance |
| Date | 2026-12-05 |
| Nature | Self-check by the drafting author. **It is not an independent review and not owner acceptance.** |
| Method | Document review against the consolidated revision. Files 02 and 05 come from one structured data set, so automated consistency checks were run on it; file 06 uses the same data. |

## 1. Section 9 checklist
| # | Check | Result | Evidence |
|---|---|---|---|
| 1 | All 16 owner decisions recorded accurately | PASS (self-check) | Decision Matrix 04: options CB, C, AB, AB, B, A, B+, B, D, A, D, D, B+, B, B, C and the stated conditions |
| 2 | DEC-09 deferred | PASS | 04, row DEC-09; RTC-PRV-02; LQ-RTC-01 |
| 3 | DEC-11 and DEC-12 partially deferred | PASS | DEC-11 "Partially deferred" (model choice to RTC-03); DEC-12 "Security baseline approved; E2EE deferred" |
| 4 | DEC-16 authorizes no spending | PASS | 04, row DEC-16; CR-004 §7, §11; AQ-RTC-10 |
| 5 | RTC-F01 to F32 all dispositioned | PASS | Register 06: 31 "Addressed in documentation", 1 "Partial" (F05); 0 verified at implementation level |
| 6 | Pending association and legal approvals kept | PASS | Register 07: 12 AQ, 6 LQ, 7 OQ, none answered; statuses in 02 carry "+A" / "+L" / P-ASSOC / P-LEGAL |
| 7 | Recording is not a first-release requirement | PASS | All recording items are FUT or COND; automated check: no FUT item has priority M |
| 8 | Extra participants are not a first-release requirement | PASS | RTC-CMP group: exactly 2 in R1; companions FUT; DEC-14 |
| 9 | MVP and LNK unchanged | PASS | No requirement modifies `Booking::acceptsMeetingLink()` or LNK timing; AC-07 requires LNK UAT-01 to UAT-10 unaffected; no code touched |
| 10 | Traceability complete | PASS | Automated checks, §2 |
| 11 | No contradictions | PASS (self-check) | Phrase scan, §3; "Carried by" lists in 01 aligned with RTM §4; Decision Matrix requirement column aligned with RTM §3 |
| 12 | No claims of implementation | PASS | Every RTM row "Not verified"; every document states documentation only |
| 13 | No repository files modified | PASS | §5 |

## 2. Automated consistency checks (requirements data set)
| Check | Result |
|---|---|
| Active requirements | 131 (FR 19, NFR 9, BR 10, SEC 12, PRV 7, DEV 12, ENC 12, ADM 14, CMP 12, OUT 12, OPS 12) |
| Superseded identifiers | 11, every replacement ID exists (0 dangling) |
| Acceptance criteria | 20; 0 unreferenced; 0 unknown references |
| Identifiers unique | Yes |
| Decisions with no requirement | 0 of 16 |
| Findings with no requirement or document | 0 of 32 (F05, F27, F28, F29 are document-level) |
| FUT items with priority M | 0 |
| First-release items without an AC that need a test | 0 |
| First-release items without an AC, verified by review | 5: RTC-BR-08 (DR; AR), RTC-PRV-08 (LR), RTC-ENC-03 (DR), RTC-ENC-05 (DR; AT if E2EE is adopted), RTC-ENC-12 (DR). This is intended: each is a policy, notice or documentation item. |
| Candidate-wording items | 74 |

## 3. Phrase scan
The revised files were searched for: "30-second" / "30 s", "grace", "approved for implementation", "implemented", "verified".

- **Remaining hits:**
  - 0.1 history lines in file 01;
  - negations such as "no grace", "not approved for implementation" and "no 30 s SLA";
  - requirement text that describes required future verification, e.g. "verified compatibility matrix is published after testing".
- **Result:** no hit claims approval, implementation or test results.

## 4. Evidence gaps
| ID | Gap | Treatment |
|---|---|---|
| EG-01 | Approved wording of RTC-DEV-01..12 not available in this workspace | Candidate wording drafted from the decision bullets; marked in 02; OQ-RTC-06 |
| EG-02 | Approved wording of RTC-ENC-01..12 not available | Same |
| EG-03 | Approved wording of RTC-ADM-01..14 not available | Same |
| EG-04 | Approved wording of RTC-CMP-01..12 not available | Same |
| EG-05 | Approved wording of RTC-OUT-01..12 not available | Same |
| EG-06 | Approved wording of RTC-OPS-01..12 not available | Same |
| RTC-F05 | Original SRS pages 11–18 not visually verified | Stays **PARTIAL** |

The candidate wording was not reconstructed as verbatim text, and approval is not claimed for it.

## 5. Non-interference and preservation
**0.1 originals: byte-identical to the recorded hashes.**

| File | SHA-256 |
|---|---|
| `RTC-01/01-RTC-00-Corrections-Report.md` | `2864D53E97A1395B3E352A5FAB1857626CEA7EC9C23F14DB5C75CD36C857B1B0` |
| `RTC-01/02-ANIS-RTC-001-Requirements-Draft.md` | `8D31500D67FC00909711493A3056788A765A20EF9B7FF0016E5DFF5CBFF1483A` |
| `RTC-01/03-ANIS-CR-004-Draft.md` | `1D1436937A98F204D0C79EF0EB410572B6CC2E224B6745F4A75342005557F388` |
| `RTC-01/04-ANIS-RTC-Decision-Matrix-Draft.md` | `D89FDB6899D5AAF1E3197DA9A1C3842B42BC057F8D62741D65C4E0317F4A9745` |
| `ANIS-RTC-01-Review-Pack.zip` | `C6FD0DE828E521912F00731FFD7B5B674B46265CB5A3114F20396AFED0587A03` |

**Repository** (ANIS project repository)
- `git status --short` still lists the same 33 entries as at the start of the session: 27 modified, 6 untracked.
- This revision wrote only to `<external drafts folder>\RTC-01-Revision-02\` and a scratchpad.
- Nothing was committed, pushed or deployed.
- No official document or register was edited.

**Not touched**
- UAT-03 booking [UAT-03 booking reference], the scheduled tasks "ANIS UAT-03 PhaseB" and "PhaseC", and the automation scripts.
- The Demo server, the local `anis` database and `.env`.

**Not done**
- No RTC SDK or package installed.
- No provider, server or subscription selected.
- RTC-02 and RTC-03 not started.

## 6. Remaining blockers before owner acceptance
1. Independent review of this package.
2. Owner confirmation or replacement of the candidate wording (EG-01 to EG-06).
3. RTC-F05 visual verification.
4. Association approval of CR-004 (AQ-RTC-01) before any implementation.
5. Legal opinion on residency (LQ-RTC-01) before RTC-03 can narrow providers.
