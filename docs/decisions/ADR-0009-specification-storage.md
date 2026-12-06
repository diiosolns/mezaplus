# ADR-0009: Specification storage

**Status:** Accepted — owner decided to keep the SRS out of the public repository (Phase 02 decision 12, 2026-12-06).

## Context
The owner permitted storing the SRS in `docs/specifications/`. During bootstrap the GitHub repository
`diiosolns/mezaplus` was found to be **public**. The SRS contains commercial projections (revenue, pricing).

## Decision
The PDF is **not committed**; `docs/specifications/README.md` records title, version 1.0, date 03 Dec 2026 and that
the owner holds the document. It will be committed only if the owner confirms after being told the repo is public
(or makes the repository private).
