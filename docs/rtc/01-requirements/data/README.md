# RTC-01 Structured Source and Generators

| Field | Value |
|---|---|
| Path | `docs/rtc/01-requirements/data/README.md` |
| Source revision | RTC-01 v0.2.0 |
| Status | Preserved source. Preserving it does not approve the requirements |

## Files
| File | Role | SHA-256 |
|---|---|---|
| `reqdata.py` | Structured data: requirements, acceptance criteria, decision and finding lists. Pure data plus one helper function; no imports | `A0D8985936A47E80F7550AC3CC51F0DB085B64FEAD58B5D0ECD8D79273DF49B0` |
| `gen.py` | Generates `02-ANIS-RTC-001-Requirements-Draft.md`, `05-Requirements-Traceability-Matrix.md` and `stats.json`. Standard library only | `0F51C39ABCC8097081CBAFB714A7B03D7E8DA63FEFF16B331BA8FF42C678A31C` |
| `gen06.py` | Generates `06-Engineering-Findings-Disposition-Register.md`. The disposition text is inside the script; requirement links come from `reqdata.py` | `E8B89139AFC64D62B4C9EC4D372B81FCADB6FC67766BCA7ECC26422321121F56` |

The files are byte-identical to the external source backup. `stats.json` stays outside the repository because it is generated output.

## Generated files and their repository names
| Generator output name | Repository document |
|---|---|
| `02-ANIS-RTC-001-Requirements-Draft.md` | [`../ANIS-RTC-001.md`](../ANIS-RTC-001.md) |
| `05-Requirements-Traceability-Matrix.md` | [`../ANIS-RTC-004-TRACEABILITY.md`](../ANIS-RTC-004-TRACEABILITY.md) |
| `06-Engineering-Findings-Disposition-Register.md` | [`../reviews/v0.2.0/06-Engineering-Findings-Disposition-Register.md`](../reviews/v0.2.0/06-Engineering-Findings-Disposition-Register.md) |

The generators write the package file names. After regenerating, compare the outputs with the repository documents; do not overwrite those documents in place.

## Regenerating (for verification)
Run the scripts from a temporary copy, outside the repository, so that no `__pycache__` or output is written into `docs/`:

```text
python -I -B gen.py   <folder containing reqdata.py> <output folder> <output folder>/stats.json
python -I -B gen06.py <folder containing reqdata.py> <output folder>
```

- The scripts take every path as an argument and contain no hard-coded locations.
- They do no network, database or application access.
- **Verified 2026-12-05 (ANIS-DOC-ORG-03):** the outputs were byte-identical to the 0.2.0 package files, including `stats.json`.

## Rules
- **DOC-POL-08:** change `reqdata.py` or a generator, regenerate, and commit the source and the generated documents together. Never edit documents 02, 05 or 06 by hand.
- Documents 01, 03, 04, 07, 08 and 09 are written by hand and refer to the generated ones. Review them whenever the source changes.
