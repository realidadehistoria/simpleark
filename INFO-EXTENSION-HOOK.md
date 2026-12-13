# Simple ARK (PubID): extensión pública de `?info`

Contrato de integración **1** — adaptado a OJS 3.3.x; compatible con el contrato 1 de la familia 3.5.x.

## Registro y ejecución

El gancho nativo de PKP `SimpleARK::info` se ejecuta una vez por consulta informativa válida en formato HTML o JSON ampliado, después de la resolución, comprobaciones de contexto/visibilidad y construcción de metadatos. No se ejecuta al resolver un ARK ordinario, ante recursos no encontrados o para CSL-JSON, ERC, RIS y BibTeX. No modifica la respuesta de estos formatos ni el ARK resuelto. La integración no requiere activar un ajuste en PubID. Un plugin proveedor debe registrar su callback durante su registro normal en el contexto pertinente, antes de que se ejecute el handler público; debe respetar su propia habilitación y permisos por contexto. No se requiere instalar Evidentia.

Ejemplo dentro del método de registro de un plugin PKP (usar `HookRegistry`):

```php
HookRegistry::register('SimpleARK::info', function ($hook, $args): bool {
    $context = $args[0];
    $extensions =& $args[1];
    // Ejemplo ficticio. En producción comprobar habilitación, contexto,
    // identidad/version y visibilidad pública de cada registro.
    $extensions['example.history'] = [
        'data' => [
            'records' => [
                ['event' => 'publication', 'date' => '2026-01-15'],
            ],
        ],
        'sections' => [
            [
                'title' => 'Historial editorial',
                'paragraphs' => ['Registro de ejemplo.'],
                'items' => [
                    ['label' => 'Publicación', 'text' => '15 de enero de 2026',
                     'url' => 'https://example.org/records/1'],
                ],
            ],
        ],
    ];
    return false;
});
```

El primer argumento es el nombre del hook; el segundo es el array de argumentos de OJS 3.3: en la posición 0 está el contexto y en la posición 1 el acumulador por referencia. Retornar `false` para permitir otros proveedores. No imprimir contenido, enviar cabeceras, cambiar el estado HTTP, redirigir ni terminar la ejecución. No reemplazar las contribuciones de otros proveedores. Identificar el proveedor con una clave única (por ejemplo `evidentia` o `org.example.history`). No llamar recursivamente a `?info`.

## Datos de contexto (contrato 1)

| Clave | Tipo y significado |
|---|---|
| `contractVersion` | entero `1` |
| `platform` | `ojs`, `ops`, `omp` |
| `contextId` | entero: revista, servidor o sello |
| `locale` | idioma de interfaz activo de PKP |
| `format` | `html` o `json` |
| `type` | `article`, `issue`, `preprint`, `book`, `chapter` |
| `ark` | identificador del objeto/version efectivamente descrito (puede ser calificado si la versión no tiene ARK autónomo) |
| `requestedArk` | identificador solicitado, incluidos calificadores |
| `submissionId` | entero o null (números OJS) |
| `issueId` | entero para números OJS; null para otros objetos |
| `publicationId` | entero o null para números |
| `chapterId` | entero de capítulo en la versión resuelta o null |
| `sourceChapterId` | entero de la familia de capítulos o null |
| `version` | entero de versión resuelta o null |
| `requestedVersion` | entero de versión solicitada explícitamente o null |
| `metadata` | metadatos bibliográficos públicos normalizados que construye PubID |

El ARK solicitado y el resuelto no son necesariamente iguales (calificadores, antecesores y versiones). El proveedor no debe deducir la identidad del objeto a partir de una URL de representación ni confundir un capítulo con el libro. Los IDs internos son locales a una instalación. No debe tratar el idioma de interfaz como idioma de un archivo.

## Salida

El acumulador acepta hasta 16 proveedores; sus claves deben comenzar con letra minúscula ASCII y contener hasta 64 caracteres (`a-z`, `0-9`, `.`, `_`, `-`). Cada proveedor puede aportar `data` (array PHP serializable a JSON, hasta 128 KiB, profundidad máxima de codificación 32) y/o `sections` (lista de bloques de texto). Los datos se insertan exclusivamente en el JSON ampliado bajo `extensions.<provider>`. Si no hay datos adicionales, la clave `extensions` no aparece; CSL-JSON y demás exportaciones conservan su estructura original. El HTML añade las secciones después de la información nativa, usando las clases visuales existentes. No se admite HTML arbitrario: título, párrafos, etiquetas y descripciones se escapan y los enlaces se limitan a URL HTTP(S) válidas. Cada proveedor admite hasta 16 secciones, 32 párrafos y 64 elementos por sección; título 512 bytes, párrafo y descripción 16 KiB, etiqueta 1 KiB, URL 4 KiB. Los valores de texto deben ser UTF-8. Un bloque sin título o contenido válido no se muestra. El proveedor debe localizar sus textos; PubID no agrega cadenas traducibles.

La respuesta JSON puede verse con `?info&format=json` (si ya hay parámetros, añadir `&info&format=json`). También se conserva la negociación de contenido existente.

```json
{
  "ark": "ark:12345/example",
  "metadata": {"id": "ark:12345/example"},
  "extensions": {
    "example.history": {"records": [{"event": "publication", "date": "2026-01-15"}]}
  }
}
```

Ejemplo abreviado: no sustituye los campos nativos de la respuesta.

## Autonomía, límites y seguridad

- El gancho no consulta servicios externos por sí mismo ni registra hechos editoriales. Tampoco almacena información, habilita plugins, modifica la base de datos o incorpora una dependencia de Evidentia. El proveedor puede recurrir a su propia caché/registro local; cualquier API externa debe tener límites de tiempo y degradación controlada. Un callback PHP no puede ser interrumpido de forma segura por este contrato; evitar operaciones lentas.
- Los callbacks son código local de confianza, no una interfaz para ejecutar código remoto. Deben aportar únicamente datos públicos y autorizados. PubID valida forma y presentación, no verifica la verdad de los registros históricos. Las excepciones que llegan al colector se registran sin volcar datos privados y la respuesta nativa continúa. PKP puede capturar excepciones de callbacks internamente; no se garantiza rollback de efectos propios de un proveedor, por lo que debe construir sus datos antes de asignar su entrada.
- El contrato es de enriquecimiento aditivo, no de modificación de identidad, autorización, resolución ni metadatos nativos. Los eventos de asignación, reasignación y retiro y la respuesta para objetos retirados no están implementados aquí. Si en una actualización futura se amplía la visibilidad de estados retirados, el punto de extensión deberá conservar el contrato y respetar las nuevas comprobaciones.
- Para probar una integración: registrar un callback de ejemplo en un plugin de pruebas habilitado; solicitar HTML y JSON del mismo ARK y de una versión histórica; verificar la presencia de bloques/datos y la ausencia de cambios en las exportaciones normalizadas; deshabilitar el proveedor y repetir; probar un ARK inexistente y uno no público. No incluir registros ficticios en producción.
