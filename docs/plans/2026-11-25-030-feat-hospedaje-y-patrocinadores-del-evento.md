# feat: Hospedaje y patrocinadores del evento

- **Fecha:** 2026-11-25
- **Estado:** Terminado (2026-12-02)
- **Esfuerzo:** M
- **Deuda relacionada:** ninguna

## 1. Objetivo y alcance

El equipo del evento necesita registrar dónde puede hospedarse la gente y qué organizaciones patrocinan el evento. Se agregan dos secciones al menú lateral del evento, «Hospedaje» y «Patrocinadores», cada una con su lista y su alta, edición y eliminación, igual que «Ponentes» (plan 021).

**Dentro:** hospedaje (nombre, dirección, descripción, enlace de reserva, tarifa o código de descuento, galería de hasta 10 imágenes, orden); patrocinadores (nombre, logotipo opcional, nivel como categoría del evento, sitio web, orden) con su catálogo de categorías («Nivel»); permisos y aislamiento por organización; auditoría; textos en español e inglés.

**Fuera:** mostrar hospedaje en la landing o en el sitio público (los **patrocinadores** sí se publican desde 2026-12-04, como el bloque «Patrocinadores» de la landing, agrupados por categoría: ver plan 033, DA-13); paquetes de patrocinio, contratos, cobranza y portal del patrocinador (R4, E-25); bloques de hotel con cupo (R4, E-28).

## 2. Punto de partida

El 2026-11-25 no existe ninguna tabla, modelo ni pantalla de hospedaje ni de patrocinadores. `docs/producto/glosario.md` ya nombra `Hotel` y `Sponsor` como conceptos del evento; la versión completa está prevista en R4. La sección «Ponentes» (plan 021) es el patrón de lista, modal y permisos que se reutiliza.

## 3. Decisiones

### DA-1 · Nombres y ámbito — se recomienda **`Lodging` y `Sponsor`, ámbito evento**

Cada ficha es de UN evento (con `organization_id` y `event_id`), como los ponentes. Cerrada el 2026-11-25: se usa `Lodging` para el hospedaje porque `Hotel` del glosario se reserva para el bloque con cupo de R4.

### DA-2 · Permisos — se recomienda **`lodgings.manage`, `sponsors.manage` y sus `.delete`**

Ver, crear y editar con `*.manage` (`org_admin` y `organizer`); eliminar con `*.delete` (solo `org_admin`), igual que `speakers`. El `reviewer` no ve nada. Cerrada el 2026-11-25.

### DA-3 · Logotipo — se recomienda **el disco `media` y `StoreProgramImage`**

Mismo manejo que la foto del ponente y el logotipo del evento: se decide por el contenido (JPEG, PNG o WebP; sin SVG), con tope de 2 MB, bajo la carpeta del evento. Cerrada el 2026-11-25. El hotel no llevaba foto; la galería se añadió el 2026-11-25 (DA-5).

### DA-4 · Borrado — se recomienda **físico**

No hay datos personales ni historia que conservar; se elimina la fila y, en patrocinadores, su logotipo. La auditoría conserva identificadores. Cerrada el 2026-11-25.

### DA-5 · Imágenes del hospedaje — se recomienda **una tabla `lodging_images` y el mismo guardado por contenido**

Un hospedaje tiene hasta 10 imágenes (JPG, PNG o WebP de hasta 2 MB cada una), una fila por imagen con su `path` del disco `media` y su `position`. Se guardan con `StoreProgramImage` (nuevo tipo `LodgingImage`); quitar una imagen, reemplazar la galería o eliminar el hospedaje borra sus archivos DESPUÉS de confirmar la transacción. Las nuevas van al final; quitar no reordena. Cerrada el 2026-11-25 a petición del usuario.

### DA-6 · Nivel del patrocinador — se recomienda **un catálogo de categorías por evento (`sponsor_categories`)**

El texto libre «Nivel» se reemplaza por una categoría del evento que se elige en un selector (etiqueta «Nivel») y se administra desde el botón «Categorías», como las de ponentes. La categoría es opcional. `sponsors.level` se elimina: una migración de datos convierte cada valor distinto en categoría del evento y asigna cada patrocinador a la suya. Eliminar una categoría NO borra a los patrocinadores: quedan sin nivel (la Action los suelta antes de borrar; la clave foránea compuesta `restrict` es el respaldo). Se gestiona con `sponsors.manage` y eliminar con `sponsors.delete`. Cerrada el 2026-11-25 a petición del usuario.

### DA-7 · Preguntas del formulario por evento y módulo — se recomienda **una tabla `extra_field_definitions` y las respuestas en la columna JSON `extra_fields` de cada registro**

Las preguntas se definen UNA VEZ por evento y módulo (Hospedaje y Patrocinadores por separado) y son parte normal del formulario: todos los hoteles o patrocinadores del evento las muestran como un campo más, después de los campos fijos y en el orden de las preguntas; en el alta el formulario empieza vacío y cada registro guarda SUS respuestas (lo que se comparte es la pregunta, no los valores). Cada pregunta tiene título (hasta 120 caracteres), tipo, si es **obligatoria** y, según el tipo, su configuración; hasta 10 por evento y módulo. Tipos (los siete primeros con el nombre del `FieldType` del formulario de la convocatoria): `short_text` (hasta 500 caracteres), `long_text` (hasta 2000), `number` (mínimo y máximo opcionales), `date`, `checkbox`, `single_choice` y `multiple_choice` (opciones editables, hasta `FormDefinitionRules::MAX_OPTIONS`, cada una con un valor propio estable), `photo` (JPG, PNG o WebP de hasta 2 MB, por `StoreProgramImage`) y `file` (PDF de hasta 2 MB; se guarda por su contenido —cabecera `%PDF-`, tipo real y sin código pegado— en `events/{evento}/media/form_file/`). Se guardan en `extra_field_definitions` (`scope` `lodging` o `sponsor`, `label`, `type`, `required`, `config` json, `position`; ámbito evento con RLS) y las respuestas en `extra_fields` como mapa `{id de la pregunta: valor}` (texto, número, fecha `Y-m-d`, `true` para la casilla marcada —sin marcar equivale a sin respuesta—, el valor de la opción, la lista de valores o `{"path": ruta}` de un archivo; no hay tabla de respuestas porque solo se leen y escriben junto con su registro y no hay datos personales). Un botón «Preguntas del formulario» en la cabecera de Hospedaje y de Patrocinadores (reemplazado por el editor de la DA-8: hoy es «Editar formulario» y abre una página propia) abre una ventana, parecida al constructor de formularios de la convocatoria, para agregar, reordenar (arrastrando o con flechas) y quitar preguntas (`SaveExtraFieldDefinitions`; `lodgings.manage` o `sponsors.manage`: administrador y organizador). La lista que se guarda REEMPLAZA a la del evento y módulo: una pregunta con el `id` de una existente conserva su identidad y sus respuestas; su tipo no se edita (si cambia por otra vía, sus respuestas se descartan); al quitar una opción de una pregunta de elección, esa opción desaparece de las respuestas guardadas. Quitar una pregunta pide confirmación en la ventana, dice cuántos registros tienen respuesta y, al guardar, borra sus respuestas y sus archivos en todos los registros del evento; los archivos se borran DESPUÉS de confirmar la transacción. Al guardar un registro: una pregunta que no llega conserva su respuesta, un valor vacío la borra, un archivo se reemplaza con otro nuevo o se quita con su casilla (salvo que sea obligatoria), una pregunta obligatoria sin respuesta rechaza el guardado con su error junto al campo, y un identificador que no es de las preguntas del evento y módulo se ignora. La lógica compartida vive en `App\Support\Extras\ExtraFields`. Corregida el 2026-11-27: la primera versión (2026-11-26) daba a cada registro su propia lista libre de «datos adicionales»; el usuario pidió que las preguntas fueran del formulario general, borrables, obligatorias u opcionales y de más tipos. La migración `2026_12_01_100000_create_extra_field_definitions` crea la tabla y convierte lo que dejó la primera versión (una pregunta de texto corto o foto por cada par título sin distinguir mayúsculas y tipo, hasta 10 por evento y módulo; lo que no cabe se descarta y sus fotos se borran).

### DA-8 · Editor del formulario: una página con TODAS las preguntas, fijas y propias — se recomienda **ampliar `extra_field_definitions` con las filas de ajustes de los campos fijos**

El botón «Preguntas del formulario» (una ventana solo para agregar preguntas) se reemplaza por un botón **«Editar formulario»** en la cabecera de Hospedaje y de Patrocinadores que lleva a una PÁGINA propia (`EditEventSponsorForm` y `EditEventLodgingForm`, rutas `sponsor-form` y `lodging-form` del evento; `EditEventFormFields` es su base). La página es un editor como el de la convocatoria: una lista con TODAS las preguntas del formulario, en el orden en que salen, y debajo «Así se ve» (una vista de solo lectura con los campos visibles, su etiqueta, ayuda y obligatoriedad). Las preguntas son de dos clases: las **fijas** del módulo (Patrocinadores: nombre, nivel, sitio web, logotipo, orden; Hospedaje: nombre, dirección, descripción, enlace de reserva, tarifa o código, imágenes, orden) y las **propias** que agrega el evento (DA-7). De cada una se edita su **etiqueta** y su **texto de ayuda** (por idioma del evento), si es **obligatoria**, si se **muestra** y su **lugar** (arrastrando o con las flechas); las fijas también se reordenan, no se borran (se ocultan) y su tipo no cambia; las propias se agregan, se quitan (con la advertencia de DA-7: se borran sus respuestas y archivos en todos los registros del evento; no se puede deshacer) y su tipo solo se elige al crearlas. Restricciones: el **nombre** se muestra y se exige siempre; el **orden** nunca es obligatorio (vacío = al final).

Almacenamiento: la misma tabla `extra_field_definitions` guarda, con `fixed_key` (la columna del campo fijo), una fila de ajustes por cada campo fijo que se guardó desde el editor (`label` nula, `texts` con las etiquetas y ayudas por idioma que difieren de las de siempre, `required`, `visible` y `position`); una pregunta propia lleva además `visible` y `texts` (etiqueta de los demás idiomas y ayudas). Un solo orden (`position` desde 1) ordena fijas y propias. **Sin fila, un campo fijo es el de siempre**: su etiqueta y ayuda salen de `lang` en el idioma de quien mira, su lugar es el de siempre y solo el nombre es obligatorio; así lo ya guardado no cambia de aspecto y un texto igual al de siempre no se guarda (el campo sigue al idioma). `App\Support\Extras\FormFields` resuelve la lista (para las pantallas y las Actions); `SaveExtraFieldDefinitions` guarda la lista completa (los campos fijos nunca se borran; una lista de solo preguntas propias las pone después de los fijos); `FormFieldsEditor` arma la pantalla.

Las Actions de alta y edición respetan la definición (`FormFields::fixed`): un campo **oculto** no se pide ni se guarda (al editar conserva lo que ya tenía y lo que llegue se ignora); un campo **obligatorio** se exige con su etiqueta en el mensaje (el logotipo y las imágenes, con un archivo o con los que ya tenía); una regla nueva no invalida lo ya guardado al leerlo: solo se exige al editar el registro. El formulario de alta y edición muestra los campos en el orden y con las etiquetas del evento; la tabla oculta las columnas de los campos ocultos. Quién entra y quién guarda lo decide `ExtraFieldDefinitionPolicy` (`lodgings.manage` o `sponsors.manage`); un evaluador recibe 403 y un evento de otra organización, 404. La migración `2026_12_02_100000_add_form_settings_to_extra_field_definitions` agrega `fixed_key`, `visible` y `texts`, deja `label` nula para los campos fijos, crea el índice único `(event_id, scope, fixed_key)` y desplaza las preguntas ya creadas detrás de los campos fijos (5 en patrocinadores, 7 en hospedajes); `down` borra las filas fijas y deshace el desplazamiento sin pasar de la posición 1.

## 4. Contrato

Sin rutas JSON ni webhooks. Cambios de datos: tablas `lodgings` y `sponsors` (migración `2026_11_28_100000`), con RLS (`tenant_isolation`), clave foránea compuesta `(event_id, organization_id)` hacia `events` y disparador de `organization_id` inmutable. Páginas del panel: `/{evento}/lodgings` y `/{evento}/sponsors`. Migración de datos aparte para sembrar los permisos nuevos en las organizaciones existentes. Segunda entrega (2026-11-25, DA-5 y DA-6): migraciones `2026_11_29_100000` (tablas `lodging_images` y `sponsor_categories`, columna `sponsors.sponsor_category_id`, con RLS), `2026_11_29_100100` (datos: `level` pasa a categorías) y `2026_11_29_100200` (baja de `level`). Página nueva `/{evento}/sponsor-categories`, sin entrada propia en el menú (Patrocinadores sigue activa en ella).

## 5. Permisos, aislamiento y datos personales

| Pregunta | Respuesta |
|---|---|
| ¿Qué roles pueden hacer qué? | Ver, crear y editar: `org_admin` y `organizer`. Eliminar: `org_admin`. `reviewer`: nada. |
| ¿Qué Policy cubre cada acción y dónde se prueba? | `LodgingPolicy`, `SponsorPolicy` y `SponsorCategoryPolicy`; `LodgingTest`, `LodgingImagesTest`, `SponsorTest` y `SponsorCategoryTest`. |
| ¿Hay modelos nuevos con datos de una organización? | Sí, `Lodging`, `Sponsor`, `LodgingImage` y `SponsorCategory`, con `BelongsToOrganization`, RLS y clave foránea compuesta. |
| ¿El acceso cruza eventos o depende de `event_assignments`? | No; el evento sale de la ruta y uno de otra organización responde 404. |
| ¿Se guardan datos personales nuevos? | No: nombres comerciales, direcciones de negocio y enlaces. No se pide contacto de personas. |
| ¿Se suben archivos? | El logotipo del patrocinador y hasta 10 imágenes por hospedaje: JPEG, PNG o WebP, hasta 2 MB cada una, disco `media` privado. |
| ¿Hay dinero, pagos o webhooks? | No. La tarifa es un texto informativo. |
| ¿Se envían correos o notificaciones? | No. |
| ¿Qué se registra en la auditoría? | `lodging_created|updated|deleted` y `sponsor_created|updated|deleted` y `sponsor_category_created|updated|deleted` con identificadores y nombres de campos cambiados, sin valores. |

## 6. Estrategia por fases

| Fase | Qué se hace | Esfuerzo |
|---|---|---|
| F1 | Tablas, modelos, permisos, Policies y Actions con pruebas | M |
| F2 | Páginas del panel, entradas del menú y textos es/en con pruebas | M |
| F3 | Galería de imágenes del hospedaje y categorías («Nivel») del patrocinador, con migración de datos y pruebas | M |
| F5 | Editor del formulario: una página con todas las preguntas (fijas y propias), etiqueta, ayuda, obligatoria, visible y orden; las Actions lo respetan (DA-8, CA-030-21 a 24) | L |

## 7. Criterios de aceptación

- **CA-030-1:** *Dado* un administrador en un evento, *cuando* agrega un hospedaje con nombre, *entonces* aparece en la lista del evento con su orden y quedan auditados sus identificadores.
- **CA-030-2:** *Dado* un hospedaje, *cuando* se guarda con un enlace de reserva que no es http o https, o con el nombre vacío, *entonces* se informa el error junto al campo y no se guarda nada.
- **CA-030-3:** *Dado* un hospedaje, *cuando* el administrador lo edita o lo elimina, *entonces* el cambio se guarda y se audita, y los demás hospedajes no cambian.
- **CA-030-4:** *Dado* un administrador en un evento, *cuando* agrega un patrocinador con nombre, nivel, sitio web y logotipo, *entonces* aparece en la lista y el logotipo queda en el disco `media` del evento.
- **CA-030-5:** *Dado* un patrocinador, *cuando* el logotipo no es una imagen aceptable o el sitio web no es http o https, *entonces* se informa el error junto al campo y no se guarda nada ni queda un archivo huérfano.
- **CA-030-6:** *Dado* un patrocinador con logotipo, *cuando* se reemplaza o se quita el logotipo, o se elimina el patrocinador, *entonces* el archivo anterior se borra del disco.
- **CA-030-7:** *Dado* un `organizer`, *cuando* intenta eliminar un hospedaje o un patrocinador, *entonces* se le niega; un `reviewer` no puede ver ni gestionar ninguno de los dos.
- **CA-030-8:** *Dado* un evento de otra organización, *cuando* se abre su lista de hospedaje o patrocinadores, *entonces* responde 404 y ninguna Action modifica sus fichas.
- **CA-030-9:** *Dado* un usuario con permiso, *cuando* abre un evento, *entonces* el menú lateral muestra «Hospedaje» y «Patrocinadores» y cada uno lleva a su lista; sin permiso no aparecen.
- **CA-030-10:** *Dado* la matriz de roles, *cuando* se siembra una organización, *entonces* `lodgings.manage` y `sponsors.manage` van a `org_admin` y `organizer`, y `lodgings.delete` y `sponsors.delete` solo a `org_admin`.
- **CA-030-11:** *Dado* un patrocinador, *cuando* se guarda con un nivel que no es una categoría de este evento, *entonces* se informa el error junto al campo y no se guarda nada.
- **CA-030-12:** *Dado* un administrador u organizador, *cuando* agrega o edita una categoría de patrocinador con un nombre nuevo, *entonces* aparece en el catálogo del evento (y como opción del campo «Nivel») y queda auditada; un nombre vacío o repetido en el evento (sin distinguir mayúsculas) se rechaza.
- **CA-030-13:** *Dado* una categoría con patrocinadores, *cuando* el administrador la elimina, *entonces* se borra, los patrocinadores quedan sin nivel y siguen existiendo; un organizador no puede eliminarla y un evaluador no ve nada.
- **CA-030-14:** *Dado* un administrador, *cuando* agrega o edita un hospedaje con varias imágenes (hasta 10), *entonces* cada una se guarda en el disco `media` del evento y se muestra en su galería; con más de 10, o con un archivo que no es una imagen aceptable, se informa el error junto al campo `images` y no se guarda nada ni queda un archivo huérfano.
- **CA-030-15:** *Dado* un hospedaje con imágenes, *cuando* se quita una imagen o se elimina el hospedaje, *entonces* su archivo se borra del disco; las imágenes de otro hospedaje no se pueden quitar desde este.
- **CA-030-16:** *Dado* patrocinadores existentes con el texto libre «Nivel», *cuando* se aplica la migración, *entonces* cada valor distinto (sin distinguir mayúsculas ni espacios) es una categoría de su evento, cada patrocinador queda en la suya y los que no tenían nivel siguen sin él.
- **CA-030-17:** *Dado* un usuario con permiso, *cuando* abre Patrocinadores, *entonces* ve el botón «Categorías» con su conteo, el campo «Nivel» lista las categorías del evento y la lista las muestra y filtra por nivel; la página de categorías de un evento de otra organización responde 404.
- **CA-030-18:** *Dado* un administrador u organizador, *cuando* define las preguntas del formulario de Hospedaje o de Patrocinadores (hasta 10 por evento y módulo; texto corto o largo, número, fecha, casilla, opción única o múltiple, foto o PDF; obligatorias o no) y las ordena, *entonces* aparecen como campos del formulario de TODOS los registros del evento, en ese orden y después de los campos fijos; con más de 10, un tipo desconocido, un título vacío o de más de 120 caracteres, una pregunta de elección sin opciones o un mínimo mayor que el máximo, se informa el error y no se guarda nada.
- **CA-030-19:** *Dado* un registro, *cuando* se guarda, *entonces* cada pregunta se valida y guarda según su tipo (texto limitado, número dentro de su rango, fecha válida, opciones que existen, foto o PDF de hasta 2 MB por su contenido), una pregunta obligatoria sin respuesta rechaza el guardado con su error junto al campo, las respuestas son de ESE registro (el alta empieza vacía y no copia las de otro), una respuesta a una pregunta que no es de este evento y módulo se ignora y un archivo falso se rechaza sin dejar huérfanos. *Cuando* se edita o se elimina el registro, o se quita una pregunta o una opción, o cambia el tipo de una pregunta, *entonces* los archivos y respuestas que dejan de valer se borran (al quitar una pregunta, en todos los registros del evento y solo en ellos); sin la clave `extra_fields` nada cambia.
- **CA-030-20:** *Dado* un organizador, *cuando* define las preguntas, *entonces* puede; un evaluador, un administrador de otra organización o un módulo desconocido no pueden, y las preguntas de una organización no se ven desde otra. Quitar una pregunta pide confirmación y avisa cuántos registros perderán su respuesta.
- **CA-030-21:** *Dado* un administrador u organizador, *cuando* abre «Editar formulario» de Hospedaje o de Patrocinadores, *entonces* ve en una página propia TODAS las preguntas del formulario (las fijas del módulo con su etiqueta y ayuda de siempre y las propias del evento) en el orden en que salen; *cuando* cambia la etiqueta o la ayuda por idioma, si es obligatoria, si se muestra o su lugar, y guarda, *entonces* el formulario de alta y edición lo refleja; el nombre se muestra y se exige siempre, el orden nunca es obligatorio, un campo fijo no se borra ni cambia de tipo, uno desconocido, de otro módulo o repetido se rechaza, y un texto igual al de siempre no se guarda.
- **CA-030-22:** *Dado* un formulario con campos ocultos u obligatorios, *cuando* se da de alta o se edita un registro, *entonces* un campo oculto no se pide ni se guarda (al editar conserva su valor y lo que llegue se ignora), uno obligatorio se exige con su etiqueta en el mensaje (el logotipo y las imágenes, con un archivo nuevo o con los que ya tenía), una regla nueva no invalida los registros ya guardados (solo se exige al editarlos), las preguntas propias ocupan su lugar entre las fijas y el formulario y la tabla siguen ese orden.
- **CA-030-23:** *Dado* el editor, *cuando* se guarda con preguntas nuevas, reordenadas, renombradas o quitadas, *entonces* las existentes conservan su identidad y sus respuestas, un título vacío en el idioma base se rechaza con su error en el campo, quitar una pregunta borra sus respuestas y archivos en todos los registros del evento (con la advertencia previa), las columnas y la vista previa muestran solo lo visible y los botones «Editar formulario» de las dos listas llevan a su página.
- **CA-030-24:** *Dado* el editor, *cuando* entra un administrador o un organizador, *entonces* puede; un evaluador recibe 403, un evento de otra organización 404, quien no administra el módulo no puede guardar y los ajustes de una organización no se ven desde otra. La migración conserva las preguntas ya creadas (las pone después de los campos fijos) y se puede deshacer sin perderlas.


## 8. Riesgos

| Riesgo | Mitigación |
|---|---|
| Una URL con esquema peligroso (`javascript:`) guardada como enlace | La regla `url:http,https` la rechaza en el servidor. |
| Un archivo huérfano si falla el guardado | Se borra en el `catch`; el archivo anterior se borra solo tras confirmar la transacción. |
| Organizaciones existentes sin los permisos nuevos | Migración de datos que vuelve a sembrar los roles (idempotente). |
| Perder el «Nivel» de los patrocinadores ya cargados al quitar `level` | La migración de datos copia cada valor a una categoría ANTES de que otra migración elimine la columna, recorriendo cada organización con su contexto (RLS); su reversa devuelve los nombres a `level`. |
| Un archivo huérfano al reemplazar o quitar una foto, o al quitar una pregunta | Las rutas anteriores se borran solo tras confirmar la transacción; las nuevas se borran en el `catch` si algo falla. |
| Reusar el `id` de un dato de otro registro para heredar su foto | `ExtraFields` solo reconoce los `id` del propio registro; los demás son datos nuevos y piden su propia foto. |
| Un patrocinador apuntando a una categoría de otro evento | Clave foránea compuesta `(categoría, evento)` y regla `SponsorRules` que exige que la categoría sea del evento. |

## 9. Registro de avance

| Fase | Commit | Fecha | Notas (salida real de las validaciones) |
|---|---|---|---|
| F1 | 1828673 | 2026-11-25 | Tablas, modelos, permisos, Policies y Actions de hospedaje y patrocinadores, con los menus Hospedaje y Patrocinadores en el evento |
| F2 | 1828673 | 2026-11-25 | Incluida en el mismo commit que F1 (menus y paginas de gestion) |
| F3 | 822b644 | 2026-11-25 | Galería del hospedaje (DA-5) y categorías de patrocinador (DA-6) |
| F4 | 2ac32e0 (primera version), 9e0bbc6 (final) | 2026-11-27 | Preguntas del formulario por evento y módulo (DA-7, CA-030-18 a 20): migración `2026_12_01_100000_create_extra_field_definitions`, `ExtraFieldDefinition`, `SaveExtraFieldDefinitions`, `ExtraFieldDefinitionsAction`, `ExtraFieldsInput`, `ExtraFields`, textos `lang/*/form_questions.php` y pruebas `tests/Feature/Extras`. Reemplaza la primera versión (lista libre por registro, commit `2ac32e0`, columna `extra_fields` de `2026_11_30_100000`); version final en `9e0bbc6` |
| F5 | pendiente de commit | 2026-12-04 | Editor del formulario (DA-8, CA-030-21 a 24): migración `2026_12_02_100000_add_form_settings_to_extra_field_definitions`, páginas `EditEventSponsorForm` y `EditEventLodgingForm` (base `EditEventFormFields`), `FormFields`, `FormFieldsEditor`, vista «Así se ve», `ExtraFieldsInput::arrange`, reglas de alta y edición que respetan campos ocultos y obligatorios, textos `form_questions.editor.*` y pruebas `tests/Feature/Extras/FormEditorTest.php`. Reemplaza el botón y la ventana «Preguntas del formulario». Larastan sin errores; Extras 63, Lodgings 29, Sponsors 30, Panel 65, Tenancy 300, Privacy 221, RolesMatrix 104, LangParity 51 y Arch 42, todas en verde; `check:criteria` 0 errores |

### Validaciones de cierre (2026-12-02)

- `composer check` completo en verde sobre staging con el plan 029 (EXIT 0, criterios: 0 errores).
- Verificacion manual en navegador el 2026-12-02: Hospedaje, Patrocinadores, Categorias y Preguntas del formulario a 375 px, sin errores de consola; Patrocinadores tambien a 1280 px.
