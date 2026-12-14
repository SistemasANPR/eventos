# Diseño y evolución de la base de datos

**Ámbito:** cualquier cambio que cree, modifique, migre o elimine datos persistentes.
**Objetivo:** preservar integridad, aislamiento entre organizaciones y capacidad de evolución de los módulos.

> Prevalece sobre cualquier otro documento para datos persistentes. Decisiones base en ADR-0003 (tenancy) y ADR-0005 (tipos de datos).

## 1. Antes de modificar el esquema

1. Inspecciona el esquema actual, las migraciones, restricciones, índices, consultas y reglas del módulo afectado. Comprueba si la información ya existe con otro nombre o pertenece a otra entidad.
2. Define el hecho de negocio que se guardará, quién es dueño del dato, su **ámbito** (plataforma, organización, evento, persona), su ciclo de vida y quién puede cambiarlo.
3. Distingue si es un atributo de una entidad existente, una entidad nueva, una referencia por clave foránea, una relación muchos a muchos o un evento histórico. Una tabla pivote con atributos, vigencia o estados es una entidad de relación con reglas propias.
4. Presenta la propuesta de la sección 6 al responsable **antes** de escribir la migración. Pregunta solo si falta una regla de negocio que cambie relaciones o restricciones; no la inventes.

## 2. Modelado relacional

- Modela entidades y dependencias funcionales; aplica 1FN a 3FN cuando corresponda. No crees tablas por formalismo: explica las excepciones.
- No guardes listas de identificadores separados por comas ni relaciones en arrays o JSON. Usa claves foráneas y tablas de relación. `jsonb` solo para datos realmente flexibles, validados y justificados.
- Separa **cuenta de acceso, persona, organización, rol y permiso**. El correo no es clave primaria ni prueba suficiente de identidad o autorización.
- Toda relación declara su clave foránea y su comportamiento al borrar o desactivar. Prefiere desactivar o conservar historial cuando borrar destruya evidencia de pagos, vigencias o permisos.
- Distingue lo **ofrecido** (tarifa, tipo de boleto, catálogo) de lo **contratado** y su historial. Un cambio de la oferta no altera retroactivamente lo ya contratado sin una regla explícita.
- Separa **hechos financieros** (cargo, pago, devolución, comisión) de **estados derivados**. Guarda la referencia externa del proveedor de pagos de forma única e idempotente. Importes en unidades menores enteras con código de moneda (ADR-0005).
- Distingue fecha civil, instante y periodo de vigencia. Usa un estado enumerado en lugar de varios booleanos que puedan contradecirse.

## 3. Aislamiento entre organizaciones

(ADR-0003.)

- Toda tabla con datos de una organización lleva `organization_id uuid NOT NULL` con clave foránea. Los datos globales de la plataforma se mantienen separados y se declaran en `TenantModels::GLOBAL_MODELS`.
- Las claves únicas y los índices incluyen el ámbito: `unique(organization_id, slug)`, no `unique(slug)`.
- Evita referencias cruzadas entre organizaciones: las claves foráneas compuestas o las restricciones comprueban el mismo ámbito en ambos extremos, además de las validaciones de aplicación. Ejemplo: una propuesta y su evento deben tener el mismo `organization_id`.
- Con RLS de PostgreSQL (plan 014 F2): el contexto lo fija `DatabaseTenantContext` con la variable de sesión `app.organization_id` (`set_config` de sesión, sincronizada con `CurrentOrganization` antes de cada consulta y limpiada al olvidarlo; ver `docs/operacion.md` §10 sobre por qué no `SET LOCAL`); se prueban los accesos permitidos y los denegados. **Toda tabla nueva con `organization_id` llama a `RowLevelSecurity::enable('tabla')` en su migración**, justo después de crearla y de su trigger de inmutabilidad; la guardiana `RowLevelSecurityGuardianTest` falla si falta, salvo las de la lista cerrada `RowLevelSecurity::PLATFORM_TABLES`. RLS complementa la autorización, no la reemplaza.
- Soporte y exportación de datos requieren autorización explícita, alcance acotado y auditoría.
- **`organization_id` es inmutable en la base:** toda tabla con tenant lleva un trigger `<tabla>_organization_id_immutable` (`BEFORE UPDATE OF organization_id`) que ejecuta `prevent_organization_id_change()`, para que un UPDATE por builder, SQL o `saveQuietly` no pueda mover una fila a otra organización. La migración de la tabla nueva lo declara (`DB::unprepared`; la función usa `CREATE OR REPLACE`) y `OrganizationIdImmutableTest` falla si falta. Los insertos masivos (`insert`, `upsert`), `DB::table` y `withoutGlobalScopes` quedan prohibidos fuera de `app/Support/Tenancy` por la guardiana `tests/Arch/TenantBypassTest.php`.

## 4. Restricciones, índices e historial

- Tipos adecuados; `NOT NULL` cuando el dato sea obligatorio; `UNIQUE`, `CHECK` y claves foráneas para las reglas que la base puede garantizar. No dejes invariantes centrales solo en código.
- Índices según consultas, relaciones y volumen. Evalúa el costo de escritura; no indexes todo por defecto. Considera índices compuestos y parciales por organización y estado.
- Conserva el historial necesario para explicar altas manuales, renovaciones, descuentos, devoluciones y cambios de permisos. Distingue el estado actual de las acciones que lo produjeron.
- Para eventos entre módulos y efectos externos, define identificadores de evento, reintentos e idempotencia. Con el patrón *outbox*, el hecho de negocio y su publicación pendiente se registran en la misma transacción.
- La desnormalización, la caché o las vistas materializadas requieren un caso medido, una fuente de verdad y un mecanismo de actualización o reconstrucción.

## 5. Migraciones y despliegue

1. Todo cambio de esquema se versiona en una migración del repositorio (`php artisan make:migration`). No se modifica producción a mano. **Una migración ya aplicada no se edita**: se añade otra.
2. Separa **migraciones de esquema** de **migraciones de datos** (transformaciones), y no las mezcles en un mismo archivo.
3. Revisa los datos existentes antes de imponer una restricción. Especifica respaldo, transformación, validación y comportamiento ante registros incompatibles.
4. Cambios incompatibles en secuencia (*expandir y contraer*): añadir estructura; adaptar lecturas y escrituras; migrar y verificar datos; retirar lo anterior en una entrega posterior. Considera que convivan versiones distintas de la aplicación.
5. Evita migraciones que bloqueen tablas grandes sin evaluar su impacto (índices con `CONCURRENTLY`, columnas nulas primero).
6. Describe cómo volver a una versión operativa; no prometas revertir automáticamente una transformación destructiva. Cada migración implementa `down()` cuando sea posible.
7. Actualiza modelos, fábricas, consultas, documentación y pruebas en el mismo cambio.
8. Funciones y *triggers* de PostgreSQL (`DB::unprepared`, p. ej. `prevent_organization_id_change()`): `migrate:fresh` borra las **tablas** pero **no las funciones**, así que una base «limpia» puede conservar una versión vieja de la función. Por eso las funciones se crean con `CREATE OR REPLACE FUNCTION` (el *trigger* de una tabla sí desaparece con ella) y `down()` las retira con `DROP FUNCTION IF EXISTS`; nunca se asuma un entorno sin restos de la ejecución anterior. Para vaciar de verdad una base local de desarrollo, recrear el esquema (`DROP SCHEMA public CASCADE; CREATE SCHEMA public;`) y no solo `migrate:fresh`. Una función compartida se redefine en una migración nueva, no editando la aplicada (regla 1).
9. El agente genera la migración; **solo el humano la aplica contra una base real** (en despliegue, con aprobación manual; `docs/operacion.md`).

## 6. Formato obligatorio de propuesta antes de implementar

Al añadir un tipo de dato o cambiar el esquema, presenta brevemente:

1. **Necesidad:** hecho de negocio, módulo dueño y ciclo de vida.
2. **Inspección:** tablas, columnas, migraciones y relaciones existentes que revisaste.
3. **Modelo propuesto:** tablas y columnas nuevas o reutilizadas, cardinalidades, **ámbito** (plataforma, organización, evento) y por qué columna, tabla o pivote.
4. **Integridad:** tipos, claves, restricciones, índices, permisos e historial.
5. **Cambio:** migración, tratamiento de datos actuales, compatibilidad durante el despliegue y verificación.
6. **Alternativa descartada:** al menos una, con la razón concreta.
7. **Preguntas de negocio:** únicamente las que impidan definir correctamente el esquema.

Tras la aprobación, implementa la migración y el código, verifica los casos significativos y resume los resultados. Para cambios pequeños la propuesta puede ser breve; la inspección del esquema y el respeto de las restricciones nunca se omiten.

## 7. Datos de prueba y de arranque

- **Fábricas** para pruebas: datos ficticios, siempre con `organization_id` aceptable. **Seeders** solo para datos de arranque (catálogos, roles); nunca datos reales ni personales.
- Los seeders y comandos establecen el contexto de organización con `CurrentOrganization::run()`.
- Nunca se copian datos reales de producción a desarrollo sin anonimizar (`docs/privacidad.md`).

## 8. Propuestas de datos aprobadas por plan

Cada propuesta sigue el formato de la sección 6 y viaja con su plan. Las anteriores viven dentro de sus planes; esta sección recoge las que se centralizan aquí.

### 8.1 Plan 021: ponentes y actividades del evento (aprobada el 2026-11-17 con el plan; DA-1 a DA-17)

1. **Necesidad:** el programa de un evento necesita a las personas que presentan (**ponentes**) y a lo que ocurre (**actividades**) como registros propios, creables a mano o al aceptar una propuesta, y enlazables entre sí. Dueño: módulo de programa (`app/Actions/Program/`). Ciclo de vida: nacen publicados; se ocultan por reversa o a mano; borrado lógico.
2. **Inspección:** `contacts` (organización: `full_name`, `email`, `country`), `submissions` (`origin`, `track_id`, estados con `accepted`), `submission_participants` (copia congelada al enviar, `full_name` único, ligada a `contacts`). No existía ninguna tabla de ponentes ni de actividades. `activity_log` es la bitácora (no el programa).
3. **Modelo propuesto** (todas con `id uuid`, `organization_id` y `event_id`, y claves foráneas compuestas `(event_id, organization_id)` hacia `events`, como `submissions`; ámbito **evento**; trigger `<tabla>_organization_id_immutable` en cada una):
   - `speakers`: `contact_id` nulo (vínculo opcional a la persona de la organización), `first_name varchar(100)` y `last_name varchar(100)` (`NOT NULL`), `email varchar(254)` nulo, `country` nulo, `company varchar(160)` nulo, `job_title varchar(160)` nulo, `tagline varchar(160)` nulo, `bio text` nulo (HTML saneado), `photo_path` nulo, `social_links jsonb` (`[]` por defecto), `is_published bool` (`true`), `hidden_by_reversal_at timestamptz` nulo, `created_by_submission_id` nulo, `deleted_at`, `timestamps`.
   - `event_activities`: `submission_id` nulo y único (una actividad por propuesta), `title varchar(200)`, `starts_on` y `ends_on` (`date`), `starts_at` y `ends_at` (`time`), nulos juntos, `icon_path` nulo, `image_path` nulo, `summary varchar(200)` nulo, `description text` nulo (HTML saneado), `is_published bool` (`true`), `hidden_by_reversal_at` nulo, `deleted_at`, `timestamps`.
   - `speaker_categories` y `activity_categories`: `name varchar(100)`, `position`; catálogos independientes entre sí y entre eventos. Pivotes `speaker_speaker_category` y `activity_activity_category` (clave primaria compuesta).
   - `activity_speaker`: `activity_id`, `speaker_id`, `organization_id`, `event_id`, `position` (smallint, 0 por defecto); clave primaria `(activity_id, speaker_id)`; ambos lados del mismo evento por clave foránea compuesta. Es un pivote con orden, no una entidad con reglas propias.
   - `submission_participants`: se agregan `first_name` y `last_name`; `full_name` se conserva como el texto «nombre apellido» de las ya enviadas.
   - Por qué columnas, tablas y pivotes: las categorías son muchos a muchos (DA-7) y ponente–actividad también (DA-8), así que van en pivotes y no en arreglos. `social_links` es `jsonb` porque es una lista corta, validada, sin consultas por red ni relaciones (excepción justificada a la sección 2). Ponente por evento (no `Contact`) porque editar la ficha de un evento no debe cambiar la de otro (DA-1).
4. **Integridad:**
   - Único `(event_id, lower(email))` en `speakers` donde `email` no es nulo y `deleted_at` es nulo (DA-5). Los alias `+` no se normalizan.
   - Único `(event_id, lower(name))` en cada tabla de categorías. Único `submission_id` en `event_activities`.
   - Propuesta y lo que nace de ella son del mismo evento (F5): `event_activities.submission_id` y `speakers.created_by_submission_id` van por clave foránea compuesta `(propuesta, evento, organización)` hacia `submissions`, que gana `unique(id, event_id, organization_id)`. Con la columna nula el vínculo es opcional.
   - `CHECK` en `event_activities`: `starts_on`, `ends_on`, `starts_at` y `ends_at` son todos nulos o todos no nulos, y el fin no es anterior al inicio (`ends_on >= starts_on`, y si es el mismo día `ends_at >= starts_at`). La obligatoriedad de las cuatro al dar de alta a mano la exige el Form Request (DA-4).
   - `CHECK` de `speakers.social_links`: es un arreglo JSON (`jsonb_typeof = 'array'`); red única y dominio por red los valida el Form Request (DA-17).
   - **Excepción a «fechas en UTC» (DA-12):** `starts_on`, `ends_on`, `starts_at` y `ends_at` son fecha y hora **locales del evento**, sin zona; se interpretan siempre con la zona horaria del evento (`events`). Un programa se lee en la hora del lugar y convertir a UTC obligaría a recalcular si el evento cambia de zona. Los demás instantes (`hidden_by_reversal_at`, `deleted_at`, `timestamps`) siguen en UTC.
   - Borrado lógico en `speakers` y `event_activities`; borrar uno no borra al otro (CA-021-16). Los pivotes se limpian al borrar físicamente.
   - Permisos y aislamiento: modelos con `BelongsToOrganization`; `speakers.manage`, `activities.manage` (`org_admin` y `organizer`) y `speakers.delete`, `activities.delete` (`org_admin`).
   - Historial: auditoría con ids, sin datos personales (alta, edición, publicación, eliminación, paso desde propuesta y reversa).
   - Hospedaje y patrocinadores (plan 030): `lodgings` (`name varchar(160)`, `address varchar(255)` nula, `description text` nula, `booking_url varchar(2048)` nula, `rate varchar(160)` nula, `position`, `timestamps`, `extra_fields json` nula: respuestas a las preguntas del evento, plan 030 DA-7) y `sponsors` (`name varchar(160)`, `sponsor_category_id` nula con clave foránea compuesta `(sponsor_category_id, event_id)` hacia `sponsor_categories`, `website_url varchar(2048)` nula, `logo_path` nula, `position`, `timestamps`, `extra_fields json` nula igual que en `lodgings`; el texto libre `level` se eliminó el 2026-11-25), `lodging_images` (`lodging_id`, `path varchar(255)` del disco `media`, `position`, `timestamps`; hasta 10 por hospedaje, borrado en cascada con el hospedaje) y `sponsor_categories` (`name varchar(100)` único por evento sin distinguir mayúsculas, `position >= 1`; igual que `speaker_categories`; eliminar una categoría deja sin nivel a sus patrocinadores). Ámbito evento: `organization_id` + `event_id` con clave foránea compuesta, disparador de `organization_id` inmutable, RLS (`tenant_isolation`) y `CHECK` de nombre no vacío. `extra_fields` es un mapa `{id de la pregunta: valor}` (texto, número, fecha, `true`, opción u opciones, o `{"path": ruta}` de un archivo) (las fotos son rutas del disco `media`, borradas con la respuesta, la pregunta o el registro). Las preguntas viven en `extra_field_definitions` (`scope` `lodging`|`sponsor`, `label varchar(120)`, `type` uno de `short_text`, `long_text`, `number`, `date`, `checkbox`, `single_choice`, `multiple_choice`, `photo`, `file`, `required boolean`, `config json` nula con las opciones o el rango, `position >= 1`, `timestamps`; hasta 10 por evento y módulo, validado en `SaveExtraFieldDefinitions`; ámbito evento con clave foránea compuesta, disparador de `organization_id` inmutable, RLS y `CHECK` de módulo, tipo y título no vacío; borrado físico; sin datos personales). Desde la migración `2026_12_02_100000` (plan 030, DA-8) la misma tabla guarda también los ajustes de los campos fijos del módulo: `fixed_key varchar(40)` nula (clave del campo fijo; índice único parcial `(event_id, scope, fixed_key)`), `visible boolean` (por defecto verdadero), `texts json` nula (etiquetas y ayudas por idioma: `{"label": {...}, "help": {...}}`) y `label` pasa a ser nula (solo una pregunta propia exige título; `CHECK` `fixed_key IS NOT NULL OR label IS NOT NULL`); un campo fijo sin fila conserva su texto, su lugar y su obligatoriedad de siempre. Borrado físico; sin datos personales. Permisos `lodgings.manage`, `sponsors.manage` (`org_admin` y `organizer`) y `lodgings.delete`, `sponsors.delete` (`org_admin`).
5. **Cambio:** migraciones de esquema separadas de datos; una por bloque (catálogos, ponentes, actividades y pivotes, `submission_participants`), cada una con su `down()`. Compatibilidad: todo lo nuevo es aditivo; en `submission_participants` las columnas nuevas son nulas en filas existentes y `NOT NULL` solo se exige a las nuevas en la aplicación (las anteriores se parten al aprobar con «primera palabra, resto» y el organizador corrige). Sin datos que transformar en tablas existentes. Verificación: pruebas de esquema (restricciones rechazan lo inválido), prueba de aislamiento y `OrganizationIdImmutableTest`. Las migraciones las aplica el humano.
6. **Alternativa descartada:** ponente a nivel de organización compartido entre eventos (el `Contact` actual): una edición de la ficha en un evento alteraría lo ya publicado en otro, y el aislamiento por evento se vuelve difícil de garantizar. Se conserva solo el vínculo opcional `contact_id` para sugerir datos. Otra descartada: una sola tabla de categorías compartida, porque los catálogos de ponentes y de actividades son distintos (DA-7).
7. **Preguntas de negocio:** ninguna abierta para el esquema. Disco `media` privado, servido por la aplicación (confirmado el 2026-11-18).

### 8.2 Plan 014 F1: verificación en dos pasos (aprobada el 2026-11-23 con el plan; alcance F0 y F1)

1. **Necesidad:** proteger con un segundo factor las cuentas con acceso a datos de autores (`org_admin`, `organizer`, `reviewer`, plataforma); dueño: plataforma. La RLS, `retention_policies`, `anonymization_log` y `anonymized_at` de la propuesta general del plan quedan para F2 a F5.
2. **Modelo (ámbito plataforma, sin `organization_id`):** tres columnas nulas en `users`: `app_authentication_secret` (`text`, cifrada por el modelo con `encrypted`), `app_authentication_recovery_codes` (`text`, arreglo de hashes cifrado con `encrypted:array`) y `two_factor_confirmed_at` (`timestamptz`, UTC). Permiso nuevo `two_factor.reset` para `org_admin` (migración de datos aparte). Sin tablas nuevas: la verificación fuera de banda del reinicio por plataforma vive en `activity_log` (propiedades del evento `two_factor_reset`).
3. **Integridad:** sin restricciones nuevas; las columnas son `hidden` en el modelo y nunca se registran ni se exportan; el modelo impide desactivarla por uno mismo; el reinicio es una Action autorizada, auditada y notificada.
4. **Cambio:** aditivo y reversible (`down()` quita las columnas; se pierden los secretos y todos tendrían que reconfigurarla). Al aplicarse, todo usuario existente queda sin 2FA y se le fuerza a configurarla (plan 014 §4.2). Las migraciones las aplica el humano, primero en `staging`.
5. **Alternativa descartada:** tabla `user_two_factor` aparte: añadiría un join en cada inicio de sesión y un modelo más para un dato 1:1 con `users`; Filament espera las columnas en el propio modelo.

### 8.3 Plan 014 F4 y F5: privacidad (aprobada el 2026-11-24 con el alcance de F2 a F5; DA-4 y DA-5)

1. **Necesidad:** atender los derechos de las personas (exportar y anonimizar), volver a anonimizar tras restaurar un respaldo y no guardar datos de más (retención); dueño: plataforma y privacidad.
2. **Modelo:** (a) `anonymization_log` (ámbito organización): `id` uuid, `organization_id` (FK restrictiva), `email_hash` `char(64)` (HMAC-SHA256 del correo normalizado con la sal `ANONYMIZATION_SALT` más el identificador de la organización; no reversible), `anonymized_at` `timestamptz` (UTC); único `(organization_id, email_hash)`; sin `updated_at`; con el disparador de `organization_id` inmutable. (b) `retention_policies` (ámbito organización): `id`, `organization_id`, `category` (`CHECK` en `unaccepted_submissions`, `reviews`, `mail_dispatches`, `audit_log`, `backups`), `retention_days` (`CHECK` entre 1 y 36500), `created_at`/`updated_at`; único `(organization_id, category)`; mismo disparador. Sin fila no hay plazo y no se borra nada. (c) `anonymized_at` (`timestamptz` nula) en `contacts`, `submission_participants`, `speakers`, `submission_files` y `users`: marca la fila anonimizada y hace idempotentes la anonimización, la reaplicación y la retención. Permiso nuevo `retention.manage` (solo `org_admin`, migración de datos aparte). Las políticas RLS de las dos tablas nuevas las añade F2 (no esta fase).
3. **Integridad:** modelos con `BelongsToOrganization` y prueba de aislamiento; `anonymization_log` no guarda el correo ni ningún dato personal; `retention_policies` rechaza plazos de cero. La anonimización no borra filas (salvo `known_devices`): sustituye valores, de modo que las claves foráneas, los conteos y las calificaciones se conservan.
4. **Cambio:** aditivo y reversible (`down()` borra las dos tablas y las columnas `anonymized_at`; se pierde la huella de lo ya anonimizado). Las aplica el humano, primero en `staging`; antes de la primera anonimización real hay que definir `ANONYMIZATION_SALT` (secreto distinto por entorno; cambiarla invalida las huellas ya registradas).
5. **Alternativa descartada:** guardar el correo en claro en el registro de anonimizaciones (sería dato personal justo donde se prometió borrarlo); borrar físicamente las filas (rompe claves foráneas y conteos, DA-4); una columna `anonymized_at` en todas las tablas (solo se añade donde vive el dato personal y hay que marcar la fila).


### 8.4 Plan 031: salas y sala de la actividad (aprobada el 2026-11-25 con el plan; DA-2, DA-3, DA-10 y DA-13)

1. **Necesidad:** la agenda visual necesita saber **dónde** ocurre cada actividad para mostrar una columna por sala y rechazar que dos actividades ocupen la misma sala a la vez. Dueño: módulo de programa (`app/Actions/Program/`). Ciclo de vida: la sala se crea, se edita, se ordena y se elimina (sin historial propio); la actividad la conserva mientras exista.
2. **Inspección:** no existe ninguna tabla de salas ni de sedes; `events` solo guarda `venue_name` y `venue_address` como texto; `event_activities` no tiene sala. Las categorías del plan 021 (`activity_categories`) son el patrón a seguir: catálogo por evento, borrado físico, único por nombre.
3. **Modelo propuesto:**
   - `rooms` (ámbito **evento**): `id uuid`, `organization_id`, `event_id`, `name varchar(100)`, `position` (smallint, 0 por defecto), `timestamps`. Clave foránea compuesta `(event_id, organization_id)` hacia `events`, trigger `rooms_organization_id_immutable` y `UNIQUE (id, event_id, organization_id)` para la clave foránea compuesta de la actividad.
   - `event_activities.room_id uuid` (nula): clave foránea compuesta `(room_id, event_id, organization_id)` hacia `rooms`, restrictiva. Sin capacidad, sede ni equipamiento (sin demanda hoy).
   - Por qué tabla y no texto: la sala se reutiliza en muchas actividades, se ordena y se consulta por choques; un texto libre permitiría «Sala A» y «sala a» como espacios distintos (sección 2).
4. **Integridad:**
   - Único `(event_id, lower(name))` en `rooms`.
   - `CHECK` en `event_activities`: `room_id IS NULL OR starts_on IS NOT NULL` (una actividad sin programar no puede tener sala, DA-3).
   - La sala es del mismo evento y organización que la actividad por la clave foránea compuesta; con la columna nula el vínculo es opcional.
   - **Sin restricción de exclusión** sobre el cruce de horarios: la regla de «sala ocupada» se comprueba en la Action con el evento bloqueado (DA-10). Una restricción `btree_gist` queda como deuda P3 (necesita la extensión en todos los entornos).
   - Índice `(event_id, room_id, starts_on, starts_at)` en `event_activities` para la consulta de choques; se crea solo si el `EXPLAIN` de F2/F3 muestra que hace falta.
   - Sin borrado lógico en `rooms` (catálogo sin historial); eliminar una sala usada se bloquea en la Action con un error explícito (DA-13), y la clave foránea restrictiva lo respalda.
   - Permisos y aislamiento: `Room` con `BelongsToOrganization`; reutiliza `activities.manage` y `activities.delete` (`org_admin` y `organizer`; eliminar, `org_admin`), sin permisos nuevos.
   - Historial: auditoría con ids (alta, edición, orden y eliminación de salas; cada movimiento de actividad con antes y después de fecha, hora y sala), sin datos personales.
5. **Cambio:** aditivo y reversible. Una migración crea `rooms`; otra agrega `event_activities.room_id` con su clave foránea y el `CHECK`; cada una con su `down()` (quita la columna y la tabla, y se pierden las salas y sus asignaciones). Todas las actividades existentes quedan sin sala y siguen válidas (el `CHECK` se cumple con la columna nula). Sin datos que transformar. Verificación: pruebas de esquema (las restricciones rechazan lo inválido), prueba de aislamiento y `OrganizationIdImmutableTest`. Las migraciones las aplica el humano.
6. **Alternativa descartada:** `Venue` y `Room` de la organización reutilizables entre ediciones (la propuesta original del glosario): exige construir sedes y su relación con el evento sin que nadie lo pida hoy; el evento ya funciona con texto. Se ofrecerá «copiar salas de otro evento» cuando haga falta. Otra descartada: una columna de texto `room` en la actividad (ver el punto 3).
7. **Preguntas de negocio:** ninguna abierta para el esquema.

### 8.5 Plan 035: lugares del evento, cupo de las actividades y responsables (aprobada el 2026-11-26 con el plan; DA-1, DA-3, DA-4, DA-5, DA-6, DA-10 y DA-11)

1. **Necesidad:** el programa debe cubrir actividades fuera del recinto (un parque, un espacio público) y actividades con cupo (en la ANPR, los talleres). Hoy `rooms` solo guarda nombre y orden y toda sala es exclusiva; `event_activities` no sabe de cupo ni de lugares externos. Dueño: módulo de programa (`app/Actions/Program/`). Ciclo de vida: los lugares se crean, editan, ordenan y eliminan como hasta ahora; el cupo, el punto de reunión y el transporte viven y mueren con la actividad; los responsables se eliminan con la actividad o cuando se anonimiza a la persona.
2. **Inspección:** `rooms` (plan 031, §8.4) con `name`, `position` y las claves compuestas; `event_activities.room_id`; `speakers.email` y `contacts.email` son el patrón de datos personales que `PersonRecords` localiza por correo. No existe ninguna tabla de asistentes, inscripciones ni boletos.
3. **Modelo propuesto:**
   - `rooms` (columnas nuevas): `kind varchar(16)` `NOT NULL` por defecto `'room'`; `capacity integer` nula; `capacity_is_public boolean` `NOT NULL` por defecto `false`; `address varchar(255)` nula; `map_url varchar(2048)` nula.
   - `event_activities` (columnas nuevas): `quota integer` nula; `meeting_point varchar(500)` nula; `transport_info varchar(500)` nula (no nula significa «incluye transporte»).
   - `activity_contacts` (tabla nueva, ámbito **evento**): `id uuid`, `organization_id`, `event_id`, `activity_id`, `name varchar(120)`, `phone varchar(40)` nulo, `email varchar(254)` nulo, `position smallint`, `is_public boolean` `NOT NULL` por defecto `false`, `timestamps`.
   - Por qué tabla propia para los responsables y no texto libre: la marca de visibilidad es por persona, y la privacidad necesita localizarlos y borrarlos por correo (sección 8.3).
4. **Integridad:**
   - `CHECK (kind IN ('room','external'))`, `CHECK (capacity IS NULL OR capacity > 0)` en `rooms`; `CHECK (quota IS NULL OR quota > 0)` en `event_activities`.
   - `activity_contacts`: clave foránea compuesta `(activity_id, event_id, organization_id)` hacia `event_activities(id, event_id, organization_id)` con borrado en cascada; clave foránea compuesta `(event_id, organization_id)` hacia `events`; trigger de organización inmutable como en `rooms`; único `(activity_id, position)`.
   - Que punto de reunión, transporte y responsables solo existan cuando el lugar es externo, el tope de 5 responsables por actividad y que el tipo de un lugar no cambie mientras tenga actividades (plan 035, DA-10) se comprueban en las Actions con el evento bloqueado; la base garantiza los valores positivos, el tipo válido y las claves compuestas.
   - Sin borrado lógico en `activity_contacts`: se eliminan con la actividad (cascada) o por anonimización de la persona (`PersonDataEraser`).
   - Permisos y aislamiento: `ActivityContact` con `BelongsToOrganization`; reutiliza `activities.manage` y `activities.delete`, sin permisos nuevos.
   - Datos personales: nombre, teléfono y correo de los responsables entran a `PersonalDataInventory` como modelo **cubierto** (`deleted`) y a `docs/privacidad.md` §2 y §6; sin dato personal en la auditoría ni en los registros.
   - Historial: auditoría con ids y nombres de campos; de los responsables, solo cuántos hay y qué ids cambian.
5. **Cambio:** aditivo y reversible. Una migración agrega las columnas de `rooms` con sus `CHECK`; otra agrega las de `event_activities`; otra crea `activity_contacts`; cada una con su `down()` (se pierden los lugares externos y sus datos al revertir). Todas las salas existentes quedan con tipo `room` y las actividades sin cupo ni datos externos, y siguen siendo válidas. Sin datos que transformar. Verificación: pruebas de esquema (`CHECK`, claves compuestas, cascada, valores por defecto) y subida y bajada en una base local. Las migraciones las aplica una persona a las bases reales.
6. **Alternativa descartada:** un modelo aparte para los lugares externos; un texto libre «contacto» en la actividad; categorías de lugares (el tipo basta); capacidad por montaje y equipamiento (sin demanda hoy).
7. **Preguntas de negocio:** ninguna abierta para el esquema.

### 8.6 Plan 040: campos por defecto de patrocinadores y hospedajes, y tipo de pregunta «calificación» (aprobada el 2026-12-09 con el plan; DA-1 a DA-3)

1. **Necesidad:** el equipo registra en cada evento las mismas preguntas propias (descripción, representante, teléfono, correo y galería del patrocinador) y quiere que sean campos fijos de todos los eventos, además de logotipo, sitio web, teléfono, correo y categoría en estrellas del hospedaje. Hoy esos datos viven en `extra_fields` (JSON por evento) y no se pueden usar ni proteger como columnas.
2. **Inspección:** `sponsors` y `lodgings` (§8.1, plan 030) con `extra_fields`; `lodging_images` es el patrón de la galería; `extra_field_definitions.type` tiene un `CHECK` con nueve tipos; `PersonalDataInventory` declara `Sponsor` y `Lodging` como exentos («sin personas»), lo que deja de ser cierto con el representante.
3. **Modelo propuesto:**
   - `sponsors` (columnas nuevas, todas nulas): `description text`, `contact_name varchar(160)`, `phone varchar(40)`, `email varchar(254)`.
   - `sponsor_images` (tabla nueva, ámbito **evento**): `id uuid`, `organization_id`, `event_id`, `sponsor_id`, `path varchar(255)` (ruta del disco `media`, nunca una URL), `position integer` por defecto 0, `timestamps`; igual que `lodging_images`.
   - `lodgings` (columnas nuevas, todas nulas): `logo_path varchar(255)`, `website_url varchar(2048)`, `phone varchar(40)`, `email varchar(254)`, `stars smallint`.
   - `extra_field_definitions.type` admite `rating` (calificación entera de 1 a 5, guardada como entero en `extra_fields`).
   - Fase F4 (migración `2026_12_09_100400`, aditiva y reversible): `sponsors` gana `social_links text`, `video_url varchar(2048)`, `logo_dark_path varchar(255)`, `brochure_path varchar(255)`, `image_consent boolean`, `internal_notes text`; `lodgings` gana `distance varchar(120)`, `booking_contact varchar(254)`, `rate_valid_until date`, `amenities json` (claves de la lista fija de `LodgingAmenities`), `map_url varchar(2048)`, `cancellation_policy text`, `social_links text`, `internal_notes text`. Todas nulas. Son campos fijos que nacen **ocultos** en cada evento; los enlaces, la fecha y los servicios se validan en las Actions, el PDF por su contenido. `internal_notes` es interno (nunca público); las rutas de archivo son del disco `media` y se borran de él al reemplazarlas o al eliminar el patrocinador.
4. **Integridad:**
   - `CHECK (stars IS NULL OR stars BETWEEN 1 AND 5)` en `lodgings`; el `CHECK` de tipo de `extra_field_definitions` pasa a incluir `rating`.
   - `sponsor_images`: clave foránea compuesta `(event_id, organization_id)` hacia `events` (`restrict`) y `(sponsor_id, organization_id)` hacia `sponsors` (`cascade`); disparador de `organization_id` inmutable y RLS (`tenant_isolation`); índice `(sponsor_id, position)`; hasta 10 por patrocinador, validado en la Action.
   - Formato de teléfono y correo (y que el sitio sea `http`/`https`) se validan en las Actions por `SponsorRules` y `LodgingRules`.
   - Permisos y aislamiento: `SponsorImage` con `BelongsToOrganization`; sin permisos nuevos (reutiliza `sponsors.manage` y `lodgings.manage`).
   - Datos personales: el nombre, teléfono y correo del representante del patrocinador entran a `PersonalDataInventory` como modelo **cubierto** (`replaced`; se localizan por correo igual que los responsables de actividad) y a `docs/privacidad.md` §2 y §6. El teléfono y el correo del hospedaje son datos de contacto del negocio: `Lodging` sigue exento, con la razón actualizada. Los campos **internos** (representante, teléfono y correo del patrocinador) nunca salen a la landing, al sitio público ni a la API; cada campo fijo declara en `FormFields` si es público o interno.
5. **Cambio:** aditivo y reversible. `2026_12_09_100000` amplía el `CHECK` de tipo; `2026_12_09_100100` agrega las columnas de `sponsors` y crea `sponsor_images`; `2026_12_09_100200` agrega las de `lodgings`; la migración de datos de la F3 (`2026_12_09_100300`) mueve las respuestas de las preguntas propias coincidentes (lista cerrada de etiquetas) a las columnas y retira esas definiciones, y su `down()` las recrea y devuelve los valores a `extra_fields`. Para poder revertir, la migración crea `extra_field_moves` (`id`, `organization_id` con RLS y borrado en cascada, `scope`, `target`, `definition` y `moves` en JSON, `timestamps`): guarda la definición retirada y, por registro, el valor original y dónde quedó. Una pregunta solo se mueve si TODOS sus valores caben en el campo fijo (largo máximo, campo vacío, hueco en la galería); si no, se queda como está. Los archivos nunca se mueven ni se borran. Una pregunta propia que era obligatoria deja el campo fijo opcional (se puede volver a exigir en el editor del formulario). Cada una con su `down()`; las aplica el humano en Railway.
6. **Alternativa descartada:** dejar los datos en `extra_fields` y solo marcar las preguntas como «por defecto» (no se pueden validar ni proteger como columnas ni usar desde la landing); una tabla de contactos por patrocinador (un solo representante basta hoy).
7. **Preguntas de negocio:** ninguna abierta para el esquema (DA-1 a DA-3 resueltas en el plan).

### 8.7 Plan 038 F5: plantillas guardadas e historial de versiones de la landing (aprobada el 2026-12-10 por Gabriel, con la delegación de Antonio del 2026-11-12)

1. **Necesidad:** quien arma landings quiere reutilizar una sección o una landing completa entre eventos (plantillas) y volver a una versión anterior del borrador o de lo publicado (historial).
2. **Inspección:** `event_landings` guarda `draft_blocks` y `published_blocks` en `jsonb` (§8.1, plan 022/033) con un `CHECK` de 200 bloques y 512 KB (migración `2026_12_08_200000`); no existe otro lugar donde guardar plantillas ni versiones.
3. **Modelo propuesto:**
   - `landing_templates` (ámbito **organización**, la comparten todos sus eventos): `id uuid`, `organization_id`, `name varchar(80)`, `scope varchar(10)` (`section` o `landing`), `blocks jsonb`, `created_by` (usuario, nulo si se borra), `timestamps`. Hasta 50 por organización, validado en la Action.
   - `landing_versions` (ámbito **evento**): `id uuid`, `organization_id`, `event_id`, `event_landing_id`, `landing_version` (el número de versión de la landing al guardarse), `kind varchar(12)` (`published`, `draft` o `restore`), `blocks jsonb`, `created_by` (nulo si se borra el usuario), `created_at timestamptz(6)`. Solo se inserta; se conservan las 30 últimas por landing (la Action poda las anteriores).
4. **Integridad:**
   - `CHECK` de `scope` y de `kind`; en `blocks` de ambas, `jsonb_typeof = 'array'`, hasta 200 elementos y 512 KB (los mismos límites que `event_landings`).
   - `landing_versions`: clave foránea compuesta `(event_id, organization_id)` hacia `events` (`restrict`) y `(event_landing_id, organization_id)` hacia `event_landings` (`cascade`); índice `(event_landing_id, created_at)`.
   - Ambas: disparador de `organization_id` inmutable y RLS (`tenant_isolation`); `BelongsToOrganization`; `landing_templates` con índice `(organization_id, created_at)`.
   - Permisos: sin permisos nuevos; se reutiliza `events.manage` mediante las habilidades `manageLandingTemplates` y `restoreLandingVersion` de `EventPolicy` (org_admin y organizer sí; revisor, no).
   - Contenido: las plantillas se guardan sin imágenes (se vuelven a elegir al usarlas) y sin bloques propios de un evento (categorías, patrocinadores con selección propia); restaurar una versión se revalida con las mismas reglas que un guardado, y las imágenes que citan las versiones se conservan al publicar.
   - Auditoría: `landing_template_saved`, `landing_template_deleted` y `landing_version_restored` registran solo identificadores, nunca el contenido.
   - Datos personales: no contienen datos personales de personas inscritas. Entran a `PersonalDataInventory` como exentos con su razón; `landing_versions` se purga con el evento (`EventEraser`) y con la convocatoria (`CallEraser`).
5. **Cambio:** aditivo y reversible. `2026_12_10_100000` crea `landing_templates` y `2026_12_10_100100` crea `landing_versions`; cada `down()` desactiva RLS y borra la tabla. Las aplica el humano en Railway con `php artisan migrate --force`.
6. **Alternativa descartada:** guardar el historial dentro de `event_landings` (crece sin control y no se puede podar ni auditar por separado); plantillas por evento (no se compartirían entre eventos).
7. **Preguntas de negocio:** ninguna abierta.

### 8.8 Plan 041: páginas públicas de patrocinadores y hospedajes (aprobada el 2026-12-10 por Gabriel, con la delegación de Antonio del 2026-11-12; DA-1)

1. **Necesidad:** el evento publica una página de patrocinadores y otra de hospedajes, cada una con su landing armada en el editor y, debajo, el directorio de los registrados.
2. **Inspección:** `event_landings` ya guarda borrador, publicación y versión por evento o por convocatoria (`call_id`), con índices únicos parciales; reutilizarla da editor, historial y publicación sin tablas nuevas.
3. **Modelo propuesto:** dos columnas en `event_landings`: `page varchar(20)` nula (`sponsors` o `lodgings`; nula = landing del evento o de una convocatoria) y `show_directory boolean` por defecto `true` (si se muestra el directorio bajo la landing de la página).
4. **Integridad:**
   - `CHECK` `page IS NULL OR page IN ('sponsors','lodgings')` y `CHECK` `page IS NULL OR call_id IS NULL` (una landing es del evento, de una convocatoria o de una página).
   - `event_landings_event_only_unique` pasa a `(event_id) WHERE call_id IS NULL AND page IS NULL`; nuevo único parcial `event_landings_page_unique (event_id, page) WHERE page IS NOT NULL`.
   - Sin tablas nuevas: el aislamiento por organización, la RLS y la purga con el evento (`EventEraser`) ya cubren la fila.
   - Permisos: se reutiliza `events.manage` (`viewLanding`, `updateLanding`, `publishLanding` de `EventPolicy`).
5. **Cambio:** aditivo y reversible. `2026_12_10_200000_add_page_to_event_landings`; su `down()` borra antes las landings de página (con sus versiones e imágenes), repone el índice anterior y quita restricciones y columnas. La aplica el humano en Railway con `php artisan migrate --force`.
6. **Alternativa descartada:** una tabla nueva `event_pages` (duplicaría el editor, el historial y la publicación).
7. **Preguntas de negocio:** ninguna abierta.
