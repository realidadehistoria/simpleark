<p align="center">
  <img src="./logo-dark.svg" alt="Simple ARK" width="450">
</p>



[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-0969da?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs%20do%20Brasil-57606a?style=for-the-badge)](./README.pt-BR.md)

**Technological infrastructure for autonomous management of ARK persistent identifiers in scholarly communication.**

A project developed by Ismael Cáceres-Correa within the framework of Sociedad Realidad e Historia, Concepción, Chile.

## Overview

Simple ARK facilitates the adoption, minting, management, resolution and preservation of ARK (Archival Resource Key) persistent identifiers in scholarly journals, academic presses and preprint servers.

The project is founded on the principles of technological justice, editorial autonomy and interoperability. It is intended particularly for scholarly journals with limited financial, human and technological resources, including those unable to upgrade their editorial management platforms for various reasons. Backward compatibility enables these journals to adopt and properly manage persistent identifiers, preserve the identity of their publications and transfer their identifier bindings during future technology migrations.

The use of platforms and runtime environments that receive security updates is recommended.

## Components

- **Simple ARK:** a standalone application developed in PHP and SQLite for minting, managing, binding and resolving ARK identifiers.
- **Simple ARK (PubID):** a public identifier plugin for Open Journal Systems (OJS), Open Monograph Press (OMP) and Open Preprint Systems (OPS).
- **Simple ARK Route Bridge:** a companion plugin required by certain older versions of OJS. Its Spanish name is Simple ARK (PubID enrutador).

Simple ARK (PubID) can operate independently or connect to the Simple ARK application via an API.

## Versions and test environments

The following distributions were developed and functionally validated on working installations of Public Knowledge Project (PKP) applications.

| Platform | Simple ARK (PubID) version | Tested versions | PHP | Route Bridge required |
|---|---|---|---|---|
| OJS 3.5.x | 2.0.0.0 | 3.5.0-5, 3.5.0-6 and 3.5.0-7 | 8.4 | No |
| OMP 3.5.x | 2.0.0.0 | 3.5.0-5, 3.5.0-6 and 3.5.0-7 | 8.4 | No |
| OPS 3.5.x | 2.0.0.0 | 3.5.0-5 and 3.5.0-6 | 8.4 | No |
| OJS 3.4.x | 1.1.0.0 | 3.4.0-10 | 8.4 | No |
| OJS 3.3.x | 1.0.0.3 | 3.3.0-15 | 7.4 | No |
| OJS 3.3.x | 1.0.0.3 | 3.3.0-22 | 8.4 | No |
| OJS 3.2.x | 1.0.0.2 | 3.2.1-5 | 7.4 | No |
| OJS 3.1.x | 1.0.0.1 | 3.1.2-4 | 7.4 | Yes |
| OJS 3.0.x | 1.0.0.0 | 3.0.2 | 5.6 | Yes |
| OJS 2.4.x | 0.1.0.0 | 2.4.8-5 | 5.6 | Yes |

**Consolidation date:** December 12, 2026.

- 9 Simple ARK (PubID) distributions.
- 3 companion Route Bridge distributions.
- 7 OJS version families.
- 3 PKP applications.
- 11 tested combinations of platform, version and PHP.
- 3 PHP generations: 5.6, 7.4 and 8.4.

The versions listed correspond to the actual validation environments. Other combinations of PKP and PHP versions require additional testing.

## Source code, releases and downloads

Each distribution has its own source code branch, README documentation, release page and downloadable package. Select the distribution corresponding to your platform and version.

| Platform | Version | Source code | Release | Direct download |
|---|---|---|---|---|
| OJS 3.5.x | 2.0.0.0 | [Source code](https://github.com/realidadehistoria/simpleark/tree/ojs-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.5-v2.0.0.0/ojs-3.5-simplearkpubid.tar.gz) |
| OMP 3.5.x | 2.0.0.0 | [Source code](https://github.com/realidadehistoria/simpleark/tree/omp-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/omp-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/omp-3.5-v2.0.0.0/omp-3.5-simplearkpubid.tar.gz) |
| OPS 3.5.x | 2.0.0.0 | [Source code](https://github.com/realidadehistoria/simpleark/tree/ops-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ops-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ops-3.5-v2.0.0.0/ops-3.5-simplearkpubid.tar.gz) |
| Simple ARK PHP (standalone application) | 2.0.0.0 | [Source code](https://github.com/realidadehistoria/simpleark/tree/simpleark-php) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/simpleark-php-v2.0.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/simpleark-php-v2.0.0.0/simpleark-2.0.0.0.zip) |
| OJS 3.4.x | 1.1.0.0 | [Source code](https://github.com/realidadehistoria/simpleark/tree/ojs-3.4) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.4-v1.1.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.4-v1.1.0.0/ojs-3.4-simplearkpubid.tar.gz) |
| OJS 3.3.x | 1.0.0.3 | [Source code](https://github.com/realidadehistoria/simpleark/tree/ojs-3.3) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.3-v1.0.0.3) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.3-v1.0.0.3/ojs-3.3-simplearkpubid.tar.gz) |
| OJS 3.2.x | 1.0.0.2 | [Source code](https://github.com/realidadehistoria/simpleark/tree/ojs-3.2) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.2-v1.0.0.2) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.2-v1.0.0.2/ojs-3.2-simplearkpubid.tar.gz) |
| OJS 3.1.x | 1.0.0.1 | [Source code](https://github.com/realidadehistoria/simpleark/tree/ojs-3.1) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.1-v1.0.0.1) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.1-v1.0.0.1/simpleark-ojs-3.1-v1.0.0.1.zip) |
| OJS 3.0.x | 1.0.0.0 | [Source code](https://github.com/realidadehistoria/simpleark/tree/ojs-3.0) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.0-v1.0.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.0-v1.0.0.0/simpleark-ojs-3.0-v1.0.0.0.zip) |
| OJS 2.4.x | 0.1.0.0 | [Source code](https://github.com/realidadehistoria/simpleark/tree/ojs-2.4) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-2-v0.1.0.0/simpleark-ojs-2-v0.1.0.0.zip) |

**All GitHub releases:** https://github.com/realidadehistoria/simpleark/releases

### Distribution and preservation through Zenodo

All release packages, including their source code, are also distributed through Zenodo to facilitate access, academic citation and long-term preservation of the software.

| Language | DOI |
|---|---|
| English | [10.5281/zenodo.25144671](https://doi.org/10.5281/zenodo.25144671) |
| Español | [10.5281/zenodo.25144679](https://doi.org/10.5281/zenodo.25144679) |
| Português | [10.5281/zenodo.25144632](https://doi.org/10.5281/zenodo.25144632) |


## Documentation and user guides

To facilitate the implementation and autonomous management of ARK persistent identifiers, the following open-access guides are available on Zenodo:

- [How to Request a NAAN: A Practical Guide to Implementing ARK Persistent Identifiers](https://doi.org/10.5281/zenodo.25306623).
- [How to Install, Configure and Use Simple ARK (PubID): A Manual for OJS, OMP and OPS](https://doi.org/10.5281/zenodo.25314227).


## Clarification on OJS plugin version numbering

All versions of the OJS plugin offer the same technological capabilities and functionalities, both for identifier management and public use. The version numbers assigned to the plugin do not reflect different stages of development or levels of technological maturity, as all these versions were released simultaneously.

The numbering scheme, ranging from version 0.1.0.0 to 2.0.0.0, is based exclusively on a technical decision intended to ensure that scholarly journals can update the plugin directly through the OJS user interface when upgrading to a newer version of the platform, thereby preventing the system from rejecting the plugin update due to its version number.

Consequently, a lower version number does not imply reduced capabilities, limited functionality, or a less advanced stage of development. All these distributions are functionally equivalent and differ only in the technical adaptations required to ensure compatibility with their respective OJS versions.

Versions numbered higher than 2.0.0.0, however, will represent subsequent stages in the technological development of the plugin and may therefore incorporate improvements, new features, or expanded capabilities.

## Technical features

### Minting and management

- Autonomous minting of ARK identifiers.
- Manual assignment of existing identifiers.
- Minting via API.
- NAAN and NMA configuration.
- Multiple identifier generation styles.
- Alphanumeric and numeric identifiers.
- Generation with check characters.
- Shoulder configuration.
- Distinct shoulders according to the editorial structures available in each application.
- Identifier uniqueness checks across the installation.
- Individual and bulk assignment.
- Controlled reassignment and removal of identifiers.
- Compatibility with ARK-CAICYT.

### Identifiable objects

| Application | Objects |
|---|---|
| OJS | Articles and issues |
| OMP | Books and chapters |
| OPS | Preprints |

Publication versions can receive independent identifiers when the application's native architecture supports version management.

### Advanced resolution

- Integrated local resolver.
- Resolution through external NMAs.
- Delegated resolution between Simple ARK and Simple ARK (PubID).
- Compatibility with N2T and ARK-CAICYT.
- Compatibility with legacy resolution routes.
- Hyphen equivalence in identifiers.
- Language, format, component and version qualifiers.
- Resolution of local and remote document representations.
- Combination of qualifiers and inflections.
- Progressive fallback to ancestor resources.
- Public resource availability checks.
- Service status page.
- HTTP responses appropriate to the resolution outcome.

### Qualifiers and inflections

Simple ARK enables users to request specific representations of a resource and retrieve information by extending its identifier.

| Example request | Function |
|---|---|
| `ark:12345/a000001` | Main resource |
| `ark:12345/a000001.pdf` | PDF representation |
| `ark:12345/a000001.xml` | XML representation |
| `ark:12345/a000001.html` | HTML representation |
| `ark:12345/a000001.es` | Representation or interface in Spanish |
| `ark:12345/a000001.en.pdf` | PDF representation in English |
| `ark:12345/a000001.guc.pdf` | PDF representation in Wayuunaiki |
| `ark:12345/a000001.latest` | Latest version |
| `ark:12345/a000001.first` | First version |
| `ark:12345/a000001.previous` | Previous version |
| `ark:12345/a000001.next` | Next version |
| `ark:12345/a000001?info` | Descriptive and bibliographic information |
| `ark:12345/a000001?erc` | Electronic Resource Citation |
| `ark:12345/a000001?erc-support` | Information on the persistence commitment |
| `ark:12345/a000001?formats` | Available formats |
| `ark:12345/a000001?languages` | Available languages |
| `ark:12345/a000001?versions` | Available versions |
| `ark:12345/a000001?partof` | Parent resource |
| `ark:12345/a000001?all` | Inventory of information and representations |

The identifiers used in these examples are fictitious. The availability of each qualifier and inflection depends on the resource type, its metadata and the platform's native capabilities.

### Bibliographic information and content negotiation

The public `?info` service provides descriptive and bibliographic information using metadata recorded in PKP applications.

It supports HTTP content negotiation through the `Accept` header and explicit format selection through the `format` parameter.

| Format | Content type |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

The `format` parameter takes precedence over negotiation through `Accept`. Negotiation takes HTTP quality values (`q`) into account, uses the `Vary: Accept` header and provides for an HTTP 406 response when no acceptable format is available.

Examples:

- `ark:12345/a000001?info&format=csl-json`
- `ark:12345/a000001?info&format=ris`
- `ark:12345/a000001?info&format=bibtex`

The availability of structured bibliographic metadata lays the groundwork for interoperability with reference management software and the future development of ARK for Zotero.

### Scholarly citation

- Inclusion of ARK identifiers in bibliographic references.
- Configuration of references with ARK or with both ARK and DOI.
- Integration with Citation Style Language (CSL) on compatible platforms.
- Integration with native OJS 3.0 citation formats.
- Metadata export for reference management software.
- Generation of basic bibliographic references through the information service.

CSL integration reuses the bibliographic components available in PKP. OJS 2 supports citation through Simple ARK inflections; integration with its native citation formats remains pending.

### APIs and interoperability

Simple ARK (PubID) provides two communication interfaces:

| API | Function |
|---|---|
| Simple ARK | Communication with the standalone application for minting identifiers and managing bindings. |
| JATS Studio | Lookup and request of ARK identifiers from the editorial production environment. |

The APIs use token-based authentication and access controls for each editorial context.

### Export and portability

All Simple ARK (PubID) distributions support TSV export of public bindings.

The file contains three tab-separated columns:

| Identifier | Binding type | Canonical URL |
|---|---|---|
| Assigned ARK | z OJS | Public resource URL |

Export facilitates migration between platforms, preservation of bindings and import of records into external resolvers.

## Architecture and integration with PKP

Simple ARK (PubID) uses PKP's native public identifier plugin category.

Identifiers are stored using the `pub-id::ark` property in the metadata structures corresponding to each generation of the applications.

The implementation provides for:

- Configuration isolation by editorial context.
- Reuse of native PKP objects and metadata.
- Adaptation to different database access layers.
- Compatibility with the corresponding generations of Smarty.
- Internationalization through each platform's native mechanisms.
- Permission checks and protection of administrative operations.
- Compatibility with publication access restrictions.
- Operation without modifications to PKP core source code.

## Functional validation

Development includes static testing, component testing, storage checks and functional validation on working installations.

The main areas of validation have been:

| Area | Tests |
|---|---|
| Installation | Plugin installation, activation and configuration |
| Storage | Identifier registration and retrieval using native metadata |
| Minting | Local minting, manual assignment and minting via API |
| Uniqueness | Detection of duplicate identifiers |
| Bulk operations | Assignment, reassignment and removal |
| Resolution | Local, external, legacy and delegated resolution |
| Qualifiers | Languages, formats, components and versions where applicable |
| Inflections | Informational and bibliographic queries |
| Representations | Local and remote galleys |
| Access | Visibility restrictions and isolation between contexts |
| Citation | Generation of references with ARK |
| Interoperability | APIs with Simple ARK and JATS Studio |
| Portability | TSV export |
| ARK-CAICYT | Assignment and resolution of compatible identifiers |

Integration with ARK-CAICYT was validated across all versions and all PKP applications covered. CSL-JSON and RIS were also tested.

The scope of testing depends on the features available on each platform. Our limited resources preclude claiming a comprehensive security audit or certification of all possible combinations. Each editor should carry out the necessary tests when installing the software.

## Installation

Select the distribution corresponding to the version of your PKP application and install the package through the plugin administration interface.

The following OJS version families require two installable plugins:

| Platform | PubID | Route Bridge |
|---|---|---|
| OJS 3.1.x | Required | Required |
| OJS 3.0.x | Required | Required |
| OJS 2.x | Required | Required |

The two plugins are distributed together and installed independently in their respective categories:

- `plugins/pubIds/simplearkpubid/`
- `plugins/generic/simplearkroutebridge/`

The OJS 2.x distribution also includes an SQL statement for recovering the installation records of both plugins in the `versions` table. Its use is reserved for installations experiencing plugin registration issues. A prior backup is required.

## Backward compatibility

Distributions for older platforms aim to facilitate the persistent identification of existing publications, the continuity of their bindings and their future technology migration.

Older versions of OJS and PHP may contain security vulnerabilities following the end of their maintenance cycles. Upgrading the platforms is recommended when technical and financial conditions permit. In extreme cases, Simple ARK (PubID) on older OJS installations can be useful for exporting a TSV file containing all ARK identifiers and their bindings, allowing routes lost during migration to be redirected.

## Future development within the Simple ARK project

- Identifier and binding history.
- Management of withdrawn records.
- ARK for Zotero.
- Expanded bibliographic interoperability testing.
- Adaptation to future generations of PKP applications.

## Authorship and development

**Author and developer:** Ismael Cáceres-Correa.

**Copyright holder of original developments:** Ismael Cáceres-Correa.

**Organization:** Sociedad Realidad e Historia, Concepción, Chile.

**Repository:** https://github.com/realidadehistoria/simpleark

Distribution and reuse conditions are specified in the licenses accompanying each project component.

## Reference resources

- ARK Alliance: https://arks.org/
- Name-to-Thing Resolver (N2T): https://n2t.net/
- ARK-CAICYT: https://id.caicyt.gov.ar/index.php/
- Public Knowledge Project: https://pkp.sfu.ca/
- Citation Style Language: https://citationstyles.org/

## Transparency Statement on the Use of Generative Artificial Intelligence

Simple ARK is a project conceived and directed by Ismael Cáceres-Correa, a History and Geography teacher with a degree in Education who also works in the editorial management of scholarly journals and whose professional training is outside the field of computer engineering. This disclosure is considered important for reasons of honesty and transparency, but also to demonstrate that independent technology projects can be undertaken by drawing on the technological opportunities available today.

The project was developed with the assistance of generative artificial intelligence tools, primarily OpenAI's ChatGPT, through an iterative process of design, implementation, experimentation, evaluation, and correction. The earliest documented development work dates back to November 5, 2024. The project adopted its current name in 2025, and the software has been used in production environments by four scholarly journals since that year. The first public release of Simple ARK took place on December 13, 2026.

### Role of artificial intelligence

- **Conceptualization and design:** assistance in evaluating the author's proposals, exploring technical alternatives, and defining software solutions.
- **Documentary research:** analysis of technical documentation, ARK specifications, and the structure of PKP applications.
- **Software development:** generation and modification of source code, adaptation to different technological environments, identification of errors, and proposals for optimization.
- **Evaluation:** assistance in designing tests, analyzing results, identifying limitations, and formulating solutions.
- **Documentation:** assistance in drafting, reviewing, organizing, and translating technical documentation.

### Intellectual authorship and human contribution

The conception of the project, the identification of the needs that motivated its development, its underlying social rationale, the definition of its objectives and functional requirements, and decisions concerning the behavior of the software are attributable to its author.

The knowledge acquired through experience in editorial management and the day-to-day use of PKP applications guided the development of Simple ARK. Proposals generated using artificial intelligence underwent iterative processes of evaluation, acceptance, modification, or rejection in accordance with the objectives and criteria established by the author.

The author studied the technical documentation, paying particular attention to software licenses, cross-platform compatibility requirements, ARK specifications, and the security mechanisms of the installations. He identified inconsistencies, challenged technical proposals, and put forward alternatives whenever artificial intelligence suggested unnecessarily complex developments for problems that could be addressed using simpler technologies and procedures.

Functional testing in operational installations was conducted by the author, who evaluated the results, identified problems, requested the necessary corrections, and determined the acceptance of the various versions and their readiness for public distribution.

### Responsibility

The author assumes responsibility for the decisions made throughout development, the features incorporated into the software, and its public release. The contribution of artificial intelligence to the production of the source code and documentation is expressly acknowledged, while respecting the authorship and licenses of third-party components incorporated into the project.

This statement draws on the Artificial Intelligence Transparency Declaration (AITD) Model v1.1 by Santamarina, Authier, and Sohail (2026), adapted to the context of software development.

https://doi.org/10.5281/zenodo.18601557
