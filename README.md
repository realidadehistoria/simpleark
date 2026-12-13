# Simple ARK (PubID) — OMP 3.5.x

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-57606a?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a?style=for-the-badge)](./README.pt-BR.md)

**Plugin para la acuñación, administración y resolución de identificadores persistentes ARK en Open Monograph Press (OMP).**

Proyecto desarrollado por Ismael Cáceres-Correa, en el marco de la Sociedad Realidad e Historia, Concepción, Chile.

## Presentación

Simple ARK (PubID) permite a las editoriales académicas gestionar identificadores ARK (Archival Resource Key) para sus libros, capítulos y versiones editoriales desde OMP. El proyecto promueve la justicia tecnológica, la autonomía editorial y la interoperabilidad mediante una infraestructura de identificación persistente accesible para editoriales con recursos económicos y técnicos limitados.

El plugin funciona autónomamente y admite la integración con el aplicativo Simple ARK mediante API.

## Versiones y entorno de pruebas

| Plugin | OMP | PHP |
|---|---|---|
| 2.0.0.0 | 3.5.0-5 | 8.4 |
| 2.0.0.0 | 3.5.0-6 | 8.4 |
| 2.0.0.0 | 3.5.0-7 | 8.4 |

## Instalación y configuración

1. Descargue el paquete instalable desde la [Release para OMP 3.5.x](https://github.com/realidadehistoria/simpleark/releases/tag/omp-3.5-v2.0.0.0).
2. Instálelo desde la administración de plugins de OMP y habilítelo en el sello editorial correspondiente. Su directorio es `plugins/pubIds/simplearkpubid/`.
3. Configure el NAAN, la modalidad de asignación, los hombros y la URL base de resolución (NMA).
4. Habilite la asignación de ARK para libros y capítulos según las necesidades del sello editorial.
5. Si utiliza un resolvedor externo, configure la delegación correspondiente y compruebe la resolución de los identificadores.

El NAAN puede solicitarse gratuitamente a través de [ARK Alliance](https://arks.org/). La URL base de resolución predeterminada es `https://n2t.net/`.

Antes de actualizar una instalación, realice un respaldo de la base de datos y los archivos. Las instalaciones de desarrollo que registren una versión superior a 2.0.0.0 requieren una normalización controlada del registro de versión, conservando los ajustes y los ARK asignados.

## Características técnicas

### Acuñación y administración

- ARK independientes para libros, capítulos y sus versiones editoriales.
- Asignación manual, acuñación local y acuñación mediante API.
- Generación secuencial alfanumérica o numérica, y generación aleatoria con caracteres de control.
- Hombros diferenciados para libros y capítulos de cada colección, incluidos los libros fuera de colección.
- Asignación, reasignación y eliminación individual o masiva.
- Control de unicidad en toda la instalación mediante bloqueos de base de datos.
- Detección de conflictos entre ARK preexistentes sin modificar sus asignaciones.
- Configuración independiente por sello editorial y almacenamiento mediante `pub-id::ark` en los metadatos nativos de OMP.

### Resolución

- Resolvedor local integrado y página de estado del servicio.
- Compatibilidad con N2T, ARK-CAICYT y resolución delegada mediante Simple ARK.
- Equivalencia de guiones en los nombres ARK, conservando la sintaxis de calificadores e inflexiones y los valores almacenados.
- Calificadores de idioma, formato y versión; identificación de versiones de capítulos mediante `source_chapter_id`.
- Resolución de representaciones locales de libros y capítulos y de formatos remotos asociados a libros.
- Comprobación de la visibilidad pública de los objetos y aislamiento entre sellos editoriales.

| Sufijo o inflexión | Función |
|---|---|
| `.pdf`, `.xml`, `.html` | Representación en un formato determinado |
| `.es`, `.en`, `.pt` | Selección de idioma |
| `.es.pdf` | Combinación de idioma y formato |
| `.1`, `.current`, `.latest`, `.first`, `.previous`, `.next` | Selección de versión |
| `?`, `?erc` | Electronic Resource Citation (ERC) |
| `??`, `?erc-support` | ERC e información sobre el compromiso de persistencia del NAAN |
| `?info`, `?cite` | Información descriptiva y bibliográfica |
| `?formats`, `?languages`, `?versions` | Inventarios de formatos, idiomas y versiones |
| `?partof` | Relación con el libro o la colección correspondiente |
| `?all` | Inventario de información y representaciones |

La disponibilidad de cada calificador depende de los recursos y metadatos registrados en OMP. Para las consultas ERC a través de resolvedores externos se recomiendan las formas explícitas `?erc` y `?erc-support`.

### Citación y negociación de contenido

Integración con Citation Style Language (CSL) para incorporar ARK, o ARK y DOI, a las citas bibliográficas. El servicio `?info` recupera los metadatos del libro o capítulo y de la versión correspondiente.

| Formato | Tipo de contenido HTTP |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

El formato puede solicitarse mediante la cabecera `Accept` o el parámetro `format` (por ejemplo, `?info&format=csl-json`). La selección explícita tiene prioridad; la negociación considera los valores `q` y utiliza `Vary: Accept`. Las solicitudes de formatos no disponibles reciben HTTP 406.

El gancho `SimpleARK::info` (contrato 1) permite que otros plugins de PKP amplíen las respuestas HTML y JSON con información pública adicional. Véase [INFO-EXTENSION-HOOK.md](INFO-EXTENSION-HOOK.md).

### API y portabilidad

- **API de Simple ARK:** conexión con el aplicativo autónomo para acuñar identificadores y sincronizar vinculaciones.
- **API de PubID:** acceso desde servicios externos, incluido JATS Studio, para solicitar ARK de libros y capítulos mediante HTTPS y tokens de autenticación por sello editorial.
- **Exportación TSV:** archivo de vinculaciones con tres columnas: ARK, tipo de vinculación (`z OMP`) y URL canónica. Permite conservar los registros e importarlos en Simple ARK. Revise la visibilidad de los registros antes de compartirlos o importarlos en un resolvedor público.

En determinadas configuraciones de OMP 3.5.x, la dirección de la API de PubID debe incluir el segmento de idioma del contexto (por ejemplo, `/es/simpleark/api`).

### Interfaz

Interfaz en español, inglés, portugués, portugués de Brasil, francés y árabe. Incluye un bloque opcional de ayuda pública sobre el uso avanzado de ARK, visible en los temas y páginas que muestran la barra lateral nativa de OMP.

## Autoría y licencia

**Autor, desarrollador y titular de los derechos de autor del código propio:** Ismael Cáceres-Correa.

**Organización:** Sociedad Realidad e Historia, Concepción, Chile.

El código propio se distribuye bajo la GNU Affero General Public License versión 3 (AGPL-3.0-only). Los componentes de terceros conservan sus respectivas licencias. Consulte [LICENSE](LICENSE), [LICENSING.md](LICENSING.md) y [ATTRIBUTION.md](ATTRIBUTION.md).

## Recursos

- [Proyecto Simple ARK](https://github.com/realidadehistoria/simpleark)
- [Simple ARK — aplicativo autónomo](https://github.com/realidadehistoria/simpleark/tree/simpleark-php)
- [Open Monograph Press](https://pkp.sfu.ca/software/omp/)
- [ARK Alliance](https://arks.org/)
- [N2T](https://n2t.net/)
- [ARK-CAICYT](https://ark.caicyt.gov.ar/)
- [Citation Style Language](https://citationstyles.org/)
