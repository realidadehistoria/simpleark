# Simple ARK (PubID enrutador) — OJS 2.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Extensión necesaria y dependiente de Simple ARK (PubID) para OJS 2.x.**

**Versión:** 0.1.0.0 · **Probado en OJS 2.4.8-5 con PHP 5.6.**

El enrutador permite cargar el PubID nativo a tiempo para atender sus rutas públicas en OJS 2. No tiene utilidad autónoma ni administra identificadores, configuraciones o API propias.

## Instalación

Descarga y descomprime `simpleark-ojs-2-v0.1.0.0.zip` desde la [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0). Instala los dos módulos `.tar.gz` por separado mediante el gestor de plugins de OJS.

El enrutador se instala en `plugins/generic/simplearkroutebridge/`. Su carga es automática, a nivel de sitio. **No requiere activación ni configuración independiente.** Habilita PubID en cada revista donde corresponda. El enrutador respeta esa habilitación y delega las solicitudes al PubID.

Si faltan registros de instalación en `versions`, consulta el [procedimiento de recuperación](../simplearkpubid/README.md#recuperación-del-registro-de-instalación). El ZIP incluye [simpleark-ojs2-registro-versiones.sql](https://github.com/realidadehistoria/simpleark/blob/ojs-2-v0.1.0.0/simpleark-ojs2-registro-versiones.sql). Realiza una copia de seguridad previa.

## Autoría y licencia

Copyright © 2026 Ismael Cáceres-Correa, autor y titular de derechos del código propio. Sociedad Realidad e Historia, Concepción, Chile.

[GNU GPL v2 exclusivamente (GPL-2.0-only)](LICENSE). [Repositorio Simple ARK](https://github.com/realidadehistoria/simpleark).
