# feat: eliminar eventos, convocatorias y propuestas de forma definitiva, y avatar de respaldo cuando falta una foto

- **Fecha:** 2026-12-04
- **Estado:** Terminado (2026-12-08: F0 y F1 en staging, commit 1978a51; DA-5 resuelta por el plan 039, commit 38d6b06; el CA-037-15 se comprueba a mano en navegador y esa comprobación sigue pendiente, ver §9)
- **Esfuerzo:** M
- **Deuda relacionada:** ninguna

## 1. Objetivo y alcance

Hoy un evento solo se puede archivar, una convocatoria solo se cierra y una propuesta solo se retira o se rechaza: nada se elimina. Gabriel (2026-12-04) pidió poder **eliminar de verdad** eventos, convocatorias y propuestas desde el panel, con una advertencia clara de las consecuencias. En la misma conversación notó que, en el detalle de una propuesta, la foto de un participante sale como un círculo con el nombre (una imagen rota): la ficha del archivo existe pero el archivo ya no está en el disco, y la pantalla no lo dice.

**Dentro:**

- **Eliminar propuesta**, **eliminar convocatoria** y **eliminar evento** (borrado físico, definitivo), solo para `org_admin`, con una advertencia que cuenta lo que se perderá y una confirmación que obliga a escribir el nombre (o la palabra `ELIMINAR` si es largo).
- **Eliminar varias propuestas a la vez** desde la lista (acción masiva), con la palabra `ELIMINAR`.
- Cascada completa en una transacción y borrado de los archivos del disco (privado y `media`) tras confirmarla.
- Auditoría de cada borrado con identificadores y conteos, **sin** nombres, títulos ni datos personales.
- Detalle de la propuesta: si el archivo de la foto de un participante (o de una respuesta de archivo) ya no está en el disco, se muestra un avatar con las iniciales y «Archivo no disponible» en lugar de una imagen rota.
- Nota operativa: en Railway el disco local del contenedor se borra en cada despliegue; los archivos privados y las imágenes deben ir a un Volume o a un bucket.

**Fuera:**

- **Eliminar un evento que tiene un aviso de privacidad publicado** (DA-5): hoy se rechaza con una explicación y se pide archivarlo. Levantarlo exige tocar un disparador de la base que protege evidencia legal y es una decisión del equipo.
- Eliminar formularios, ejes, categorías y demás catálogos del evento por sí solos (ya tienen sus propias reglas).
- Un «papelera» o deshacer (el borrado es definitivo; las copias de seguridad de la base siguen la retención que declara `docs/privacidad.md`).
- Limpiar los trabajos pendientes de la cola que mencionen lo eliminado (DA-6).
- Recuperar fotos que ya se perdieron del disco: no es posible desde el código; hay que volver a pedirlas.

### Historias

| Historia | Enunciado | Tam. | Dependencias |
|---|---|---|---|
| H-037-1 | Como administrador, quiero eliminar una propuesta, una convocatoria o un evento con todo lo suyo y saber antes qué se perderá, para limpiar datos de prueba o cumplir una baja sin dejar restos | M | planes 003, 004, 006, 011 |
| H-037-2 | Como organizador, quiero que el detalle de una propuesta me diga cuando una foto o un archivo ya no está disponible, para no creer que la pantalla falla | S | plan 009 |

## 2. Punto de partida

Estado medido el 2026-12-04.

- **Borrado hoy:** `Event`, `CallForSubmissions` y `Submission` usan `SoftDeletes`, pero ninguna Action los borra. `ArchiveEvent` documenta «el evento nunca se elimina físicamente» y `CallForSubmissionsPolicy` decía «no hay `delete`: una convocatoria con propuestas es evidencia; se cierra, no se borra». Este plan cambia esa regla a petición del equipo, con confirmación fuerte y solo para `org_admin`.
- **Esquema:** todas las claves foráneas hacia `events`, `call_for_submissions` y `submissions` son `RESTRICT` (salvo las de `review_answers`, pivotes del programa e imágenes de hospedaje, que son `CASCADE`). Una fila no se borra si algo la referencia: el orden importa.
- **Tablas con `event_id`:** 30 (lista en `EventEraser::TABLES`). Las evaluaciones (`reviews`, `review_answers`, `review_history`), los participantes y los enlaces de acceso del autor no tienen `event_id`: cuelgan de la propuesta o de la asignación.
- **Aviso de privacidad:** `privacy_notices` tiene un disparador (`prevent_published_privacy_notice_change`) que impide modificar o borrar un aviso publicado. Un evento con un aviso publicado no puede borrarse mientras exista.
- **Archivos:** las propuestas guardan sus archivos en el disco privado (`organizations/{org}/events/{evento}/files/…`); todas las imágenes del evento, en el disco `media` (`organizations/{org}/events/{evento}/media/…`).
- **Privacidad:** `docs/privacidad.md` §6 trata el borrado de personas como anonimización (`PersonDataEraser`). Este plan no sustituye ese mecanismo: eliminar una propuesta o un evento borra la fila completa y es una acción del administrador, no la atención de un derecho ARCO.
- **Foto del participante:** `SubmissionDetail::photoUrl` arma la dirección de la vista previa solo con comprobar la ficha; si el archivo falta responde 404 y el navegador muestra el texto alternativo.

## 3. Decisiones

### DA-1 · Permisos — se recomienda **`events.delete`, `calls.delete` y `submissions.delete`, solo `org_admin`**

Tres permisos nuevos en `ADMIN_ONLY`, como `lodgings.delete` y `sponsors.delete`. El `organizer` no elimina; el `reviewer` no ve nada. Una migración de datos vuelve a sembrar los roles (idempotente). Una Policy `delete` por modelo, además de `deleteMany` para propuestas (solo mostrar u ocultar la acción masiva).

### DA-2 · Qué borra cada eliminación — se recomienda **lo que es suyo, no lo que se comparte**

- **Propuesta:** evaluaciones y sus respuestas, historial de evaluaciones, asignaciones de evaluador, cambios de estado, enlaces de acceso del autor, participantes y archivos (filas y archivos del disco). Una actividad o un ponente creados desde ella **no se borran**: pierden la referencia (`submission_id` y `created_by_submission_id` quedan nulos).
- **Convocatoria:** sus propuestas (todo lo anterior), los archivos subidos a su formulario sin propuesta, su landing con sus imágenes y las reglas de reparto de evaluadores que la nombran. **No** borra formularios, ejes, categorías de propuesta ni rúbricas: son del evento y se comparten.
- **Evento:** todo lo anterior para todas sus convocatorias y propuestas (también las de origen `invited`), más landings, programa (actividades, salas, ponentes, categorías), hospedaje, patrocinadores y sus preguntas, formularios, rúbricas, ejes, categorías de propuesta, plantillas de correo del evento, lotes de decisión, asignaciones del equipo y avisos de privacidad **en borrador**. Después, la carpeta del evento en los dos discos.

Se borra con consultas sobre las tablas (`DB::table`), del hijo al padre, no con eventos de Eloquent: las filas con `SoftDeletes` también salen. Una prueba (`la eliminación de un evento cubre toda tabla con event_id`) falla si alguien agrega una tabla con `event_id` y olvida declararla.

### DA-3 · Confirmación — se recomienda **escribir el nombre; la palabra `ELIMINAR` si es largo o varias a la vez**

La advertencia lista, con cantidades, lo que se perderá («12 propuestas, 31 participantes y 45 archivos») y dice que no se puede deshacer. Para habilitar el botón se escribe el nombre del evento, el título de la convocatoria o el de la propuesta; si el texto pasa de 60 caracteres o son varias propuestas, la palabra `ELIMINAR`. **La Action vuelve a comprobarlo**: una llamada sin la confirmación correcta no borra nada (no depende de la pantalla).

### DA-4 · Transacción, archivos y auditoría — se recomienda **una transacción; archivos después; auditoría sin datos personales**

Toda la eliminación va en una `DB::transaction`: si algo falla (incluida la fila del evento) no queda nada a medias. Los archivos se borran del disco **después** de confirmar; si el disco falla, la base ya está limpia y el fallo se registra sin rutas (un archivo huérfano es un problema menor que una fila apuntando a un archivo borrado). Un archivo que ya no existe cuenta como borrado. La auditoría (`activity_log`: `submission_deleted`, `submissions_deleted`, `call_deleted`, `event_deleted`) guarda quién, cuándo, los identificadores y los conteos; nunca nombres, títulos, correos ni rutas.

### DA-5 · Evento con aviso de privacidad publicado — se recomienda **rechazar la eliminación y pedir archivarlo**

El aviso publicado es evidencia legal inmutable (la base de datos impide borrarlo) y cada propuesta guarda el consentimiento dado a esa versión. Eliminar el evento exigiría borrar ese aviso. **No se inventa una excepción:** `DeleteEvent` responde con un error claro («tiene un aviso de privacidad publicado… archívalo») y la advertencia de la pantalla lo anticipa. Los avisos en borrador sí se borran. Si el equipo decide permitirlo (por ejemplo, un disparador que deje borrar el aviso solo mientras se elimina el evento entero, con una variable de sesión que fije `DeleteEvent`), es un cambio de la base que necesita su propia decisión y su ADR; queda **abierto**.

### DA-6 · Trabajos en cola y correos — se recomienda **no tocarlos**

Un trabajo pendiente que mencione una propuesta eliminada fallará con «modelo no encontrado» y se descarta; los correos ya enviados no se recuperan. Los envíos (`mail_dispatches`) son de la organización, no del evento, y siguen la retención de `docs/privacidad.md`.

### DA-7 · Foto o archivo que falta en el disco — se recomienda **comprobarlo en el servidor, solo en el detalle**

`SubmissionDetail` comprueba si el archivo existe en el disco privado al armar el detalle de una propuesta (una comprobación por foto y por archivo; no corre en listas). Si falta: la foto se sustituye por un avatar con las iniciales y «Archivo no disponible», y la respuesta de archivo se nombra sin enlace de descarga ni vista previa. Un fallo del disco cuenta como «no disponible»: nunca rompe el detalle.

## 4. Contrato

- **Sin rutas JSON.** Son acciones del panel de Filament (`deleteEvent`, `deleteCall`, `deleteSubmission` y la masiva `deleteSubmissions`).
- **Actions** (`handle()`): `App\Actions\Events\DeleteEvent`, `App\Actions\Calls\DeleteCall`, `App\Actions\Submissions\DeleteSubmission` y `DeleteSubmissions` (hasta 200 propuestas por operación).
- **Soporte** (`App\Support\Deletion`): `DeletionConfirmation`, `DeletionSummary`, `SubmissionEraser`, `CallEraser`, `EventEraser`, `ErasedFiles` y `ErasureResult`. La pantalla (`App\Filament\Support\DeletionActions`) solo muestra, pide la confirmación y llama a la Action.
- **Migración de datos:** `2026_12_04_100000_sync_roles_for_delete_permissions` (vuelve a sembrar los roles). **Sin cambios de esquema.**
- **Textos:** `lang/es|en/deletion.php` y `submission_panel.detail.file_unavailable`.

## 5. Permisos, aislamiento y datos personales

| Pregunta | Respuesta |
|---|---|
| ¿Qué roles pueden hacer qué? | Solo `org_admin` elimina (`events.delete`, `calls.delete`, `submissions.delete`). `organizer` y `reviewer` no ven las acciones y las Actions responden 403 |
| ¿Qué Policy cubre cada acción y dónde se prueba? | `EventPolicy::delete`, `CallForSubmissionsPolicy::delete`, `SubmissionPolicy::delete` y `deleteMany`; `tests/Feature/Deletion/DeletionTest.php` (el organizador, el evaluador y un administrador de otra organización reciben `AuthorizationException`) y `DeletionPanelTest.php` |
| ¿Hay modelos nuevos con datos de una organización? | No |
| ¿El acceso cruza eventos o depende de `event_assignments`? | No. Toda la eliminación corre dentro de `CurrentOrganization::run` de la organización del registro, con RLS; los identificadores de otra organización no existen para `DeleteSubmissions` |
| ¿Se guardan datos personales nuevos? | No. **Se borran** datos personales de los participantes de las propuestas eliminadas (filas y archivos) |
| ¿Se suben archivos? | No. Se borran los del evento, la convocatoria o la propuesta eliminados |
| ¿Hay dinero, pagos o webhooks? | No |
| ¿Se envían correos o notificaciones? | No |
| ¿Qué se registra en la auditoría? | `submission_deleted`, `submissions_deleted`, `call_deleted` y `event_deleted`: identificadores y conteos, sin nombres ni datos personales |
| ¿Cambia `PersonalDataInventory`? | No: no hay columnas nuevas; las tablas ya cubiertas se vacían por completo |

## 6. Estrategia por fases

| Fase | Qué se hace | Esfuerzo |
|---|---|---|
| F0 | Permisos, migración de roles, Policies, `Deletion*` de soporte, las cuatro Actions y sus pruebas (H-037-1) | M |
| F1 | Acciones del panel (lista y detalle de eventos, convocatorias y propuestas; masiva), textos es y en, avatar de respaldo y nota de operación (H-037-1, H-037-2) | M |
| F2 | Verificación en navegador y decisión de DA-5 (resuelta por el plan 039) | S |

## 7. Criterios de aceptación

Cada uno tiene al menos una prueba cuyo nombre lo cita o declara su comprobación manual con una línea `Manual:` debajo.

### H-037-1 · Eliminar con todo lo suyo y saber antes qué se pierde

- **CA-037-1:** *Dado* un administrador y una propuesta con participantes, archivos, asignaciones, cambios de estado y enlace de acceso, *cuando* confirma escribiendo el título, *entonces* no queda ninguna fila de esa propuesta, sus archivos salen del disco y las demás propuestas siguen intactas. Prueba: `DeleteSubmission removes the submission with everything under it and its files`.
- **CA-037-2:** *Dado* una confirmación vacía, distinta o en minúsculas, *cuando* se intenta eliminar, *entonces* se rechaza y no se borra nada; un título de más de 60 caracteres se confirma con `ELIMINAR`. Prueba: `a wrong confirmation deletes nothing…`.
- **CA-037-3:** *Dado* un organizador, un evaluador o un administrador de otra organización, *cuando* intenta eliminar una propuesta, una convocatoria o un evento, *entonces* recibe un rechazo de autorización y no se borra nada. Prueba: `only an org_admin may delete…`.
- **CA-037-4:** *Dado* varias propuestas elegidas en la lista, *cuando* se confirma con `ELIMINAR`, *entonces* se borran todas las propias elegidas en una operación, un identificador ajeno se ignora, y más de 200 se rechazan. Prueba: `DeleteSubmissions deletes the chosen submissions in one go…`.
- **CA-037-5:** *Dado* una convocatoria con propuestas y landing, *cuando* se elimina, *entonces* se van la convocatoria, sus propuestas, su landing con imágenes y sus archivos, y se conservan las demás convocatorias, sus propuestas y lo compartido del evento. Prueba: `DeleteCall removes the call…`.
- **CA-037-6:** *Dado* un evento con convocatorias, propuestas, landing, ponentes, hospedaje, patrocinadores y salas, *cuando* se elimina, *entonces* ninguna tabla con `event_id` conserva filas suyas, se borran sus archivos de los dos discos y otro evento de la organización queda entero. Prueba: `DeleteEvent empties every table of the event…`.
- **CA-037-7:** *Dado* un evento eliminado, *cuando* se consulta la auditoría, *entonces* hay una entrada con quién, el evento y los conteos, y no contiene nombres, correos ni títulos. Prueba: la misma de CA-037-6.
- **CA-037-8:** *Dado* un evento con un aviso de privacidad publicado y sin propuestas, *cuando* se elimina, *entonces* se borra junto con sus avisos (el plan 039 reemplazó el rechazo original: DA-5). Prueba: `an event with a published privacy notice is deleted together with it once its submissions are gone (plan 039)`.
- **CA-037-9:** *Dado* un fallo a mitad de la eliminación, *cuando* ocurre, *entonces* la base queda como estaba, los archivos siguen en el disco y no hay entrada de auditoría. Prueba: `a failure half way deletes nothing…`.
- **CA-037-10:** *Dado* archivos que ya no están en el disco, *cuando* se elimina la propuesta, *entonces* la eliminación termina bien. Prueba: `files that are already gone from the disk do not stop the deletion`.
- **CA-037-11:** *Dado* una tabla nueva con `event_id`, *cuando* no está en `EventEraser::TABLES`, *entonces* una prueba falla. Prueba: `the deletion of an event covers every table that has an event_id column`.
- **CA-037-12:** *Dado* una actividad o un ponente creados desde una propuesta, *cuando* se elimina la propuesta, *entonces* ambos siguen y solo pierden la referencia. Prueba: `a submission created from an activity or a speaker leaves them without the reference…`.
- **CA-037-13:** *Dado* el panel, *cuando* un administrador abre «Eliminar» de un evento, una convocatoria o una propuesta, *entonces* la advertencia nombra lo que se perderá con cantidades y no se puede confirmar sin el texto exacto; un organizador no ve la acción. Pruebas: `DeletionPanelTest.php`.
- **CA-037-14:** *Dado* los textos nuevos, *cuando* se compara `lang/es` con `lang/en`, *entonces* tienen las mismas claves. Prueba: `LangParityTest`.
- **CA-037-15:** *Dado* la ventana de eliminación, *cuando* se abre en un teléfono (~375 px) y en un escritorio (~1280 px), *entonces* la advertencia y el campo de confirmación se leen sin desbordar. Manual: abrir «Eliminar» de un evento, una convocatoria y una propuesta en esos dos anchos.

### H-037-2 · Foto o archivo que falta

- **CA-037-16:** *Dado* un participante cuya foto ya no está en el disco, *cuando* se abre el detalle de su propuesta, *entonces* se ven sus iniciales y «Archivo no disponible» y no hay imagen rota; con el archivo en el disco vuelve la imagen. Prueba: `the detail shows the initials and "Archivo no disponible" when the photo of a participant is gone from the disk`.
- **CA-037-17:** *Dado* una respuesta de archivo que ya no está en el disco, *cuando* se abre el detalle, *entonces* se nombra sin enlace de descarga ni vista previa. Prueba: `the detail names an answer file that is gone from the disk…`.

## 8. Riesgos

| Riesgo | Mitigación |
|---|---|
| Borrar por error un evento o una convocatoria | Solo `org_admin`, advertencia con conteos y confirmación escribiendo el nombre, comprobada también en la Action (CA-037-1 a 3) |
| Olvidar una tabla nueva y dejar el evento sin poder borrarse o con restos | Prueba guardiana contra `information_schema` (CA-037-11) |
| Quedar a medias | Una transacción; archivos después (CA-037-9) |
| Dejar datos personales en el registro de auditoría | Solo identificadores y conteos (CA-037-7) |
| Archivos huérfanos si el disco falla al borrar | Se reporta sin rutas; la limpieza es manual |
| Evento con aviso publicado imposible de eliminar | Se rechaza con explicación y se pide archivarlo; la decisión de permitirlo queda abierta (DA-5) |
| Los archivos se pierden en cada despliegue con disco local | Nota en `docs/operacion.md`; el panel lo muestra como «Archivo no disponible» en lugar de una imagen rota |

## 9. Registro de avance

> Se actualiza al cerrar cada fase, en un commit `docs(plans)`.

| Fase | Commit | Fecha | Notas (salida real de las validaciones) |
|---|---|---|---|
| F0 | 1978a51 | 2026-12-04 | Permisos, migración de roles, Policies, `Deletion*` de soporte y cuatro Actions. `tests/Feature/Deletion/DeletionTest.php` (11 pruebas) en verde; el borrado usa solo modelos de Eloquent (la guardiana `TenantBypassTest` prohíbe `DB::table`). |
| F1 | 1978a51 | 2026-12-04 | Acciones del panel (`DeletionActions`), textos es y en, avatar de respaldo y nota de operación. `DeletionPanelTest.php` (4 pruebas) y `SubmissionDetailTest.php` (16). |
| F2 | 38d6b06 | 2026-12-08 | DA-5 resuelta por el plan 039: el evento con aviso publicado se elimina junto con sus avisos (CA-037-8 reescrito). Los 17 criterios citan su prueba por nombre. La verificación en navegador a 375 y 1280 px (CA-037-15, `Manual:`) **no se ha hecho**: queda para quien abra «Eliminar» en esos anchos. |
