# Simple ARK Route Bridge — OJS 2.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-57606a)](README.md) [![English](https://img.shields.io/badge/English-0969da)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Required extension of Simple ARK (PubID) for OJS 2.x.**

**Version:** 0.1.0.0 · **Tested on OJS 2.4.8-5 with PHP 5.6.**

The Route Bridge loads the native PubID plugin early enough to handle its public routes in OJS 2. It depends on PubID and has no independent functionality, identifier management, settings or API.

## Installation

Download and extract `simpleark-ojs-2-v0.1.0.0.zip` from the [release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0). Install the two `.tar.gz` modules separately using the OJS plugin manager.

The Route Bridge is installed in `plugins/generic/simplearkroutebridge/`. It loads automatically at site level. **No separate activation or configuration is required.** Enable PubID in each relevant journal. The bridge respects that enabled status and delegates requests to PubID.

If installation records are missing from `versions`, follow the [recovery procedure](../simplearkpubid/README.en.md#installation-registry-recovery). The ZIP includes [simpleark-ojs2-registro-versiones.sql](https://github.com/realidadehistoria/simpleark/blob/ojs-2-v0.1.0.0/simpleark-ojs2-registro-versiones.sql). Back up the database first.

## Authorship and licensing

Copyright © 2026 Ismael Cáceres-Correa, author and rights holder of the original code. Sociedad Realidad e Historia, Concepción, Chile.

[GNU GPL version 2 only (GPL-2.0-only)](LICENSE). [Simple ARK repository](https://github.com/realidadehistoria/simpleark).
