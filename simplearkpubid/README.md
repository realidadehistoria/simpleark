# Simple ARK (PubID) — OJS 3.1.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Plugin de identificadores persistentes ARK para Open Journal Systems (OJS) 3.1.x.**

**Versión:** 1.0.0.1 · **Probado en OJS 3.1.2-4 con PHP 7.4.**

Proyecto desarrollado por Ismael Cáceres-Correa, en el marco de la Sociedad Realidad e Historia, Concepción, Chile.

## Presentación

Esta distribución facilita la incorporación de ARK en revistas científicas que utilizan OJS 3.1, la conservación de la identidad de sus publicaciones y la portabilidad de sus vinculaciones durante futuras migraciones tecnológicas.

## Características

- Acuñación local, asignación manual y acuñación mediante la API de Simple ARK.
- ARK para artículos y números; configuración de NAAN, NMA, hombros por sección y para números, estilos de acuñación y caracteres de control.
- Control de unicidad en toda la instalación, configuración por revista y operaciones individuales y masivas.
- Integración con los formularios nativos de asignación de identificadores.
- Resolvedor local, resolución delegada, calificadores de idioma, formato y componente, e inflexiones informativas y bibliográficas.
- Metadatos ERC y compromisos de persistencia del NAAN; negociación de contenido de `?info` en HTML, JSON, CSL-JSON, RIS, BibTeX y ERC.
- Integración con Citation Style Language (CSL) cuando el plugin CSL está habilitado. Citación con ARK o ARK y DOI, según configuración, sin alterar los metadatos DOI almacenados.
- Navegación entre números, representaciones locales y remotas según disponibilidad y equivalencia de guiones en los nombres ARK.
- Bloque opcional de ayuda sobre el uso avanzado de ARK.
- Compatibilidad con N2T y ARK-CAICYT.
- API de Simple ARK y API de PubID para JATS Studio, con autenticación mediante tokens.
- Exportación TSV de vinculaciones públicas: ARK, `z OJS` y URL canónica.

## Instalación

Descarga y descomprime [simpleark-ojs-3.1-v1.0.0.1.zip](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.1-v1.0.0.1). Instala por separado los dos módulos `.tar.gz` desde el gestor de plugins de OJS:

| Módulo | Ruta |
|---|---|
| Simple ARK (PubID) | `plugins/pubIds/simplearkpubid/` |
| Simple ARK (PubID enrutador) | `plugins/generic/simplearkroutebridge/` |

El [enrutador](../simplearkroutebridge/README.md) es una extensión necesaria y dependiente de PubID, de carga automática y sin activación ni configuración independiente. Habilita PubID en cada revista donde se utilice y configura el prefijo ARK y la NMA.

OJS 3.1 no dispone de un modelo público nativo de versiones de artículos.

No se modifica el núcleo de OJS ni se crean tablas nuevas. Requisitos: PHP 7.4, PDO con el controlador de base de datos correspondiente (pdo_mysql para MySQL/MariaDB), OpenSSL con AES-256-GCM y generación aleatoria segura y `files_dir` privado y escribible. La API saliente requiere cURL con HTTPS, verificación de certificados y fijación de IP.

## Compatibilidad retrospectiva

OJS 3.1 y PHP 7.4 han terminado sus ciclos de mantenimiento. Se recomienda actualizar cuando existan las condiciones necesarias. La exportación TSV permite conservar las vinculaciones durante una migración.

## Autoría y licencia

Copyright © 2026 Ismael Cáceres-Correa, autor y titular de los derechos del código propio.

[GNU GPL v2 exclusivamente (GPL-2.0-only)](LICENSE). Los componentes de terceros conservan sus licencias originales; consulta [LICENSING.md](LICENSING.md) y [ATTRIBUTION.md](ATTRIBUTION.md).

## Referencias

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Simple ARK](https://github.com/realidadehistoria/simpleark)
