# Simple ARK (PubID) — OJS 2.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da)](README.md) [![English](https://img.shields.io/badge/English-57606a)](README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a)](README.pt-BR.md)

**Plugin de identificadores persistentes ARK para Open Journal Systems (OJS) 2.x.**

**Versión:** 0.1.0.0 · **Probado en OJS 2.4.8-5 con PHP 5.6.**

Proyecto desarrollado por Ismael Cáceres-Correa, en el marco de la Sociedad Realidad e Historia, Concepción, Chile.

## Presentación

Esta distribución facilita la incorporación de ARK en revistas científicas que utilizan OJS 2 y necesitan conservar la identidad de sus publicaciones y sus vinculaciones durante futuras migraciones.

## Características

- Acuñación local, asignación manual y acuñación mediante la API de Simple ARK.
- Identificadores para artículos y números; hombros diferenciados por sección y para números, estilos de acuñación y caracteres de control.
- Configuración de NAAN y NMA, control de unicidad en la instalación y configuración por revista.
- Asignación individual mediante ID interno, operaciones masivas y administración desde la configuración del plugin.
- Resolvedor local, resolución delegada, calificadores para idiomas, formatos y componentes disponibles, e inflexiones informativas y bibliográficas.
- Metadatos ERC, compromisos de persistencia del NAAN y negociación de contenido mediante `?info` (HTML, JSON, CSL-JSON, RIS, BibTeX y ERC).
- Citación mediante el resolvedor; acceso a galeradas mediante calificadores del ARK del artículo.
- Integración con N2T y ARK-CAICYT.
- API de Simple ARK y API de PubID para JATS Studio, con autenticación mediante tokens.
- Exportación TSV de vinculaciones públicas: ARK, `z OJS` y URL canónica.

La asignación individual se realiza en el panel del plugin. Esta distribución no integra la asignación en los formularios editoriales nativos ni los formatos nativos de citación de OJS 2. Las galeradas y los archivos complementarios no reciben ARK independientes.

## Instalación

Descarga y descomprime `simpleark-ojs-2-v0.1.0.0.zip` desde la [Release correspondiente](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0). Instala los dos módulos `.tar.gz` por separado mediante el gestor de plugins de OJS:

| Módulo | Ruta |
|---|---|
| Simple ARK (PubID) | `plugins/pubIds/simplearkpubid/` |
| Simple ARK (PubID enrutador) | `plugins/generic/simplearkroutebridge/` |

El [enrutador](../simplearkroutebridge/README.md) es una extensión necesaria de PubID, de carga automática y sin activación ni configuración independiente. Habilita únicamente PubID en cada revista que lo utilice y configura el prefijo ARK y la NMA. No se modifica el núcleo de OJS ni se crean tablas nuevas.

Requisitos: MySQL/MariaDB, PDO y `pdo_mysql`, OpenSSL y un directorio `files_dir` privado y escribible. La API saliente requiere cURL, TLS 1.2 y verificación de certificados.

## Recuperación del registro de instalación

Si los archivos existen pero faltan los registros de los plugins en la tabla `versions`, las rutas públicas pueden no funcionar.

El archivo [simpleark-ojs2-registro-versiones.sql](https://github.com/realidadehistoria/simpleark/blob/ojs-2-v0.1.0.0/simpleark-ojs2-registro-versiones.sql) está incluido en el ZIP de distribución. Utilízalo únicamente en OJS 2.4.8-5 con ambos módulos 0.1.0.0 ya instalados en sus directorios y cuando falten sus registros en `versions`. No lo ejecutes si falta algún directorio, si está instalada otra versión o si los registros ya existen.

1. Realiza una copia de seguridad de la base de datos de OJS.
2. En phpMyAdmin, selecciona la base de datos de esa instalación de OJS.
3. En **Importar**, selecciona el archivo SQL y ejecútalo.
4. Comprueba los registros devueltos por la consulta final y vuelve a probar la ruta de resolución ARK.

El script inserta únicamente los registros ausentes de ambos plugins; no actualiza ni elimina registros existentes, ARK ni configuraciones. Si el problema persiste, revisa la instalación antes de realizar otros cambios.

## Compatibilidad retrospectiva

OJS 2 y PHP 5.6 han terminado sus ciclos de mantenimiento. Se recomienda probar en una instalación de respaldo y actualizar cuando existan las condiciones necesarias. La exportación TSV permite conservar vinculaciones durante la migración.

## Autoría y licencia

Copyright © 2026 Ismael Cáceres-Correa. Autor y titular de los derechos del código propio.

Licencia del código propio: [GNU GPL v2 exclusivamente (GPL-2.0-only)](LICENSE). Los componentes de terceros conservan sus condiciones originales; consulta [LICENSING.md](LICENSING.md) y [ATTRIBUTION.md](ATTRIBUTION.md).

## Referencias

- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://id.caicyt.gov.ar/index.php)
- [Public Knowledge Project](https://pkp.sfu.ca/)
- [Repositorio Simple ARK](https://github.com/realidadehistoria/simpleark)
