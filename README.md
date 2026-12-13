# Simple ARK (PubID) — OJS 3.5.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Plugin de identificadores persistentes ARK para Open Journal Systems (OJS) 3.5.x.**

**Versión:** 2.0.0.0

| OJS probado | PHP |
|---|---|
| 3.5.0-5 | 8.4 |
| 3.5.0-6 | 8.4 |
| 3.5.0-7 | 8.4 |

Proyecto desarrollado por Ismael Cáceres-Correa, en el marco de la Sociedad Realidad e Historia, Concepción, Chile.

## Presentación

Simple ARK (PubID) facilita la adopción de identificadores persistentes ARK en revistas científicas, con especial atención a los equipos editoriales que disponen de recursos limitados. Esta distribución permite gestionar los ARK de publicaciones en OJS 3.5, conservar su identidad y trasladar sus vinculaciones durante futuras migraciones tecnológicas.

## Características

- Acuñación local, asignación manual y acuñación mediante la API de Simple ARK.
- ARK para artículos, números y versiones editoriales; configuración de NAAN, NMA, hombros por sección y para números, estilos de acuñación y caracteres de control.
- Control de unicidad en toda la instalación, detección de conflictos preexistentes y configuración por revista.
- Asignación, reasignación y eliminación individual y masiva; integración con los formularios nativos de identificadores.
- Resolvedor local y resolución delegada; calificadores de idioma, formato, componente y versión; representaciones locales y remotas según disponibilidad.
- Equivalencia de guiones no significativos en nombres ARK y recuperación de rutas históricas explícitas de ARK, sin interferir con otros identificadores públicos.
- Inflexiones `?`, `??`, `?erc`, `?erc-support`, `?info`, `?cite`, `?formats`, `?languages`, `?versions`, `?partof` y `?all`.
- Metadatos ERC, consulta de compromisos de persistencia del NAAN y negociación de contenido HTTP en `?info`: HTML, JSON, CSL-JSON, RIS, BibTeX y ERC, según disponibilidad.
- Integración con Citation Style Language (CSL) cuando está habilitado su plugin; citación con ARK o con ARK y DOI.
- Bloque opcional de ayuda sobre el uso avanzado de ARK, disponible en temas que muestran la barra lateral nativa.
- Compatibilidad con N2T y ARK-CAICYT.
- Integración mediante API con Simple ARK (protocolo 2) y API de PubID para JATS Studio, con autenticación mediante tokens.
- Exportación TSV de vinculaciones públicas: ARK, `z OJS` y URL canónica.
- Extensión de `?info` mediante el gancho `SimpleARK::info`, contrato 1, para enriquecer las respuestas HTML y JSON ampliado mediante otros plugins. Véase [INFO-EXTENSION-HOOK.md](INFO-EXTENSION-HOOK.md).

## Instalación

1. Descarga [ojs-3.5-simplearkpubid.tar.gz](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.5-v2.0.0.0/ojs-3.5-simplearkpubid.tar.gz) desde la [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.5-v2.0.0.0).
2. Instala el paquete desde el gestor de plugins de OJS. La ruta del módulo es `plugins/pubIds/simplearkpubid/`.
3. Habilita Simple ARK (PubID) en cada revista donde se utilice y configura el prefijo ARK y la NMA.

El resolvedor está integrado en PubID; esta distribución no requiere el enrutador complementario.

Requisitos: OJS 3.5.x y PDO con el controlador de base de datos correspondiente (MySQL/MariaDB o PostgreSQL). La integración mediante API requiere HTTPS y un `files_dir` privado y escribible; la conexión saliente utiliza OpenSSL con AES-256-GCM y cURL con verificación de certificados y fijación de IP.

Si una instalación de pruebas tiene registrada una versión de desarrollo superior a 2.0.0.0, revise el registro de versión antes de actualizar, previa copia de seguridad y conservando los ajustes e identificadores existentes.

## Arquitectura

Utiliza los metadatos nativos `pub-id::ark`, las versiones editoriales y las galeradas de OJS. Utiliza la conexión nativa de Illuminate de OJS y bloqueos de base de datos para controlar la unicidad de las asignaciones. No requiere modificaciones en el núcleo ni tablas nuevas.

## Compatibilidad retrospectiva

Se recomienda mantener OJS y PHP actualizados según las condiciones técnicas y económicas de cada revista. La exportación TSV permite conservar las vinculaciones durante una migración.

## Autoría y licencia

Copyright © 2026 Ismael Cáceres-Correa, autor y titular de los derechos del código propio.

[GNU Affero General Public License v3 exclusivamente (AGPL-3.0-only)](LICENSE). Los componentes de terceros conservan sus licencias originales, incluidos los avisos GPLv3 de PKP y los datos lingüísticos derivados de iso-codes (LGPL-2.1-or-later). Véanse [LICENSING.md](LICENSING.md) y [ATTRIBUTION.md](ATTRIBUTION.md).

## Referencias

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Simple ARK](https://github.com/realidadehistoria/simpleark)
