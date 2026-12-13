# Simple ARK (PubID enrutador) — OJS 3.1.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Extensión necesaria y dependiente de Simple ARK (PubID) para OJS 3.1.x.**

**Versión:** 1.0.0.1 · **Probado en OJS 3.1.2-4 con PHP 7.4.**

El enrutador carga el PubID nativo antes de que OJS seleccione el controlador de página, permitiendo atender sus rutas públicas. No tiene funciones autónomas de acuñación, configuración o API.

## Instalación

Descarga y descomprime [simpleark-ojs-3.1-v1.0.0.1.zip](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.1-v1.0.0.1) e instala ambos módulos `.tar.gz` por separado mediante el gestor de plugins de OJS. El enrutador se instala en `plugins/generic/simplearkroutebridge/` y PubID en `plugins/pubIds/simplearkpubid/`.

**No requiere activación ni configuración independiente.** Se carga automáticamente a nivel de sitio y respeta la habilitación de PubID por revista. Consulta la [documentación de PubID](../simplearkpubid/README.md).

## Autoría y licencia

Copyright © 2026 Ismael Cáceres-Correa, autor y titular del código propio. Sociedad Realidad e Historia, Concepción, Chile.

[GNU GPL v2 exclusivamente (GPL-2.0-only)](LICENSE). [Avisos de licencia](LICENSING.md).
