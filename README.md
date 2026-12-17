<p align="center">
  <img src="./logo-dark.svg" alt="Simple ARK" width="450">
</p>



[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-57606a?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs%20do%20Brasil-57606a?style=for-the-badge)](./README.pt-BR.md)

**Infraestructura tecnológica para la gestión autónoma de identificadores persistentes ARK en la comunicación académica.**

Proyecto desarrollado por Ismael Cáceres-Correa, en el marco de la Sociedad Realidad e Historia, Concepción, Chile.

## Presentación

Simple ARK facilita la adopción, acuñación, administración, resolución y conservación de identificadores persistentes ARK (Archival Resource Key) en revistas científicas, editoriales académicas y servidores de preprints.

El proyecto se fundamenta en principios de justicia tecnológica, autonomía editorial e interoperabilidad. Está dirigido especialmente a revistas científicas que disponen de recursos económicos, humanos y tecnológicos limitados, incluidas aquellas que, por diferentes circunstancias, no pueden actualizar sus plataformas de gestión editorial. La compatibilidad retrospectiva permite que estas revistas incorporen y administren adecuadamente identificadores persistentes, conserven la identidad de sus publicaciones y dispongan de mecanismos para trasladar sus vinculaciones durante futuras migraciones tecnológicas.

Se recomienda utilizar plataformas y entornos de ejecución que reciban actualizaciones de seguridad.

## Componentes

- **Simple ARK:** aplicativo autónomo desarrollado en PHP y SQLite para la acuñación, administración, vinculación y resolución de identificadores ARK.
- **Simple ARK (PubID):** plugin de identificadores públicos para Open Journal Systems (OJS), Open Monograph Press (OMP) y Open Preprint Systems (OPS).
- **Simple ARK (PubID enrutador):** plugin complementario requerido por determinadas versiones antiguas de OJS. Su denominación en inglés es Simple ARK Route Bridge.

Simple ARK (PubID) puede funcionar autónomamente o establecer una conexión mediante API con el aplicativo Simple ARK.

## Versiones y entornos de prueba

Las siguientes distribuciones fueron desarrolladas y validadas funcionalmente en instalaciones operativas de los aplicativos de Public Knowledge Project (PKP).

| Plataforma | Versión de Simple ARK (PubID) | Versiones probadas | PHP | Enrutador requerido |
|---|---|---|---|---|
| OJS 3.5.x | 2.0.0.0 | 3.5.0-5, 3.5.0-6 y 3.5.0-7 | 8.4 | No |
| OMP 3.5.x | 2.0.0.0 | 3.5.0-5, 3.5.0-6 y 3.5.0-7 | 8.4 | No |
| OPS 3.5.x | 2.0.0.0 | 3.5.0-5 y 3.5.0-6 | 8.4 | No |
| OJS 3.4.x | 1.1.0.0 | 3.4.0-10 | 8.4 | No |
| OJS 3.3.x | 1.0.0.3 | 3.3.0-15 | 7.4 | No |
| OJS 3.3.x | 1.0.0.3 | 3.3.0-22 | 8.4 | No |
| OJS 3.2.x | 1.0.0.2 | 3.2.1-5 | 7.4 | No |
| OJS 3.1.x | 1.0.0.1 | 3.1.2-4 | 7.4 | Sí |
| OJS 3.0.x | 1.0.0.0 | 3.0.2 | 5.6 | Sí |
| OJS 2.4.x | 0.1.0.0 | 2.4.8-5 | 5.6 | Sí |

**Fecha de consolidación:** 12 de diciembre de 2026.

- 9 distribuciones de Simple ARK (PubID).
- 3 distribuciones complementarias del enrutador.
- 7 familias de versiones de OJS.
- 3 aplicativos PKP.
- 11 combinaciones de plataforma, versión y PHP probadas.
- 3 generaciones de PHP: 5.6, 7.4 y 8.4.

Las versiones indicadas corresponden a los entornos efectivos de validación. Otras combinaciones de versiones de PKP y PHP requieren pruebas adicionales.

## Código fuente, versiones y descargas

Cada distribución dispone de su propia rama de código fuente, documentación README, página de publicación (Release) y paquete descargable. Seleccione la distribución correspondiente a su plataforma y versión.

| Plataforma | Versión | Código fuente | Release | Descarga directa |
|---|---|---|---|---|
| OJS 3.5.x | 2.0.0.0 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/ojs-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.5-v2.0.0.0/ojs-3.5-simplearkpubid.tar.gz) |
| OMP 3.5.x | 2.0.0.0 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/omp-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/omp-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/omp-3.5-v2.0.0.0/omp-3.5-simplearkpubid.tar.gz) |
| OPS 3.5.x | 2.0.0.0 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/ops-3.5) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ops-3.5-v2.0.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ops-3.5-v2.0.0.0/ops-3.5-simplearkpubid.tar.gz) |
| Simple ARK PHP (aplicativo autónomo) | 2.0.0.0 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/simpleark-php) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/simpleark-php-v2.0.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/simpleark-php-v2.0.0.0/simpleark-2.0.0.0.zip) |
| OJS 3.4.x | 1.1.0.0 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/ojs-3.4) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.4-v1.1.0.0) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.4-v1.1.0.0/ojs-3.4-simplearkpubid.tar.gz) |
| OJS 3.3.x | 1.0.0.3 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/ojs-3.3) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.3-v1.0.0.3) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.3-v1.0.0.3/ojs-3.3-simplearkpubid.tar.gz) |
| OJS 3.2.x | 1.0.0.2 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/ojs-3.2) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.2-v1.0.0.2) | [TAR.GZ](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.2-v1.0.0.2/ojs-3.2-simplearkpubid.tar.gz) |
| OJS 3.1.x | 1.0.0.1 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/ojs-3.1) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.1-v1.0.0.1) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.1-v1.0.0.1/simpleark-ojs-3.1-v1.0.0.1.zip) |
| OJS 3.0.x | 1.0.0.0 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/ojs-3.0) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-3.0-v1.0.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-3.0-v1.0.0.0/simpleark-ojs-3.0-v1.0.0.0.zip) |
| OJS 2.4.x | 0.1.0.0 | [Código fuente](https://github.com/realidadehistoria/simpleark/tree/ojs-2.4) | [Release](https://github.com/realidadehistoria/simpleark/releases/tag/ojs-2-v0.1.0.0) | [ZIP](https://github.com/realidadehistoria/simpleark/releases/download/ojs-2-v0.1.0.0/simpleark-ojs-2-v0.1.0.0.zip) |

**Todas las versiones publicadas en GitHub:** https://github.com/realidadehistoria/simpleark/releases

### Distribución y preservación a través de Zenodo

Todos los paquetes de las versiones publicadas, incluidos sus códigos fuente, también se distribuyen a través de Zenodo para facilitar el acceso, la citación académica y la preservación del software a largo plazo.

| Idioma | DOI |
|---|---|
| English | [10.5281/zenodo.25144671](https://doi.org/10.5281/zenodo.25144671) |
| Español | [10.5281/zenodo.25144679](https://doi.org/10.5281/zenodo.25144679) |
| Português | [10.5281/zenodo.25144632](https://doi.org/10.5281/zenodo.25144632) |


## Documentación y guías de uso

Para facilitar la implementación y gestión autónoma de identificadores persistentes ARK, se encuentran disponibles las siguientes guías de acceso abierto en Zenodo:

- [Cómo solicitar un NAAN: guía práctica para la implementación de identificadores persistentes ARK](https://doi.org/10.5281/zenodo.25220409).
- [Cómo instalar, configurar y usar Simple ARK (PubID): manual para OJS, OMP y OPS](https://doi.org/10.5281/zenodo.25314229).

## Nota aclaratoria sobre la numeración de las versiones del plugin para OJS

Todas las versiones del plugin para OJS ofrecen las mismas capacidades tecnológicas y funcionalidades, tanto para la gestión de los identificadores como para su uso público. La numeración asignada a cada versión del plugin no responde a distintas etapas de desarrollo ni representa diferencias en su grado de madurez tecnológica, puesto que todas fueron liberadas simultáneamente.

La numeración, comprendida entre las versiones 0.1.0.0 y 2.0.0.0, responde exclusivamente a una decisión técnica destinada a garantizar que las revistas científicas puedan actualizar el plugin directamente desde la interfaz de usuario de OJS cuando migren a una versión más reciente de esta plataforma, evitando que el sistema rechace la actualización debido a la numeración del plugin.

Por consiguiente, una versión con una numeración inferior no implica menores capacidades, funcionalidades limitadas ni un desarrollo menos avanzado. Todas estas distribuciones son funcionalmente equivalentes y se diferencian únicamente por las adaptaciones técnicas necesarias para garantizar su compatibilidad con las respectivas versiones de OJS.

Las versiones cuya numeración sea superior a 2.0.0.0 sí corresponderán a etapas posteriores de desarrollo tecnológico del plugin y, por tanto, podrán incorporar mejoras, nuevas funcionalidades o ampliaciones de sus capacidades.

## Características técnicas

### Acuñación y administración

- Acuñación autónoma de identificadores ARK.
- Asignación manual de identificadores existentes.
- Acuñación mediante API.
- Configuración de NAAN y NMA.
- Diferentes estilos de generación de identificadores.
- Identificadores alfanuméricos y numéricos.
- Generación con caracteres de control.
- Configuración de hombros (*shoulders*).
- Hombros diferenciados según las estructuras editoriales disponibles en cada aplicativo.
- Control de unicidad de identificadores en la instalación.
- Asignación individual y masiva.
- Reasignación y eliminación controlada de identificadores.
- Compatibilidad con ARK-CAICYT.

### Objetos identificables

| Aplicativo | Objetos |
|---|---|
| OJS | Artículos y números |
| OMP | Libros y capítulos |
| OPS | Preprints |

Las versiones editoriales pueden recibir identificadores independientes cuando la arquitectura nativa del aplicativo permite su gestión.

### Resolución avanzada

- Resolvedor local integrado.
- Resolución mediante NMA externos.
- Resolución delegada entre Simple ARK y Simple ARK (PubID).
- Compatibilidad con N2T y ARK-CAICYT.
- Compatibilidad con rutas históricas de resolución.
- Equivalencia de guiones en los identificadores.
- Calificadores de idioma, formato, componente y versión.
- Resolución de representaciones documentales locales y remotas.
- Combinación de calificadores e inflexiones.
- Recuperación progresiva de antecesores.
- Control de disponibilidad pública de los recursos.
- Página de estado del servicio.
- Respuestas HTTP de acuerdo con el resultado de la resolución.

### Calificadores e inflexiones

Simple ARK permite solicitar representaciones específicas de un recurso y recuperar información mediante la extensión de su identificador.

| Ejemplo de solicitud | Función |
|---|---|
| `ark:12345/a000001` | Recurso principal |
| `ark:12345/a000001.pdf` | Representación PDF |
| `ark:12345/a000001.xml` | Representación XML |
| `ark:12345/a000001.html` | Representación HTML |
| `ark:12345/a000001.es` | Representación o interfaz en español |
| `ark:12345/a000001.en.pdf` | Representación PDF en inglés |
| `ark:12345/a000001.guc.pdf` | Representación PDF en wayuúnaiki |
| `ark:12345/a000001.latest` | Última versión |
| `ark:12345/a000001.first` | Primera versión |
| `ark:12345/a000001.previous` | Versión anterior |
| `ark:12345/a000001.next` | Versión siguiente |
| `ark:12345/a000001?info` | Información descriptiva y bibliográfica |
| `ark:12345/a000001?erc` | Electronic Resource Citation |
| `ark:12345/a000001?erc-support` | Información sobre el compromiso de persistencia |
| `ark:12345/a000001?formats` | Formatos disponibles |
| `ark:12345/a000001?languages` | Idiomas disponibles |
| `ark:12345/a000001?versions` | Versiones disponibles |
| `ark:12345/a000001?partof` | Recurso superior |
| `ark:12345/a000001?all` | Inventario de información y representaciones |

Los identificadores utilizados en estos ejemplos son ficticios. La disponibilidad de cada calificador e inflexión depende del tipo de recurso, sus metadatos y las capacidades nativas de la plataforma.

### Información bibliográfica y negociación de contenido

El servicio público `?info` proporciona información descriptiva y bibliográfica mediante los metadatos registrados en los aplicativos PKP.

Admite negociación de contenido HTTP mediante la cabecera `Accept` y selección explícita mediante el parámetro `format`.

| Formato | Tipo de contenido |
|---|---|
| HTML | `text/html` |
| JSON | `application/json` |
| CSL-JSON | `application/vnd.citationstyles.csl+json` |
| ERC | `text/plain` |
| RIS | `application/x-research-info-systems` |
| BibTeX | `application/x-bibtex` |

El parámetro `format` tiene prioridad sobre la negociación mediante `Accept`. La negociación considera los valores de calidad HTTP (`q`), utiliza la cabecera `Vary: Accept` y contempla la respuesta HTTP 406 cuando no existe un formato aceptable.

Ejemplos:

- `ark:12345/a000001?info&format=csl-json`
- `ark:12345/a000001?info&format=ris`
- `ark:12345/a000001?info&format=bibtex`

La disponibilidad de metadatos bibliográficos estructurados establece las bases para la interoperabilidad con gestores de referencias bibliográficas y el futuro desarrollo de ARK for Zotero.

### Citación académica

- Incorporación del ARK a las referencias bibliográficas.
- Configuración de referencias con ARK o con ARK y DOI.
- Integración con Citation Style Language (CSL) en las plataformas compatibles.
- Integración con los formatos nativos de citación de OJS 3.0.
- Exportación de metadatos para gestores bibliográficos.
- Generación de referencias bibliográficas básicas mediante el servicio de información.

La integración con CSL reutiliza los componentes bibliográficos disponibles en PKP. OJS 2 dispone de citación mediante las inflexiones de Simple ARK; la integración con sus formatos nativos permanece pendiente.

### API e interoperabilidad

Simple ARK (PubID) dispone de dos interfaces de comunicación:

| API | Función |
|---|---|
| Simple ARK | Comunicación con el aplicativo autónomo para la acuñación de identificadores y la gestión de vinculaciones. |
| JATS Studio | Consulta y solicitud de identificadores ARK desde el entorno de producción editorial. |

Las API utilizan mecanismos de autenticación mediante tokens y controles de acceso por contexto editorial.

### Exportación y portabilidad

Todas las distribuciones de Simple ARK (PubID) incorporan exportación TSV de las vinculaciones públicas.

La estructura del archivo contiene tres columnas separadas por tabulaciones:

| Identificador | Tipo de vinculación | URL canónica |
|---|---|---|
| ARK asignado | z OJS | Dirección pública del recurso |

La exportación facilita la migración entre plataformas, la conservación de vinculaciones y la importación de registros en resolvedores externos.

## Arquitectura e integración con PKP

Simple ARK (PubID) utiliza la categoría nativa de plugins de identificadores públicos de PKP.

Los identificadores se almacenan mediante la propiedad `pub-id::ark` en las estructuras de metadatos correspondientes a cada generación de los aplicativos.

La implementación contempla:

- Aislamiento de la configuración por contexto editorial.
- Reutilización de los objetos y metadatos nativos de PKP.
- Adaptación a las diferentes capas de acceso a bases de datos.
- Compatibilidad con las generaciones correspondientes de Smarty.
- Internacionalización mediante los mecanismos nativos de cada plataforma.
- Controles de permisos y protección de operaciones administrativas.
- Compatibilidad con las restricciones de acceso a publicaciones.
- Funcionamiento sin modificaciones en el código fuente del núcleo de PKP.

## Validación funcional

El desarrollo comprende pruebas estáticas, pruebas de componentes, comprobaciones de almacenamiento y validación funcional en instalaciones operativas.

Las principales áreas de validación han sido:

| Área | Pruebas |
|---|---|
| Instalación | Instalación, habilitación y configuración del plugin |
| Almacenamiento | Registro y recuperación de identificadores mediante metadatos nativos |
| Acuñación | Generación local, asignación manual y generación mediante API |
| Unicidad | Detección de identificadores duplicados |
| Operaciones masivas | Asignación, reasignación y eliminación |
| Resolución | Resolución local, externa, histórica y delegada |
| Calificadores | Idiomas, formatos, componentes y versiones cuando corresponde |
| Inflexiones | Consultas informativas y bibliográficas |
| Representaciones | Galeradas locales y remotas |
| Acceso | Restricciones de visibilidad y aislamiento entre contextos |
| Citación | Generación de referencias con ARK |
| Interoperabilidad | API con Simple ARK y JATS Studio |
| Portabilidad | Exportación TSV |
| ARK-CAICYT | Asignación y resolución de identificadores compatibles |

La integración con ARK-CAICYT fue validada en todas las versiones y para todas las de módulos PKP. CSL-JSON y RIS también fueron probados.

El alcance de las pruebas depende de las funcionalidades disponibles en cada plataforma. Nuestros recursos limitados no permiten declarar una auditoría integral de seguridad ni una certificación de todas las combinaciones posibles, cada editor/a debe tomar las medidas necesarias de pruebas al momento de instalar.

## Instalación

Seleccione la distribución correspondiente a la versión de su aplicativo PKP e instale el paquete desde la administración de plugins.

Las siguientes familias de OJS requieren dos módulos instalables:

| Plataforma | PubID | Enrutador |
|---|---|---|
| OJS 3.1.x | Requerido | Requerido |
| OJS 3.0.x | Requerido | Requerido |
| OJS 2.x | Requerido | Requerido |

Los dos módulos se distribuyen conjuntamente y se instalan de manera independiente en sus respectivas categorías:

- `plugins/pubIds/simplearkpubid/`
- `plugins/generic/simplearkroutebridge/`

La distribución para OJS 2.x incluye adicionalmente una sentencia SQL de recuperación del registro de ambos módulos en la tabla `versions`. Su utilización se reserva para instalaciones que presenten problemas de registro de los plugins. Se requiere una copia de seguridad previa.

## Compatibilidad retrospectiva

Las distribuciones para plataformas antiguas tienen como propósito facilitar la identificación persistente de publicaciones existentes, la continuidad de sus vinculaciones y su futura migración tecnológica.

Las versiones antiguas de OJS y PHP pueden presentar vulnerabilidades de seguridad debido a la finalización de sus ciclos de mantenimiento. Se recomienda actualizar las plataformas cuando existan las condiciones técnicas y económicas necesarias. En casos extremos, el uso de Simple ARK (PubID) en OJS antiguos puede útil para descargar la TSV con todas los ARK y sus vinculaciones de tal forma que se puedan redirigir rutas perdidas durante migraciones.

## Desarrollo futuro en el contexto Simple ARK

- Historial de identificadores y vinculaciones.
- Gestión de registros retirados.
- ARK for Zotero.
- Ampliación de las pruebas de interoperabilidad bibliográfica.
- Adaptación a futuras generaciones de los aplicativos PKP.

## Autoría y desarrollo

**Autor y desarrollador:** Ismael Cáceres-Correa.

**Titular de los derechos de autor de los desarrollos propios:** Ismael Cáceres-Correa.

**Organización:** Sociedad Realidad e Historia, Concepción, Chile.

**Repositorio:** https://github.com/realidadehistoria/simpleark

Las condiciones de distribución y reutilización se establecen en las licencias que acompañan a cada componente del proyecto.

## Recursos de referencia

- ARK Alliance: https://arks.org/
- Name-to-Thing Resolver (N2T): https://n2t.net/
- ARK-CAICYT: https://id.caicyt.gov.ar/index.php/
- Public Knowledge Project: https://pkp.sfu.ca/
- Citation Style Language: https://citationstyles.org/

## Declaración de transparencia sobre el uso de inteligencia artificial generativa

Simple ARK es un proyecto concebido y dirigido por Ismael Cáceres-Correa, profesor de Historia y Geografía, licenciado en Educación y dedicado también a la gestión editorial de revistas científicas, cuya formación profesional no corresponde al ámbito de la ingeniería informática. Se considera importante declararlo por razones de honestidad y transparencia, pero también para demostrar que es posible emprender proyectos tecnológicos independientes aprovechando las posibilidades que ofrecen las tecnologías de nuestro tiempo.

El desarrollo del proyecto se realizó con asistencia de herramientas de inteligencia artificial generativa, principalmente ChatGPT, de OpenAI, mediante un proceso iterativo de diseño, implementación, experimentación, evaluación y corrección. Los primeros trabajos de desarrollo documentados se remontan al 5 de noviembre de 2024. Durante 2025, el proyecto adoptó su denominación actual y, desde ese mismo año, el software se ha utilizado en entornos de producción de cuatro revistas científico-académicas. La primera distribución pública de Simple ARK se realizó el 13 de diciembre de 2026.

### Participación de la inteligencia artificial

- **Conceptualización y diseño:** asistencia en la evaluación de las propuestas del autor, exploración de alternativas técnicas y definición de soluciones informáticas.
- **Investigación documental:** análisis de documentación técnica, especificaciones de ARK y estructuras de los aplicativos de PKP.
- **Desarrollo de software:** generación y modificación de código fuente, adaptación a diferentes entornos tecnológicos, identificación de errores y propuestas de optimización.
- **Evaluación:** asistencia en el diseño de pruebas, análisis de resultados, identificación de limitaciones y formulación de soluciones.
- **Documentación:** asistencia en la redacción, revisión, organización y traducción de la documentación técnica.

### Autoría intelectual y participación humana

La concepción del proyecto, la identificación de las necesidades que motivaron su desarrollo, su fundamentación social, la definición de sus objetivos, los requerimientos funcionales y las decisiones sobre el comportamiento del software corresponden a su autor.

El conocimiento adquirido mediante la experiencia en la gestión editorial y el uso cotidiano de los aplicativos de PKP orientó el desarrollo de Simple ARK. Las propuestas generadas mediante inteligencia artificial fueron sometidas a procesos iterativos de evaluación, aceptación, modificación o rechazo, de acuerdo con los objetivos y criterios establecidos por el autor.

El autor estudió la documentación técnica, prestando especial atención a las licencias de software, las condiciones de compatibilidad entre plataformas, las especificaciones de ARK y los mecanismos de seguridad de las instalaciones. Identificó contradicciones, cuestionó propuestas técnicas y planteó alternativas cuando la inteligencia artificial sugirió desarrollos innecesariamente complejos para situaciones que podían resolverse mediante tecnologías y procedimientos más sencillos.

Las pruebas funcionales en instalaciones operativas fueron realizadas por el autor, quien evaluó los resultados, identificó problemas, solicitó las correcciones correspondientes y determinó la aceptación de las distintas versiones y su preparación para la distribución pública.

### Responsabilidad

El autor asume la responsabilidad por las decisiones adoptadas durante el desarrollo, las funcionalidades incorporadas y la publicación del software. Se reconoce expresamente la participación de la inteligencia artificial en la producción del código fuente y la documentación, respetando asimismo la autoría y las licencias de los componentes de terceros incorporados al proyecto.

Esta declaración se inspira en el Modelo de Declaración de Transparencia sobre el Uso de Inteligencia Artificial (AITD) v1.1 de Santamarina, Authier y Sohail (2026), adaptado al contexto del desarrollo de software.

https://doi.org/10.5281/zenodo.18601557
