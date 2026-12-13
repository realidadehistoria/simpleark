# Simple ARK (PubID) — OJS 3.1.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-0969da)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**ARK persistent identifier plugin for Open Journal Systems (OJS) 3.1.x.**

**Version:** 1.0.0.1 · **Tested on OJS 3.1.2-4 with PHP 7.4.**

Developed by Ismael Cáceres-Correa, affiliated with Sociedad Realidad e Historia, Concepción, Chile.

## Overview

This distribution supports the adoption of ARKs by scholarly journals using OJS 3.1, preserving the identity of their publications and enabling the transfer of identifier bindings during future platform migrations.

## Features

- Local minting, manual assignment and minting through the Simple ARK API.
- ARKs for articles and issues; configurable NAAN, NMA, section-specific and issue shoulders, minting styles and check characters.
- Installation-wide uniqueness checks, journal-specific configuration, and individual and bulk operations.
- Integration with native identifier assignment forms.
- Local resolver, delegated resolution, language, format and component qualifiers, and informational and bibliographic inflections.
- ERC metadata and NAAN persistence commitments; `?info` content negotiation in HTML, JSON, CSL-JSON, RIS, BibTeX and ERC.
- Integration with Citation Style Language (CSL) when the CSL plugin is enabled. Configurable citation with ARK or ARK and DOI, without altering stored DOI metadata.
- Issue navigation, local and remote representations where available, and hyphen equivalence in ARK names.
- Optional advanced ARK help block.
- Compatibility with N2T and ARK-CAICYT.
- Simple ARK API and PubID API for JATS Studio, with token-based authentication.
- TSV export of public bindings: ARK, `z OJS` and canonical URL.

## Installation

Download and extract [simpleark-ojs-3.1-v1.0.0.1.zip](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.1-v1.0.0.1). Install the two `.tar.gz` modules separately using the OJS plugin manager:

| Module | Path |
|---|---|
| Simple ARK (PubID) | `plugins/pubIds/simplearkpubid/` |
| Simple ARK Route Bridge | `plugins/generic/simplearkroutebridge/` |

The [Route Bridge](../simplearkroutebridge/README.en.md) is a required extension that depends on PubID. It loads automatically and requires no independent activation or configuration. Enable PubID in each journal where it is used and configure the ARK prefix and NMA.

OJS 3.1 has no native public article versioning model.

No OJS core modifications or new database tables are required. Requirements: PHP 7.4, PDO with the appropriate database driver (pdo_mysql for MySQL/MariaDB), OpenSSL with AES-256-GCM and secure randomness and a private, writable `files_dir`. The outbound API requires cURL with HTTPS, certificate verification and IP pinning.

## Backward compatibility

OJS 3.1 and PHP 7.4 have reached end of maintenance. Upgrading is recommended when feasible. TSV export helps preserve bindings during migration.

## Authorship and license

Copyright © 2026 Ismael Cáceres-Correa, author and rights holder of the original code.

[GNU GPL v2 only (GPL-2.0-only)](LICENSE). Third-party components retain their original licenses; see [LICENSING.md](LICENSING.md) and [ATTRIBUTION.md](ATTRIBUTION.md).

## References

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Simple ARK](https://github.com/realidadehistoria/simpleark)
