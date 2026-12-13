# Simple ARK

[![Español](https://img.shields.io/badge/Espa%C3%B1ol-0969da?style=for-the-badge)](./README.md) [![English](https://img.shields.io/badge/English-57606a?style=for-the-badge)](./README.en.md) [![Português](https://img.shields.io/badge/Portugu%C3%AAs-57606a?style=for-the-badge)](./README.pt-BR.md)

**Aplicativo autónomo para la acuñación, administración, vinculación y resolución de identificadores persistentes ARK.**

![Versión](https://img.shields.io/badge/versi%C3%B3n-2.0.0.0-0969da) ![PHP](https://img.shields.io/badge/PHP%20probado-8.4-777bb4) ![SQLite](https://img.shields.io/badge/base%20de%20datos-SQLite-003b57) [![Licencia](https://img.shields.io/badge/licencia-AGPL--3.0--only-16803c)](./LICENSE)

Proyecto desarrollado por Ismael Cáceres-Correa, en el marco de la Sociedad Realidad e Historia, Concepción, Chile.

## Presentación

Simple ARK es un aplicativo web de software libre desarrollado en PHP y SQLite para gestionar de forma autónoma identificadores persistentes ARK (Archival Resource Key). Permite acuñar identificadores, asociarlos a recursos digitales, administrar sus vinculaciones y ofrecer servicios públicos de resolución e información descriptiva.

El proyecto se fundamenta en principios de justicia tecnológica, autonomía e interoperabilidad. Está dirigido a revistas científicas, editoriales académicas, bibliotecas, archivos, museos, repositorios y proyectos de publicación o preservación digital, especialmente a instituciones con recursos económicos, humanos y tecnológicos limitados. Puede utilizarse con diferentes gestores de contenidos y con páginas web estáticas. La institución administra su infraestructura de identificación persistente desde Simple ARK, con independencia de la tecnología empleada para alojar los recursos identificados.

## Características técnicas

- Acuñación individual y masiva de ARK, con selección de hombros (*shoulders*).
- Estilos de generación secuencial y aleatoria, nombres numéricos y alfanuméricos y esquemas con caracteres de control.
- Configuración del NAAN y de las formas `ark:NAAN/name` y `ark:/NAAN/name`.
- Control de unicidad y reserva de nombres previamente registrados.
- Administración de identificadores emitidos y de sus vinculaciones.
- Resolvedor público con vinculaciones individuales y reglas de redirección por NAAN o por NAAN y hombro.
- Vinculación de representaciones mediante calificadores registrados.
- Metadatos ERC e inflexiones `?`, `?erc`, `??` y `?erc-support`.
- Delegación de solicitudes a Simple ARK (PubID).
- API HTTP con autenticación mediante tokens y permisos por cliente.
- Importación de vinculaciones mediante archivos TSV.
- Página de estado del servicio e interfaz en español, inglés, portugués, francés y árabe.

## Requisitos e instalación

| Componente | Requisito |
|---|---|
| Servidor | Alojamiento web con ejecución de PHP y soporte de rutas `PATH_INFO` para las URL directas del resolvedor |
| PHP | 8.0 o superior |
| Base de datos | SQLite mediante PDO (`pdo_sqlite`) |
| Sesiones | Sesiones PHP habilitadas |
| Almacenamiento | Directorio privado con permisos de escritura para la base de datos |
| Red | HTTPS para la API y acceso HTTPS al registro de autoridades NAAN para consultar compromisos de persistencia |

**Probado en PHP 8.4.** Se recomienda utilizar un entorno que reciba actualizaciones de seguridad.

1. Descargue el paquete de la versión correspondiente desde [Releases](https://github.com/realidadehistoria/simpleark/releases) y extraiga el directorio `simpleark` en su alojamiento web.
2. Abra `install.php` desde el navegador y establezca las credenciales de administración.
3. Ingrese al aplicativo y configure el NAAN, el estilo de acuñación y los hombros en la página de configuración.
4. Compruebe la resolución pública y los servicios que utilizará antes de poner la instalación en producción.

El instalador genera `config.php`, `installed.flag` y la base SQLite. La base debe permanecer fuera de todos los directorios accesibles públicamente. Si es necesario definir una ubicación diferente, utilice una ruta absoluta privada en `db_path`. Para actualizar una instalación existente, consulte [ACTUALIZACION.md](./ACTUALIZACION.md) y conserve la configuración y la base de datos.

## Acuñación y vinculaciones

Para acuñar identificadores, configure un NAAN (Name Assigning Authority Number) que esté autorizado a utilizar. La obtención de un NAAN es gratuita; consulte [ARK Alliance](https://arks.org/).

El aplicativo permite seleccionar el estilo de acuñación y, cuando corresponda, un hombro. Por ejemplo, en `ark:12345/br7123456`, `12345` representa el NAAN y `br7` el hombro. El hombro forma parte del nombre asignado.

Las vinculaciones asocian identificadores a las URL de los recursos y de sus representaciones. Pueden registrarse individualmente o importarse por lotes. Un ARK emitido puede conservarse sin vinculación hasta que su recurso esté disponible.

## Resolución

El punto de acceso público es `resolver/index.php`. Por ejemplo:

```text
https://example.org/simpleark/resolver/index.php/ark:12345/br7123456
```

Las reglas de redirección permiten administrar destinos por NAAN o por NAAN y hombro. Las vinculaciones individuales permiten asociar un identificador a un destino concreto. En ARK, la barra `/` expresa una relación jerárquica con un componente y el punto `.` expresa una variante. Las representaciones disponibles dependen de las vinculaciones y del sistema responsable de los recursos.

## Metadatos ERC e inflexiones

La opción **Metadatos ERC** permite registrar información descriptiva por ARK, independientemente de que el recurso ya tenga una URL vinculada.

| Campo ERC | Contenido |
|---|---|
| `who` | Persona o entidad responsable del recurso |
| `what` | Título o descripción del recurso |
| `when` | Fecha asociada al recurso |
| `where` | ARK del recurso, generado automáticamente |

Ejemplo de Electronic Resource Citation (ERC):

```text
erc:
who: Archivo Histórico Comunitario
what: Memoria de la comunidad
when: 2026
where: ark:12345/br7123456
```

| Solicitud | Respuesta del resolvedor autónomo |
|---|---|
| `ark:12345/br7123456?` | Metadatos ERC en texto plano |
| `ark:12345/br7123456?erc` | Metadatos ERC en texto plano |
| `ark:12345/br7123456??` | ERC y datos sobre el compromiso de persistencia |
| `ark:12345/br7123456?erc-support` | ERC y datos sobre el compromiso de persistencia |

Los servicios ERC locales están disponibles para los ARK registrados que cumplen las condiciones de disponibilidad del resolvedor. Los campos vacíos se expresan mediante `(:unav)`. La información sobre compromisos de persistencia se recupera del registro de autoridades NAAN, conservando sus valores y códigos, y distinguiendo un compromiso desconocido de un fallo de consulta. Se utiliza una caché privada temporal de las políticas.

Cuando un intermediario elimina el signo `?` final, utilice las inflexiones nombradas `?erc` y `?erc-support`.

## Integración con Simple ARK (PubID)

Simple ARK puede prestar servicios de acuñación y resolución a instalaciones de Open Journal Systems (OJS), Open Monograph Press (OMP) y Open Preprint Systems (OPS) mediante Simple ARK (PubID).

Cuando corresponde una regla de delegación hacia el resolvedor de PubID (`/simpleark/resolve/`), Simple ARK transfiere la solicitud completa con los calificadores y la inflexión solicitada. PubID interpreta la solicitud mediante los metadatos y las estructuras editoriales de la plataforma. Para las redirecciones ordinarias, Simple ARK proporciona sus propios servicios ERC.

Consulte el [proyecto general](https://github.com/realidadehistoria/simpleark/tree/main) para conocer las distribuciones y los entornos de prueba de los plugins PKP.

## API

El punto de acceso es `api/index.php`. La API utiliza solicitudes HTTPS `POST` con cuerpo JSON, autenticación `Authorization: Bearer <token>` y protocolo 2. El cliente debe indicar el NAAN y la operación solicitada.

| Operación | Función |
|---|---|
| `check` | Comprobar la conexión y consultar las capacidades del servicio |
| `mint_v2` | Solicitar la acuñación de un ARK |
| `import_bindings` | Importar vinculaciones |
| `sync` | Sincronizar vinculaciones según el protocolo del aplicativo |

Se pueden crear credenciales independientes por cliente, con modos de acuñación o resolución y controles de acceso. La administración permite revocar o renovar credenciales. La operación histórica `mint` está disponible para clientes que utilizan la autenticación heredada. Las operaciones por lotes admiten hasta 500 registros por solicitud.

## Importación y portabilidad

La importación TSV permite incorporar vinculaciones públicas procedentes de Simple ARK (PubID) u otros sistemas que generen un archivo con la estructura correspondiente. El archivo contiene tres columnas separadas por tabulaciones:

| Identificador | Tipo de vinculación | URL de destino |
|---|---|---|
| ARK | `z OJS` | Dirección pública del recurso |

Este ejemplo reproduce el formato de exportación de PubID para OJS. La importación permite conservar las asociaciones entre identificadores y recursos al trasladarlas a un resolvedor autónomo.

## Seguridad y mantenimiento

- Utilice HTTPS y credenciales administrativas robustas.
- Mantenga la base SQLite, las copias de seguridad y los archivos privados fuera del acceso público.
- Proteja los tokens de API y revise los permisos de sus clientes.
- Realice copias de seguridad coherentes de SQLite y de la configuración antes de actualizar el aplicativo.
- Compruebe las vinculaciones y la resolución después de cualquier migración.

## Autoría, licencia y código fuente

**Autor y desarrollador:** Ismael Cáceres-Correa.

**Titular de los derechos de autor de los desarrollos propios:** Ismael Cáceres-Correa.

**Organización:** Sociedad Realidad e Historia, Concepción, Chile.

El código propio se distribuye bajo la GNU Affero General Public License, versión 3 exclusivamente (`AGPL-3.0-only`). Consulte [LICENSE](./LICENSE) y [LICENSING.md](./LICENSING.md). Se conservan las licencias y los avisos de los componentes de terceros. Las versiones modificadas ofrecidas como servicio de red deben facilitar el acceso a su código fuente correspondiente conforme a la sección 13 de AGPLv3.

**Versión:** 2.0.0.0 · Primera versión pública.

**Repositorio:** https://github.com/realidadehistoria/simpleark

**Rama:** `simpleark-php`.

## Recursos de referencia

- ARK Alliance: https://arks.org/
- Name-to-Thing Resolver (N2T): https://n2t.net/
- ARK-CAICYT: https://ark.caicyt.gov.ar/
- Public Knowledge Project: https://pkp.sfu.ca/
- GNU AGPLv3: https://www.gnu.org/licenses/agpl-3.0.html

Los ARK y las URL empleados en los ejemplos son ficticios.
