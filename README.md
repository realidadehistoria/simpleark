# Simple ARK (PubID) — OPS 3.5.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-57606a?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a?style=for-the-badge)](./README.pt-BR.md)

**Plugin para la acuñación, administración y resolución de identificadores persistentes ARK en Open Preprint Systems (OPS).**

Proyecto desarrollado por Ismael Cáceres-Correa, en el marco de la Sociedad Realidad e Historia, Concepción, Chile.

## Presentación

Simple ARK (PubID) permite a los servidores de preprints gestionar identificadores ARK (Archival Resource Key) para los preprints y sus versiones editoriales desde OPS. El proyecto promueve la justicia tecnológica, la autonomía editorial y la interoperabilidad mediante una infraestructura de identificación persistente accesible para equipos con recursos económicos y técnicos limitados. El plugin funciona autónomamente y admite la integración con el aplicativo Simple ARK mediante API.

## Versiones y entorno de pruebas

| Plugin | OPS | PHP |
|---|---|---|
| 2.0.0.0 | 3.5.0-5 | 8.4 |
| 2.0.0.0 | 3.5.0-6 | 8.4 |
| 2.0.0.0 | 3.5.0-7 | 8.4 |

## Instalación y configuración

1. Descargue el paquete instalable desde la [Release para OPS 3.5.x](https://github.com/realidadehistoria/simpleark/releases/tag/ops-3.5-v2.0.0.0).
2. Instálelo desde la administración de plugins de OPS y habilítelo en el servidor de preprints correspondiente. Su directorio es `plugins/pubIds/simplearkpubid/`.
3. Configure el NAAN, la modalidad de asignación, los hombros por sección y la URL base de resolución (NMA).
4. Habilite la asignación de ARK para las versiones de los preprints y, según corresponda, la relación con el manuscrito editado y publicado.
5. Configure la delegación si utiliza un resolvedor externo y compruebe la resolución de los identificadores.

El NAAN puede solicitarse gratuitamente a través de [ARK Alliance](https://arks.org/). La URL base de resolución predeterminada es `https://n2t.net/`.

Antes de actualizar, realice un respaldo de la base de datos y los archivos. Las instalaciones de desarrollo que registren una versión superior a 2.0.0.0 requieren una normalización controlada del registro de versión, conservando los ajustes y los ARK asignados.

## Características técnicas

### Acuñación y administración

- ARK independientes para las versiones de los preprints.
- Asignación manual, acuñación local y acuñación mediante API.
- Generación secuencial alfanumérica o numérica y generación aleatoria con caracteres de control.
- Hombros diferenciados por sección, con posibilidad de acuñar sin hombro.
- Asignación, reasignación y eliminación individual o masiva.
- Control de unicidad en toda la instalación mediante bloqueos de base de datos y detección de conflictos entre ARK preexistentes.
- Configuración independiente por servidor de preprints y almacenamiento mediante `pub-id::ark` en los metadatos nativos de OPS.

### Relación con el manuscrito editado y publicado

La opción `vorArk` permite vincular el preprint con el ARK de la versión publicada definitiva (*Version of Record*, VoR). El campo admite un identificador ARK o una URL HTTPS de resolución ARK y conserva el identificador en los metadatos de la versión correspondiente. La relación puede mostrarse públicamente cuando se habilita esta función en el contexto.

### Resolución

- Resolvedor local y página de estado del servicio.
- Compatibilidad con N2T, ARK-CAICYT y resolución delegada mediante Simple ARK.
- Equivalencia de guiones en los nombres ARK, conservando la sintaxis de calificadores e inflexiones y los valores almacenados.
- Selección de versiones editoriales y representaciones documentales locales o remotas mediante calificadores de formato e idioma.
- Control de visibilidad pública y aislamiento entre servidores de preprints.

| Sufijo o inflexión | Función |
|---|---|
| `.pdf`, `.xml`, `.html` | Representación en un formato determinado |
| `.es`, `.en`, `.pt` | Selección de idioma |
| `.es.pdf` | Combinación de idioma y formato |
| `.1`, `.current`, `.latest`, `.first`, `.previous`, `.next` | Selección de versión |
| `?`, `?erc` | Electronic Resource Citation (ERC) |
| `??`, `?erc-support` | ERC e información sobre los compromisos de persistencia del NAAN |
| `?info`, `?cite` | Información descriptiva y bibliográfica |
| `?formats`, `?languages`, `?versions` | Inventarios de formatos, idiomas y versiones |
| `?all` | Inventario de información y representaciones |

La disponibilidad de los calificadores depende de los recursos y metadatos registrados en OPS. Para consultas ERC mediante resolvedores externos se recomiendan las formas explícitas `?erc` y `?erc-support`.

### Citación y negociación de contenido

Integración con Citation Style Language (CSL) para incorporar ARK, o ARK y DOI, en las citas bibliográficas. El servicio `?info` recupera metadatos de la versión seleccionada del preprint.

| Formato | Tipo de contenido HTTP |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

El formato puede solicitarse mediante la cabecera `Accept` o el parámetro `format` (por ejemplo, `?info&format=csl-json`). La selección explícita tiene prioridad; la negociación considera los valores `q`, utiliza `Vary: Accept` y contempla HTTP 406 para formatos no disponibles. Las exportaciones bibliográficas dependen de los formatos disponibles en el servicio.

El gancho `SimpleARK::info` (contrato 1) permite que otros plugins de PKP amplíen las respuestas HTML y JSON con información pública adicional.

### API y portabilidad

- **API de Simple ARK:** conexión mediante HTTPS y token de autenticación para acuñar identificadores y sincronizar vinculaciones con el aplicativo autónomo.
- **Exportación TSV:** archivo con tres columnas: ARK, tipo de vinculación (`z OPS`) y URL canónica de la versión. Facilita la conservación de las vinculaciones y su importación en Simple ARK. Revise la visibilidad de los registros antes de importarlos en un resolvedor público o compartirlos.

### Interfaz

Interfaz en español, inglés, portugués, portugués de Brasil, francés y árabe. Incluye un bloque opcional de ayuda pública sobre el uso avanzado de ARK, visible en los temas y páginas que muestran la barra lateral nativa de OPS.

## Autoría y licencia

**Autor, desarrollador y titular de los derechos de autor del código propio:** Ismael Cáceres-Correa.

**Organización:** Sociedad Realidad e Historia, Concepción, Chile.

El código propio se distribuye bajo la GNU Affero General Public License versión 3 (AGPL-3.0-only). Los componentes de terceros conservan sus respectivas licencias. Consulte [LICENSE](LICENSE), [LICENSING.md](LICENSING.md) y [ATTRIBUTION.md](ATTRIBUTION.md).

## Recursos

- [Proyecto Simple ARK](https://github.com/realidadehistoria/simpleark)
- [Simple ARK — aplicativo autónomo](https://github.com/realidadehistoria/simpleark/tree/simpleark-php)
- [Open Preprint Systems](https://pkp.sfu.ca/software/ops/)
- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://ark.caicyt.gov.ar/)
- [Citation Style Language](https://citationstyles.org/)
