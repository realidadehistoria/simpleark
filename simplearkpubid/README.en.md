# Simple ARK (PubID) — OJS 2.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-0969da)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Persistent ARK identifier plugin for Open Journal Systems (OJS) 2.x.**

**Version:** 0.1.0.0 · **Tested on OJS 2.4.8-5 with PHP 5.6.**

Developed by Ismael Cáceres-Correa within the framework of Sociedad Realidad e Historia, Concepción, Chile.

## Overview

This distribution facilitates ARK adoption by scholarly journals using OJS 2 that need to preserve the identity of their publications and their bindings during future migrations.

## Features

- Local minting, manual assignment and minting through the Simple ARK API.
- Identifiers for articles and issues; distinct shoulders for sections and issues, minting styles and check characters.
- NAAN and NMA configuration, installation-wide uniqueness checks and journal-specific settings.
- Individual assignment by internal ID, bulk operations and administration through the plugin settings page.
- Local resolver, delegated resolution, qualifiers for available languages, formats and components, and informational and bibliographic inflections.
- ERC metadata, NAAN persistence commitments and content negotiation through `?info` (HTML, JSON, CSL-JSON, RIS, BibTeX and ERC).
- Citation through the resolver; access to galleys through qualifiers appended to the article ARK.
- Integration with N2T and ARK-CAICYT.
- Simple ARK API and PubID API for JATS Studio, with token-based authentication.
- TSV export of public bindings: ARK, `z OJS` and canonical URL.

Individual assignment is performed from the plugin settings page. This distribution does not integrate assignment into native editorial forms or the native citation formats of OJS 2. Galleys and supplementary files do not receive independent ARKs.

## Installation

Download and extract `simpleark-ojs-2-v0.1.0.0.zip` from the [corresponding release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0). Install the two `.tar.gz` modules separately using the OJS plugin manager:

| Module | Path |
|---|---|
| Simple ARK (PubID) | `plugins/pubIds/simplearkpubid/` |
| Simple ARK Route Bridge | `plugins/generic/simplearkroutebridge/` |

The [Route Bridge](../simplearkroutebridge/README.en.md) is a required extension of PubID, loaded automatically, without separate activation or configuration. Enable only PubID in each journal that uses it and configure the ARK prefix and NMA. No OJS core modifications or new database tables are required.

Requirements: MySQL/MariaDB, PDO and `pdo_mysql`, OpenSSL and a private, writable `files_dir`. Outbound API requests require cURL, TLS 1.2 and certificate verification.

## Installation registry recovery

If the files exist but plugin records are missing from the `versions` table, public routes may fail.

The file [simpleark-ojs2-registro-versiones.sql](https://github.com/realidadehistoria/simpleark/blob/ojs-2-v0.1.0.0/simpleark-ojs2-registro-versiones.sql) is included in the distribution ZIP. Use it only on OJS 2.4.8-5 when both 0.1.0.0 modules are already installed in their directories and their records are missing from `versions`. Do not run it if either directory is missing, another version is installed, or the records already exist.

1. Back up the OJS database.
2. In phpMyAdmin, select the database for that OJS installation.
3. Under **Import**, select the SQL file and run it.
4. Check the records returned by the final query and test the ARK resolution route again.

The script inserts only missing records for the two plugins; it does not update or delete existing records, ARKs or settings. If the problem persists, review the installation before making further changes.

## Backward compatibility

OJS 2 and PHP 5.6 have reached end of life. Testing on a backed-up installation and upgrading when feasible are recommended. TSV export helps preserve bindings during migration.

## Authorship and licensing

Copyright © 2026 Ismael Cáceres-Correa. Author and rights holder of the original code.

Original code license: [GNU GPL version 2 only (GPL-2.0-only)](LICENSE). Third-party components retain their original terms; see [LICENSING.md](LICENSING.md) and [ATTRIBUTION.md](ATTRIBUTION.md).

## References

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Simple ARK repository](https://github.com/realidadehistoria/simpleark)
