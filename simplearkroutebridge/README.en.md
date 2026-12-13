# Simple ARK Route Bridge — OJS 3.1.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-0969da)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Required extension for Simple ARK (PubID) on OJS 3.1.x.**

**Version:** 1.0.0.1 · **Tested on OJS 3.1.2-4 with PHP 7.4.**

The Route Bridge loads the native PubID plugin before OJS selects its page handler, enabling its public routes. It has no standalone minting, configuration or API functions.

## Installation

Download and extract [simpleark-ojs-3.1-v1.0.0.1.zip](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.1-v1.0.0.1) and install both `.tar.gz` modules separately through the OJS plugin manager. Install the Route Bridge in `plugins/generic/simplearkroutebridge/` and PubID in `plugins/pubIds/simplearkpubid/`.

**No independent activation or configuration is required.** It loads automatically at site level and respects PubID's journal-specific enabled status. See the [PubID documentation](../simplearkpubid/README.en.md).

## Authorship and license

Copyright © 2026 Ismael Cáceres-Correa, author and rights holder of the original code. Sociedad Realidad e Historia, Concepción, Chile.

[GNU GPL v2 only (GPL-2.0-only)](LICENSE). [Licensing notices](LICENSING.md).
