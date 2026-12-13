# Simple ARK

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-0969da?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a?style=for-the-badge)](./README.pt-BR.md)

**Standalone application for minting, managing, binding and resolving persistent ARK identifiers.**

![Version](https://img.shields.io/badge/version-2.0.0.0-0969da) ![PHP](https://img.shields.io/badge/tested%20PHP-8.4-777bb4) ![SQLite](https://img.shields.io/badge/database-SQLite-003b57) [![License](https://img.shields.io/badge/license-AGPL--3.0--only-16803c)](./LICENSE)

Project developed by Ismael Cáceres-Correa within the framework of Sociedad Realidad e Historia, Concepción, Chile.

## Overview

Simple ARK is a free and open-source web application developed in PHP and SQLite for independently managing persistent ARK (Archival Resource Key) identifiers. It enables users to mint identifiers, associate them with digital resources, manage their bindings and provide public resolution and descriptive information services.

The project is grounded in the principles of technological justice, autonomy and interoperability. It is intended for scholarly journals, academic publishers, libraries, archives, museums, repositories, and digital publishing and preservation projects, particularly institutions with limited financial, human and technological resources. It can be used with different content management systems and static websites. Institutions manage their persistent identification infrastructure through Simple ARK, independently of the technology used to host the identified resources.

## Technical features

- Individual and bulk ARK minting, with shoulder selection.
- Sequential and random minting schemes, numeric and alphanumeric names, and schemes with check characters.
- Configuration of the NAAN and the `ark:NAAN/name` and `ark:/NAAN/name` forms.
- Uniqueness checks and reservation of previously registered names.
- Management of issued identifiers and their bindings.
- Public resolver with individual bindings and redirection rules based on the NAAN or the NAAN and shoulder.
- Representation bindings using registered qualifiers.
- ERC metadata and the `?`, `?erc`, `??` and `?erc-support` inflections.
- Request delegation to Simple ARK (PubID).
- HTTP API with token-based authentication and per-client permissions.
- Import of bindings from TSV files.
- Service status page and an interface in Spanish, English, Portuguese, French and Arabic.

## Requirements and installation

| Component | Requirement |
|---|---|
| Server | Web hosting with PHP execution and `PATH_INFO` support for direct resolver URLs |
| PHP | 8.0 or later |
| Database | SQLite through PDO (`pdo_sqlite`) |
| Sessions | PHP sessions enabled |
| Storage | Private directory with write permissions for the database |
| Network | HTTPS for the API and HTTPS access to the NAAN registry to retrieve persistence commitments |

**Tested on PHP 8.4.** An environment receiving security updates is recommended.

1. Download the appropriate version package from [Releases](https://github.com/realidadehistoria/simpleark/releases) and extract the `simpleark` directory into your web hosting environment.
2. Open `install.php` in a web browser and set your administrative credentials.
3. Sign in and configure the NAAN, minting scheme and shoulders on the settings page.
4. Verify public resolution and the services you intend to use before deploying the installation in production.

The installer creates `config.php`, `installed.flag` and the SQLite database. The database must remain outside all publicly accessible directories. If a different location is needed, specify a private absolute path in `db_path`. To upgrade an existing installation, see [ACTUALIZACION.md](./ACTUALIZACION.md) and preserve your configuration and database.

## Minting and bindings

To mint identifiers, configure a NAAN (Name Assigning Authority Number) that you are authorized to use. Obtaining a NAAN is free of charge; see the [ARK Alliance](https://arks.org/).

The application allows users to select a minting scheme and, where applicable, a shoulder. For example, in `ark:12345/br7123456`, `12345` is the NAAN and `br7` is the shoulder. The shoulder forms part of the assigned name.

Bindings associate identifiers with the URLs of resources and their representations. They can be registered individually or imported in batches. An issued ARK can be retained without a binding until its resource becomes available.

## Resolution

The public endpoint is `resolver/index.php`. For example:

```text
https://example.org/simpleark/resolver/index.php/ark:12345/br7123456
```

Redirection rules enable destination management by NAAN or by NAAN and shoulder. Individual bindings associate an identifier with a specific destination. In ARK, a slash `/` expresses a hierarchical relationship with a component, while a dot `.` expresses a variant. Available representations depend on the bindings and the system responsible for the resources.

## ERC metadata and inflections

The **ERC metadata** option allows descriptive information to be registered for each ARK, regardless of whether the resource already has a bound URL.

| ERC field | Content |
|---|---|
| `who` | Person or organization responsible for the resource |
| `what` | Resource title or description |
| `when` | Date associated with the resource |
| `where` | Resource ARK, generated automatically |

Example of an Electronic Resource Citation (ERC):

```text
erc:
who: Community Historical Archive
what: Community history
when: 2026
where: ark:12345/br7123456
```

| Request | Standalone resolver response |
|---|---|
| `ark:12345/br7123456?` | Plain-text ERC metadata |
| `ark:12345/br7123456?erc` | Plain-text ERC metadata |
| `ark:12345/br7123456??` | ERC and persistence commitment information |
| `ark:12345/br7123456?erc-support` | ERC and persistence commitment information |

Local ERC services are available for registered ARKs that meet the resolver's availability conditions. Empty fields are represented by `(:unav)`. Persistence commitment information is retrieved from the NAAN registry, preserving its values and codes and distinguishing an unknown commitment from a failed lookup. Policies are temporarily stored in a private cache.

If an intermediary strips the trailing `?`, use the named inflections `?erc` and `?erc-support`.

## Integration with Simple ARK (PubID)

Simple ARK can provide minting and resolution services to installations of Open Journal Systems (OJS), Open Monograph Press (OMP) and Open Preprint Systems (OPS) through Simple ARK (PubID).

When a delegation rule points to the PubID resolver (`/simpleark/resolve/`), Simple ARK forwards the complete request, including qualifiers and the requested inflection. PubID interprets the request using the platform's editorial structures and metadata. For ordinary redirections, Simple ARK provides its own ERC services.

See the [main project](https://github.com/realidadehistoria/simpleark/tree/main) for PKP plugin distributions and tested environments.

## API

The endpoint is `api/index.php`. The API uses HTTPS `POST` requests with a JSON body, `Authorization: Bearer <token>` authentication and protocol version 2. The client must specify the NAAN and the requested operation.

| Operation | Function |
|---|---|
| `check` | Check the connection and retrieve service capabilities |
| `mint_v2` | Request the minting of an ARK |
| `import_bindings` | Import bindings |
| `sync` | Synchronize bindings according to the application protocol |

Separate client credentials can be created with minting or resolution modes and access controls. Credentials can be revoked or rotated through the administration interface. The legacy `mint` operation is available for clients using legacy authentication. Batch operations accept up to 500 records per request.

## Import and portability

TSV import allows public bindings to be transferred from Simple ARK (PubID) or other systems that generate files with the corresponding structure. The file contains three tab-separated columns:

| Identifier | Binding type | Destination URL |
|---|---|---|
| ARK | `z OJS` | Public resource URL |

This example reproduces the export format of PubID for OJS. Importing these records preserves the associations between identifiers and resources when transferring them to a standalone resolver.

## Security and maintenance

- Use HTTPS and strong administrative credentials.
- Keep the SQLite database, backups and private files outside public access.
- Protect API tokens and review client permissions.
- Create consistent backups of SQLite and the configuration before upgrading the application.
- Verify bindings and resolution after any migration.

## Authorship, license and source code

**Author and developer:** Ismael Cáceres-Correa.

**Copyright holder of the original developments:** Ismael Cáceres-Correa.

**Organization:** Sociedad Realidad e Historia, Concepción, Chile.

The original code is distributed under the GNU Affero General Public License, version 3 only (`AGPL-3.0-only`). See [LICENSE](./LICENSE) and [LICENSING.md](./LICENSING.md). Third-party licenses and notices are retained. Modified versions provided as network services must make their corresponding source code available in accordance with Section 13 of AGPLv3.

**Version:** 2.0.0.0 · First public version.

**Repository:** https://github.com/realidadehistoria/simpleark

**Branch:** `simpleark-php`.

## Reference resources

- ARK Alliance: https://arks.org/
- Name-to-Thing Resolver (N2T): https://n2t.net/
- ARK-CAICYT: https://ark.caicyt.gov.ar/
- Public Knowledge Project: https://pkp.sfu.ca/
- GNU AGPLv3: https://www.gnu.org/licenses/agpl-3.0.html

The ARKs and URLs used in the examples are fictitious.
