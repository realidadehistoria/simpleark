# Simple ARK (PubID) — OJS 3.3.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-0969da)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Persistent ARK identifier plugin for Open Journal Systems (OJS) 3.3.x.**

**Version:** 1.0.0.3

| OJS version tested | PHP |
|---|---|
| 3.3.0-15 | 7.4 |
| 3.3.0-22 | 8.4 |

Project developed by Ismael Cáceres-Correa within Sociedad Realidad e Historia, Concepción, Chile.

## Overview

Simple ARK (PubID) facilitates the adoption of persistent ARK identifiers in scholarly journals, with particular attention to editorial teams with limited resources. This distribution enables journals using OJS 3.3 to manage publication ARKs, preserve their identity, and transfer their bindings during future platform migrations. Validation with PHP 7.4 and 8.4 facilitates use on installations that have changed their PHP environment without upgrading OJS.

## Features

- Local minting, manual assignment, and minting through the Simple ARK API.
- ARKs for articles, issues, and publication versions; configuration of NAAN, NMA, section-specific and issue shoulders, minting styles, and check characters.
- Installation-wide uniqueness checks, detection of pre-existing conflicts, and journal-specific settings.
- Individual and bulk assignment, reassignment, and removal; integration with native identifier forms.
- Integrated local resolver and delegated resolution; language, format, component, and version qualifiers; local and remote representations where available.
- Hyphen equivalence in ARK names and recovery of explicit legacy ARK routes without interfering with other public identifiers.
- Inflections `?`, `??`, `?erc`, `?erc-support`, `?info`, `?cite`, `?formats`, `?languages`, `?versions`, `?partof`, and `?all`.
- ERC metadata, retrieval of NAAN persistence commitments, and HTTP content negotiation for `?info`: HTML, JSON, CSL-JSON, RIS, BibTeX, and ERC, where available.
- Citation Style Language (CSL) integration when the CSL plugin is enabled; citations with ARK or with both ARK and DOI.
- Optional advanced ARK help block for themes that display the native sidebar.
- Compatibility with N2T and ARK-CAICYT.
- API integration with Simple ARK (protocol 2) and a PubID API for JATS Studio, using token-based authentication.
- TSV export of public bindings: ARK, `z OJS`, and canonical URL.
- Extension of `?info` through the `SimpleARK::info` hook, contract 1. See [INFO-EXTENSION-HOOK.md](INFO-EXTENSION-HOOK.md).

## Installation

1. Download [ojs-3.3-simplearkpubid.tar.gz](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.3-v1.0.0.3/ojs-3.3-simplearkpubid.tar.gz) from the [release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.3-v1.0.0.3).
2. Install the package using the OJS plugin manager. The plugin directory is `plugins/pubIds/simplearkpubid/`.
3. Enable Simple ARK (PubID) in each journal that will use it and configure the ARK prefix and NMA.

The resolver is integrated into PubID; this distribution does not require the companion route bridge.

Requirements: OJS 3.3.x, PHP 7.4 or later, PDO with the appropriate database driver, OpenSSL with AES-256-GCM, and a private, writable `files_dir`. API integration requires HTTPS; outbound API requests use cURL with certificate verification and IP pinning.

## Architecture

The plugin uses native `pub-id::ark` metadata, publication versions, and OJS galleys. It uses OJS's native Illuminate connection and database locks to enforce assignment uniqueness. No core modifications or new tables are required.

## Backward compatibility

PHP 7.4 has reached end of maintenance. Upgrading is recommended when technical and financial circumstances permit. TSV export helps preserve bindings during migration.

## Authorship and licensing

Copyright © 2026 Ismael Cáceres-Correa, author and rights holder of the original code.

[GNU Affero General Public License version 3 only (AGPL-3.0-only)](LICENSE). Third-party components retain their original licenses, including PKP's GPLv3 notices and language data derived from iso-codes (LGPL-2.1-or-later). See [LICENSING.md](LICENSING.md) and [ATTRIBUTION.md](ATTRIBUTION.md).

## References

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Simple ARK](https://github.com/realidadehistoria/simpleark)
