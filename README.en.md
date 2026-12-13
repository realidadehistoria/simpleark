# Simple ARK (PubID) — OMP 3.5.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-0969da?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a?style=for-the-badge)](./README.pt-BR.md)

**Plugin for minting, managing and resolving persistent ARK identifiers in Open Monograph Press (OMP).**

Developed by Ismael Cáceres-Correa within the framework of Sociedad Realidad e Historia, Concepción, Chile.

## Overview

Simple ARK (PubID) enables scholarly publishers to manage ARK (Archival Resource Key) identifiers for books, chapters and publication versions directly in OMP. The project promotes technological justice, publishing autonomy and interoperability by providing accessible persistent identification infrastructure for publishers with limited financial and technical resources.

The plugin operates independently and supports API integration with the standalone Simple ARK application.

## Versions and test environment

| Plugin | OMP | PHP |
|---|---|---|
| 2.0.0.0 | 3.5.0-5 | 8.4 |
| 2.0.0.0 | 3.5.0-6 | 8.4 |
| 2.0.0.0 | 3.5.0-7 | 8.4 |

## Installation and configuration

1. Download the installable package from the [OMP 3.5.x release](https://github.com/realidadehistoria/simpleark/releases/tag/omp-3.5-v2.0.0.0).
2. Install it through the OMP plugin administration interface and enable it for the relevant press. The plugin directory is `plugins/pubIds/simplearkpubid/`.
3. Configure the NAAN, assignment mode, shoulders and base resolver URL (NMA).
4. Enable ARK assignment for books and chapters according to the press's needs.
5. If using an external resolver, configure the appropriate delegation and verify identifier resolution.

A NAAN can be requested free of charge through the [ARK Alliance](https://arks.org/). The default base resolver URL is `https://n2t.net/`.

Back up the database and files before upgrading an installation. Development installations with a recorded version higher than 2.0.0.0 require controlled normalization of the version record while preserving settings and assigned ARKs.

## Technical features

### Minting and management

- Independent ARKs for books, chapters and their publication versions.
- Manual assignment, local minting and API-based minting.
- Sequential alphanumeric or numeric generation, and random generation with check characters.
- Separate shoulders for books and chapters in each series, including books outside a series.
- Individual and bulk assignment, reassignment and removal.
- Installation-wide uniqueness checks using database locks.
- Detection of conflicts between pre-existing ARKs without changing their assignments.
- Independent configuration for each press and storage through `pub-id::ark` in native OMP metadata.

### Resolution

- Integrated local resolver and service status page.
- Compatibility with N2T, ARK-CAICYT and delegated resolution through Simple ARK.
- Hyphen equivalence in ARK names, preserving qualifier and inflection syntax and stored values.
- Language, format and version qualifiers; chapter version identification through `source_chapter_id`.
- Resolution of local book and chapter representations and remote formats associated with books.
- Public visibility checks and isolation between presses.

| Suffix or inflection | Function |
|---|---|
| `.pdf`, `.xml`, `.html` | Representation in a specific format |
| `.es`, `.en`, `.pt` | Language selection |
| `.es.pdf` | Combined language and format selection |
| `.1`, `.current`, `.latest`, `.first`, `.previous`, `.next` | Version selection |
| `?`, `?erc` | Electronic Resource Citation (ERC) |
| `??`, `?erc-support` | ERC and information about the NAAN's persistence commitment |
| `?info`, `?cite` | Descriptive and bibliographic information |
| `?formats`, `?languages`, `?versions` | Format, language and version inventories |
| `?partof` | Relationship to the corresponding book or series |
| `?all` | Inventory of information and representations |

Qualifier availability depends on the resources and metadata recorded in OMP. For ERC requests through external resolvers, the explicit forms `?erc` and `?erc-support` are recommended.

### Citation and content negotiation

Integration with Citation Style Language (CSL) supports the inclusion of ARKs, or ARKs and DOIs, in bibliographic citations. The `?info` service retrieves metadata for the book or chapter and the corresponding version.

| Format | HTTP media type |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

Formats can be requested through the `Accept` header or the `format` parameter (e.g., `?info&format=csl-json`). Explicit selection takes precedence; negotiation takes `q` values into account and uses `Vary: Accept`. Requests for unavailable formats return HTTP 406.

The `SimpleARK::info` hook (contract version 1) allows other PKP plugins to extend HTML and JSON responses with additional public information. See [INFO-EXTENSION-HOOK.md](INFO-EXTENSION-HOOK.md).

### APIs and portability

- **Simple ARK API:** connection to the standalone application for minting identifiers and synchronizing bindings.
- **PubID API:** access from external services, including JATS Studio, to request ARKs for books and chapters through HTTPS and press-specific authentication tokens.
- **TSV export:** a bindings file with three columns: ARK, binding type (`z OMP`) and canonical URL. It supports record preservation and import into Simple ARK. Review record visibility before sharing the file or importing it into a public resolver.

In some OMP 3.5.x configurations, the PubID API URL must include the context's language segment (e.g., `/en/simpleark/api`).

### Interface

The interface is available in Spanish, English, Portuguese, Brazilian Portuguese, French and Arabic. It includes an optional public help block on advanced ARK use, visible in themes and pages that display the native OMP sidebar.

## Authorship and licensing

**Author, developer and copyright holder of the original code:** Ismael Cáceres-Correa.

**Organization:** Sociedad Realidad e Historia, Concepción, Chile.

The original code is distributed under the GNU Affero General Public License version 3 (AGPL-3.0-only). Third-party components retain their respective licenses. See [LICENSE](LICENSE), [LICENSING.md](LICENSING.md) and [ATTRIBUTION.md](ATTRIBUTION.md).

## Resources

- [Simple ARK project](https://github.com/realidadehistoria/simpleark)
- [Simple ARK — standalone application](https://github.com/realidadehistoria/simpleark/tree/simpleark-php)
- [Open Monograph Press](https://pkp.sfu.ca/software/omp/)
- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://ark.caicyt.gov.ar/)
- [Citation Style Language](https://citationstyles.org/)
