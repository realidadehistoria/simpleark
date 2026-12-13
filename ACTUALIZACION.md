# Simple ARK PHP 2.0.0.0

Paquete autónomo preparado para la primera distribución pública. Autor y titular de los derechos de autor de los desarrollos propios: Ismael Cáceres-Correa. Sociedad Realidad e Historia, Concepción, Chile. Licencia del código propio: AGPL-3.0-only; consulte `LICENSE` y `LICENSING.md`.

## Instalación nueva

1. Extraiga el directorio `simpleark` en el alojamiento web. Se requiere PHP 8.0 o superior, PDO SQLite, sesiones y acceso HTTPS al registro de autoridades NAAN para consultar políticas. Use una versión de PHP que reciba actualizaciones de seguridad.
2. Abra `install.php`, cree las credenciales administrativas y configure el NAAN desde la interfaz. El instalador crea `config.php`, `installed.flag` y la base SQLite. El paquete no contiene ninguno de esos archivos.
3. La base SQLite debe permanecer fuera de todos los document roots, virtual hosts y aliases públicos, con permisos limitados al proceso PHP. Si el alojamiento no permite crear el directorio privado predeterminado, prepare `config.php` con una ruta absoluta privada `db_path` antes de instalar; no use un directorio público como alternativa.
4. Compruebe que la resolución pública, los vínculos, las reglas, los metadatos y la API funcionen en su instalación antes de utilizarla en producción.

## Actualización desde una instalación existente

- Respalde el directorio, `config.php`, `installed.flag` y SQLite mediante una copia coherente (SQLite backup o parada completa con checkpoint WAL). Conserve las credenciales y la base de datos. No vuelva a ejecutar el instalador.
- Sustituya el directorio del aplicativo por el de esta distribución y restituya los archivos de configuración y el indicador de instalación originales. Si copia archivos encima del directorio anterior, elimine manualmente `qr.php`, `naan.php`, `assets/qrcode.min.js` y `assets/qrcode_LICENSE.txt` del servidor. Los archivos ausentes en un archivo TAR no se borran automáticamente.
- La tabla `ark_erc` se crea de forma aditiva al acceder a la administración (o durante una instalación nueva). No se reescriben las tablas de ARK ni las vinculaciones existentes. El resolvedor público utiliza una conexión de solo lectura para la consulta de metadatos; antes de la migración muestra campos no disponibles.
- Mantenga la base de datos fuera del directorio público. Si necesita moverla, hágalo con el servicio detenido y actualice `db_path`. La protección `.htaccess` de `storage` no sustituye el almacenamiento privado. No utilice reset web: permanece bloqueado por seguridad de WAL e historial.

## Metadatos ERC

La opción **Metadatos ERC** aparece junto a Vinculaciones en los ARK emitidos y en las listas de identificadores sin vínculo y de vínculos existentes. Permite registrar `who`, `what` y `when` en texto; `where` se deriva del identificador y no se edita. Los campos vacíos se expresan como `(:unav)`. Los metadatos son públicos para un ARK local vigente y no reservado, incluso si todavía no tiene una URL vinculada.

Para un ARK local vigente y no reservado, incluso sin vínculo ni regla ordinaria, `?` y `?erc` devuelven ERC en texto plano. `??` y `?erc-support` devuelven ERC y el bloque de soporte generado con el cliente del registro NAAN que ya existía. Se conservan los códigos de política, y se diferencia el compromiso desconocido de una consulta fallida. Las políticas se consultan en el servicio oficial y se almacenan temporalmente en caché privada. Una consulta ERC ordinaria no necesita conexión externa. No se atribuyen metadatos ERC de un antecesor a un componente no registrado.

Ejemplos ficticios de solicitudes directas mediante ruta:

- `resolver/index.php/ark:12345/br7123456?`
- `resolver/index.php/ark:12345/br7123456??`
- `resolver/index.php/ark:12345/br7123456?erc`
- `resolver/index.php/ark:12345/br7123456?erc-support`

Alternativas de transporte: `resolver/index.php?ark=ark%3A12345%2Fbr7123456&erc=1` y `resolver/index.php?ark=ark%3A12345%2Fbr7123456&erc-support=1`. Algunos intermediarios eliminan el signo `?` terminal; en ese caso utilice las inflexiones nombradas.

La delegación a PubID conserva el ARK completo, sus calificadores y la operación solicitada mediante el transporte existente. No se han incorporado reglas dinámicas nuevas, nuevos mecanismos de SPT ni consultas HTTP a los destinos ordinarios.

## API y capacidades existentes

Se mantienen el protocolo 2 (`sync`, `mint_v2`), las credenciales por contexto, la transición del token histórico, la lógica de acuñación, la resolución ordinaria, las reglas por NAAN/hombro y las capacidades preexistentes. Use HTTPS. Si migra credenciales o clientes de API, conserve las asociaciones explícitas de ARK históricos y compruebe las vinculaciones públicas y las reservas privadas. La sincronización con PKP en el protocolo existente depende de las operaciones de sincronización del cliente; no se añaden eventos automáticos ni reconciliación de retiros en esta entrega. La API entrante de JATS Studio en PubID no forma parte de este aplicativo.

## Verificación de esta compilación

- Sintaxis de todos los PHP comprobada en PHP 8.4.24.
- Pruebas aisladas del selector del resolvedor, de las inflexiones, del serializador ERC y del tratamiento de respuestas de política NAAN: satisfactorias, con datos ficticios. No se consultó el servicio NAAN en vivo.
- No se ejecutaron pruebas integrales de la instalación, almacenamiento PHP/SQLite o API porque el entorno de comprobación no dispone de PDO SQLite. Tampoco se ejecutaron PHP 5.6 ni PHP 7.4. La base recibida contiene sintaxis y funciones de PHP 8; la compatibilidad retrospectiva requiere una intervención y pruebas específicas.
- La distribución se prepara limpia para pruebas de aceptación antes de la publicación. La versión y etiqueta de lanzamiento no constituyen una certificación de seguridad ni de compatibilidad.

## Código fuente

Repositorio previsto: https://github.com/realidadehistoria/simpleark — rama `simpleark-php`, etiqueta `simpleark-php-v2.0.0.0`. Publique la etiqueta correspondiente antes de la distribución pública y mantenga disponible el código fuente correspondiente a la versión desplegada, según la sección 13 de AGPLv3.
