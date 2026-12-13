# Simple ARK (PubID) — OPS 3.5.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-0969da?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a?style=for-the-badge)](./README.pt-BR.md)

**Plugin for minting, managing, and resolving persistent ARK identifiers in Open Preprint Systems (OPS).**

Project developed by Ismael Cáceres-Correa within the framework of Sociedad Realidad e Historia, Concepción, Chile.

## Overview

Simple ARK (PubID) enables preprint servers to manage ARK (Archival Resource Key) identifiers for preprints and their publication versions directly in OPS. The project promotes technological justice, editorial autonomy, and interoperability through persistent identification infrastructure accessible to teams with limited financial and technical resources. The plugin operates independently and supports API integration with the standalone Simple ARK application.

## Versions and testing environment

| Plugin | OPS | PHP |
|---|---|---|
| 2.0.0.0 | 3.5.0-5 | 8.4 |
| 2.0.0.0 | 3.5.0-6 | 8.4 |
| 2.0.0.0 | 3.5.0-7 | 8.4 |

## Installation and configuration

1. Download the installation package from the [release for OPS 3.5.x](https://github.com/realidadehistoria/simpleark/releases/tag/ops-3.5-v2.0.0.0).
2. Install it through the OPS plugin administration interface and enable it for the relevant preprint server. The plugin directory is `plugins/pubIds/simplearkpubid/`.
3. Configure the NAAN, assignment mode, section-specific shoulders, and resolution base URL (NMA).
4. Enable ARK assignment for preprint versions and, where appropriate, the relation to the published version of record.
5. Configure delegation if using an external resolver, and verify identifier resolution.

A NAAN can be requested free of charge through the [ARK Alliance](https://arks.org/). The default resolution base URL is `https://n2t.net/`.

Back up the database and files before upgrading. Development installations with a recorded version higher than 2.0.0.0 require controlled normalization of the version record, preserving settings and assigned ARKs.

## Technical features

### Minting and management

- Independent ARKs for preprint publication versions.
- Manual assignment, local minting, and API-based minting.
- Sequential alphanumeric or numeric generation and random generation with check characters.
- Section-specific shoulders, with the option to mint identifiers without a shoulder.
- Individual and bulk assignment, reassignment, and removal.
- Installation-wide uniqueness checks using database locks and detection of conflicts among pre-existing ARKs.
- Independent configuration for each preprint server and storage using `pub-id::ark` in native OPS metadata.

### Relation to the version of record

The `vorArk` option links a preprint to the ARK of its published Version of Record (VoR). The field accepts an ARK identifier or an HTTPS ARK resolution URL and stores the identifier in the metadata of the corresponding publication version. The relation can be displayed publicly when this feature is enabled for the context.

### Resolution

- Integrated local resolver and service status page.
- Compatibility with N2T, ARK-CAICYT, and delegated resolution through Simple ARK.
- Equivalence of hyphenated ARK names, preserving qualifier and inflection syntax and stored values.
- Selection of publication versions and local or remote document representations through format and language qualifiers.
- Public visibility checks and isolation between preprint servers.

| Suffix or inflection | Function |
|---|---|
| `.pdf`, `.xml`, `.html` | Representation in a specified format |
| `.es`, `.en`, `.pt` | Language selection |
| `.es.pdf` | Combined language and format selection |
| `.1`, `.current`, `.latest`, `.first`, `.previous`, `.next` | Version selection |
| `?`, `?erc` | Electronic Resource Citation (ERC) |
| `??`, `?erc-support` | ERC and information on the NAAN's persistence commitments |
| `?info`, `?cite` | Descriptive and bibliographic information |
| `?formats`, `?languages`, `?versions` | Inventories of formats, languages, and versions |
| `?all` | Inventory of information and representations |

Qualifier availability depends on the resources and metadata registered in OPS. For ERC requests through external resolvers, the explicit forms `?erc` and `?erc-support` are recommended.

### Citation and content negotiation

Integration with Citation Style Language (CSL) to include ARKs, or ARKs and DOIs, in bibliographic citations. The `?info` service retrieves metadata for the selected preprint version.

| Format | HTTP content type |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

The format can be requested through the `Accept` header or the `format` parameter (for example, `?info&format=csl-json`). Explicit selection takes precedence; negotiation considers `q` values, uses `Vary: Accept`, and provides for HTTP 406 when a format is unavailable. Bibliographic exports depend on the formats available in the service.

The `SimpleARK::info` hook (contract version 1) enables other PKP plugins to extend HTML and JSON responses with additional public information.

### API and portability

- **Simple ARK API:** connection via HTTPS and an authentication token to mint identifiers and synchronize bindings with the standalone application.
- **TSV export:** a file with three columns: ARK, binding type (`z OPS`), and canonical version URL. It facilitates preservation of bindings and their import into Simple ARK. Review record visibility before sharing the file or importing it into a public resolver.

### Interface

The interface is available in Spanish, English, Portuguese, Brazilian Portuguese, French, and Arabic. An optional public help block on advanced ARK usage is available in themes and pages that render the native OPS sidebar.

## Authorship and licensing

**Author, developer, and copyright holder of the original code:** Ismael Cáceres-Correa.

**Organization:** Sociedad Realidad e Historia, Concepción, Chile.

The original code is distributed under the GNU Affero General Public License version 3 (AGPL-3.0-only). Third-party components retain their respective licenses. See [LICENSE](LICENSE), [LICENSING.md](LICENSING.md), and [ATTRIBUTION.md](ATTRIBUTION.md).

## Resources

- [Simple ARK project](https://github.com/realidadehistoria/simpleark)
- [Simple ARK — standalone application](https://github.com/realidadehistoria/simpleark/tree/simpleark-php)
- [Open Preprint Systems](https://pkp.sfu.ca/software/ops/)
- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://ark.caicyt.gov.ar/)
- [Citation Style Language](https://citationstyles.org/)
