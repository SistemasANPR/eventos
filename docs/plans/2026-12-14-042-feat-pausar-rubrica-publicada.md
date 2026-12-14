# feat: pausar y reanudar una rúbrica publicada

- **Fecha:** 2026-12-14
- **Estado:** Borrador
- **Esfuerzo:** M
- **Deuda relacionada:** DT-31 (archivar una rúbrica publicada): este plan **no** la cierra; ver «Fuera».

## 1. Objetivo y alcance

Hoy una rúbrica publicada queda activa para siempre: la única forma de detener la evaluación de un tipo de propuesta es cerrar el periodo de evaluación de **todo** el evento o publicar una versión nueva. El organizador necesita detener la calificación de **un tipo de propuesta** (por ejemplo, para corregir un criterio mal redactado) sin perder lo ya evaluado ni tocar los demás tipos, y reanudarla después con la misma rúbrica.

**Dentro:**
- Estado nuevo `paused` de una versión de rúbrica publicada, y las acciones «Pausar» y «Reanudar» (Actions, Policy, pantalla de rúbricas del organizador).
- Mientras está en pausa, el evaluador **no puede enviar ni guardar borradores** de ese tipo de propuesta; ve el detalle de la propuesta y el motivo, nunca un formulario que el servidor rechazaría.
- Lo ya guardado (borradores y evaluaciones enviadas) se conserva y los resultados no cambian.
- Auditoría de quién pausó o reanudó y cuándo.

**Fuera:**
- Archivar o borrar rúbricas (DT-31) y cualquier estado de «archivada».
- Pausar el evento completo: eso ya lo hace el cierre del periodo de evaluación (`CloseReviewPeriod`); no se toca.
- Correos o notificaciones a los evaluadores (DA-5).
- Motivo escrito de la pausa visible al evaluador (DA-4).
- Aviso o contador de «rúbrica en pausa» en el panel de avance del organizador y en el resumen del evaluador (`ReviewerSummary`).
- Programar una pausa o una reanudación automática.
- Cambios en la edición de la rúbrica (la edición y el versionado de `SaveRubric` se mantienen).

## 2. Punto de partida

Medido el 2026-12-14 sobre `staging` (hechos del código, no suposiciones):

- `rubrics.status` es una columna `string(20)` con `CHECK (status IN ('draft','published'))` (migración `2026_11_13_200000_create_rubrics_tables.php`); el enum `App\Enums\RubricStatus` tiene `Draft` y `Published`. Añadir un estado exige una migración que cambie el `CHECK`.
- **Cuatro lugares deciden «la rúbrica vigente» con el mismo criterio** (la `published` de mayor `version` del evento y el tipo), cada uno con su propia consulta:
  - `Support/Reviews/PublishedRubrics::latestFor()`: lo usan `SubmitReview` (línea 82) y la pantalla `EvaluateSubmission` (línea 234);
  - `Support/Reviews/BlindReview::appliesTo()`: el modo ciego; **sin rúbrica publicada falla cerrado** (trata la propuesta como ciega);
  - `Support/Reviews/ReviewCoverage::minimums()`: el mínimo de evaluadores; sin rúbrica publicada usa `DEFAULT_MIN_REVIEWERS = 2`.
- **Nada «retira» las versiones antiguas:** al publicar la versión 2, la 1 sigue `published`; solo gana la de mayor número. Consecuencia directa: si «pausar» se implementara solo cambiando el estado de la versión 2 y las consultas siguieran filtrando `published`, **la versión 1 pasaría a ser la vigente** y el tipo seguiría evaluándose con una rúbrica obsoleta. Es el riesgo principal de este plan (R-1).
- `SaveRubric` edita en sitio una rúbrica publicada sin evaluaciones y crea una versión nueva en borrador si ya tiene evaluaciones; solo mira `status === Published` (línea 86).
- `RubricsTable` pinta el estado con un `match` **sin rama por defecto** sobre `RubricStatus` (líneas 41 a 44): un caso nuevo del enum sin cubrir lanza `UnhandledMatchError`. `RubricForm::willCreateNewVersion()` y la acción «Nueva versión» comparan con `Published`.
- El evaluador ya tiene un mecanismo de «no se puede calificar»: `EvaluateSubmission::cannotGradeReason()` (conflicto, periodo cerrado, sin rúbrica) y la vista `filament.reviewer.cannot-grade`. `SubmitReview` lanza `ReviewPeriodClosed` y `NoPublishedRubric` (excepciones de dominio).
- Los resultados (`ComputeSubmissionResults`) usan la rúbrica con que **se hizo cada evaluación** (`reviews.rubric_id`), no la vigente.
- El cierre del periodo (`CloseReviewPeriod` / `ReopenReviewPeriod`) es el precedente: Action con bloqueo de fila, error si el estado no corresponde, auditoría con `activity()` y sin columna de autor (DT-25).
- Todo se hace hoy con el permiso `rubrics.manage` (`RubricPolicy`: ver, crear, editar, publicar). Duplicar un evento **no** copia rúbricas.
- Pruebas existentes: `tests/Feature/Reviews/RubricTest.php`, `RubricPanelTest.php`, `tests/Support/RubricUsage.php`.
- Numeración: el último plan es el 041 en `staging` y en todas las ramas locales y remotas; este es el 042.

## 3. Decisiones

Resumen: la pausa es un **estado de la versión** (`paused`), no un campo aparte; la «versión vigente» de un tipo pasa a resolverse en **un solo lugar** que distingue «sin rúbrica» de «en pausa»; el permiso es el actual `rubrics.manage`.

### DA-1 · Qué bloquea la pausa — se recomienda **solo enviar y guardar borradores**

- **Opción A (recomendada):** la pausa impide `SubmitReview` (envío y borrador) del tipo afectado. El evaluador sigue viendo la propuesta, y lo guardado se conserva. Los resultados, la cobertura y el modo ciego no cambian.
- **Opción B:** además oculta la propuesta al evaluador. Descartada: obliga a decidir qué pasa con archivos y descargas en plena pausa, y no aporta nada a quien solo quiere corregir la rúbrica.

### DA-2 · Dónde se guarda la pausa — se recomienda **un valor `paused` del estado**

- **Opción A (recomendada):** `RubricStatus::Paused` y una migración que amplía el `CHECK` a `('draft','published','paused')`. Sigue ADR-0005 («estados como enum con `CHECK`, nunca varios booleanos que se contradigan»). Reanudar devuelve la versión a `published`. No hay columnas nuevas ni datos que migrar: las filas actuales no cambian.
- **Opción B:** columna `paused_at` nullable. Descartada: dejaría combinaciones sin sentido (`draft` con `paused_at`) que habría que prohibir con otra restricción.
- Quién pausó y cuándo queda en la auditoría (`spatie/laravel-activitylog`), como en el cierre del periodo (DT-25); sin columna de autor.

### DA-3 · Qué es «la versión vigente» — se recomienda **resolverla en un único lugar**

La versión vigente de un tipo es la de mayor `version` entre las **publicadas y pausadas**. Si es `published`, se evalúa; si es `paused`, hay pausa; si no hay ninguna, «sin rúbrica publicada» (como hoy). `PublishedRubrics` expone esa resolución y los tres consumidores (`SubmitReview`/`EvaluateSubmission`, `BlindReview`, `ReviewCoverage`) la usan en vez de repetir su consulta. Una versión antigua `published` **no** vuelve a ser la vigente por pausar la nueva.

### DA-4 · Motivo de la pausa — se recomienda **sin motivo escrito en esta versión**

El evaluador ve un mensaje fijo traducido («esta rúbrica está en pausa; no se puede calificar por ahora»). No se guarda texto libre: evitaría decidir su longitud, su idioma y si puede contener datos personales. Si se necesita, es un plan aparte.

### DA-5 · Avisar a los evaluadores — se recomienda **no enviar correo**

Un correo exigiría una entrada en el catálogo (`NotificationCatalog`) con plantilla es/en y su prueba (ADR-0009). El evaluador ve el estado al abrir la propuesta. Se puede añadir después sin cambiar este contrato.

### DA-6 · Publicar una versión nueva mientras otra está en pausa — se recomienda **la nueva pasa a ser la vigente y activa**

La versión nueva publicada (mayor `version`) es la vigente según DA-3, así que el tipo vuelve a evaluarse con ella. La versión pausada queda como historial con su etiqueta «En pausa» y no se modifica (sin escrituras sobre otra fila). Si se quiere evitar la etiqueta confusa, la alternativa es que `PublishRubric` la devuelva a `published`; se descarta por añadir una escritura cruzada sin efecto funcional.

### DA-7 · Permiso — se recomienda **reutilizar `rubrics.manage`**

Pausar y reanudar son métodos nuevos de `RubricPolicy` (`pause`, `resume`) con el mismo permiso que publicar. No se crea un permiso ni se cambia la matriz de roles (AGENTS.md, acción 9, quedaría fuera de juego).

### DA-8 · Qué hace el botón «Calificar» de la lista del evaluador durante la pausa — se recomienda **mostrarlo y explicar al entrar**

Ocultarlo exigiría resolver la rúbrica por fila (una consulta por propuesta). Se deja visible: la pantalla muestra el motivo en lugar del formulario y el servidor es quien decide (`SubmitReview`).

## 4. Contrato

**Datos (propuesta de `docs/database-design.md` §6, a registrar como §8.9 al aprobar el plan):**

1. *Necesidad:* un estado de la versión de rúbrica para detener y reanudar la evaluación de un tipo de propuesta; módulo dueño: evaluación por comité (plan 011); ciclo de vida: `draft → published ⇄ paused`.
2. *Inspección:* tabla `rubrics` (columna `status` con `CHECK` `rubrics_status_check`), sus claves compuestas con `organization_id` y el trigger que impide cambiar `organization_id`; sin dependencias externas al `CHECK`.
3. *Modelo:* sin tablas ni columnas nuevas; ámbito sin cambio (organización y evento). Se amplía el conjunto de valores permitidos de `status`.
4. *Integridad:* se sustituye `rubrics_status_check` por uno que admite `paused`; sin índices nuevos; permisos y auditoría como en §5.
5. *Cambio:* una migración que reemplaza el `CHECK`; filas actuales intactas; compatible hacia atrás durante el despliegue (el código viejo no escribe `paused`). Reversa: antes de restaurar el `CHECK` anterior, las filas `paused` vuelven a `published`. Se aplica **solo en la base local** por el agente; el humano la aplica en una base real (AGENTS.md, acción 1).
6. *Alternativa descartada:* DA-2 opción B.
7. *Preguntas de negocio:* ninguna.

**Código:**
- `RubricStatus::Paused` y su etiqueta traducida (`lang/es/rubrics.php`, `lang/en/rubrics.php`; la prueba de paridad es/en las vigila).
- Actions `PauseRubric` y `ResumeRubric` (una por caso de uso, `handle()`), en la organización de la rúbrica, con bloqueo de fila y auditoría (`rubric_paused`, `rubric_resumed`).
- Excepción de dominio `RubricPaused` con código estable `RUBRIC_PAUSED`, lanzada por `SubmitReview` y mostrada en `EvaluateSubmission` como notificación persistente, igual que `NoPublishedRubric`.
- Sin rutas JSON, sin webhooks, sin entrada en `docs/api/endpoints.md`, sin Form Request nuevo (las acciones no reciben datos del cliente más allá del identificador de la rúbrica).

## 5. Permisos, aislamiento y datos personales

| Pregunta | Respuesta |
|---|---|
| ¿Qué roles pueden hacer qué? | Quien tenga `rubrics.manage` en la organización (los mismos que publican): pausar y reanudar. El evaluador no puede ni ver las acciones. Cualquier otro rol: denegado |
| ¿Qué Policy cubre cada acción y dónde se prueba? | `RubricPolicy::pause` y `::resume` (nuevas), invocadas por las Actions con `authorizeActor`; pruebas en `tests/Feature/Reviews/` con un caso permitido y uno denegado por rol |
| ¿Modelos nuevos con datos de una organización? | No. `Rubric` ya usa `BelongsToOrganization`; se vuelve a cubrir el 404 entre organizaciones |
| ¿El acceso cruza eventos o depende de `event_assignments`? | No cruza. La rúbrica se busca acotada a su evento (como `SaveRubric`); una de otro evento u otra organización responde 404. El evaluador sigue limitado a sus asignaciones (`ReviewerAssignments`) |
| ¿Datos personales nuevos? | No. La auditoría registra el identificador del actor y de la rúbrica, sin textos de la rúbrica ni comentarios de evaluadores |
| ¿Archivos? | No aplica |
| ¿Dinero, pagos o webhooks? | No aplica |
| ¿Correos o notificaciones? | Ninguno (DA-5). Solo la notificación en pantalla |
| ¿Qué se registra en la auditoría? | `rubric_paused` y `rubric_resumed` con `organization_id`, `event_id`, `version`, estado anterior y nuevo, actor y fecha |

## 6. Estrategia por fases

Cada fase deja el repo en verde y termina en su propio commit.

| Fase | Qué se hace | Esfuerzo |
|---|---|---|
| F0 | Resolver «la versión vigente» en un único lugar (DA-3) sin cambiar el comportamiento actual: `PublishedRubrics` lo expone y `SubmitReview`, `EvaluateSubmission`, `BlindReview` y `ReviewCoverage` lo usan. Las pruebas actuales siguen en verde (refactor protegido por pruebas, no cambia lo que ve nadie) | S |
| F1 | Migración del `CHECK`, `RubricStatus::Paused`, ramas del `match` de `RubricsTable` y etiquetas es/en; pruebas del esquema | S |
| F2 | `PauseRubric`, `ResumeRubric`, métodos de la Policy, auditoría y `RubricPaused` en `SubmitReview`; pruebas de los criterios de negocio y de aislamiento | M |
| F3 | Pantalla del organizador (acciones «Pausar» y «Reanudar» con confirmación en `RubricsTable`) y pantalla del evaluador (motivo en `EvaluateSubmission`); verificación en navegador a ~375 px y ~1280 px | S |

## 7. Criterios de aceptación

Cada uno tiene al menos una prueba cuyo nombre lo cita (`CA-042-n: ...`) o declara su comprobación manual.

**Pausar y reanudar**
- **CA-042-1:** *Dado* una rúbrica `published` y un usuario con `rubrics.manage` en su organización, *cuando* la pausa, *entonces* queda `paused`, con la misma versión y los mismos criterios, y se registra `rubric_paused` con actor, estado anterior y nuevo.
- **CA-042-2:** *Dado* una rúbrica `paused`, *cuando* quien tiene `rubrics.manage` la reanuda, *entonces* vuelve a `published` con la misma versión y se registra `rubric_resumed`.
- **CA-042-3:** *Dado* una rúbrica en borrador, *cuando* se intenta pausar, *entonces* se rechaza con error de validación y no cambia.
- **CA-042-4:** *Dado* una rúbrica ya `paused`, *cuando* se vuelve a pausar, o una `published` que se reanuda, *entonces* se rechaza con error de validación y no se duplica la auditoría.
- **CA-042-5:** *Dado* dos peticiones simultáneas para pausar la misma rúbrica, *cuando* se ejecutan, *entonces* una tiene éxito y la otra recibe el error de CA-042-4; queda una sola entrada de auditoría.

**Efecto en el evaluador**
- **CA-042-6:** *Dado* una rúbrica `paused` y una asignación válida, *cuando* el evaluador intenta enviar la evaluación, *entonces* `SubmitReview` lanza `RubricPaused` (código `RUBRIC_PAUSED`) y no se guarda nada ni cambia la asignación.
- **CA-042-7:** *Dado* una rúbrica `paused`, *cuando* el evaluador intenta guardar un borrador, *entonces* se rechaza igual que en CA-042-6.
- **CA-042-8:** *Dado* una rúbrica `paused`, *cuando* el evaluador abre la propuesta, *entonces* ve el detalle de la propuesta y el mensaje de pausa, y **no** el formulario.
  Manual: en `/reviewer/{organización}`, abrir una propuesta de un tipo con la rúbrica pausada a ~375 px y a ~1280 px; sin errores en la consola.
- **CA-042-9:** *Dado* una rúbrica reanudada, *cuando* el evaluador abre la misma propuesta, *entonces* vuelve a ver el formulario con sus borradores y respuestas guardados antes de la pausa.
- **CA-042-10:** *Dado* una pausa de la rúbrica de un tipo, *cuando* un evaluador califica una propuesta de **otro** tipo del mismo evento, *entonces* se guarda con normalidad.
- **CA-042-11:** *Dado* un evento con el periodo de evaluación cerrado y una rúbrica `paused`, *cuando* el evaluador abre la propuesta, *entonces* el motivo mostrado es el del periodo cerrado (el orden de motivos es conflicto, periodo cerrado, pausa, sin rúbrica).

**Conservación y consistencia**
- **CA-042-12:** *Dado* evaluaciones enviadas con una rúbrica, *cuando* se pausa y se reanuda, *entonces* sus evaluaciones, respuestas, historial y `rubric_id` no cambian, y los resultados de `ComputeSubmissionResults` son idénticos antes, durante y después.
- **CA-042-13:** *Dado* la versión 1 `published` y la versión 2 `paused` del mismo tipo, *cuando* un evaluador intenta calificar, *entonces* hay pausa (`RubricPaused`) y **no** se califica con la versión 1.
- **CA-042-14:** *Dado* la versión 2 `paused` con `blind_review` activo y la versión 1 con `blind_review` apagado, *cuando* se consulta `BlindReview::appliesTo`, *entonces* aplica la revisión ciega de la versión 2 (la pausa no destapa a los autores).
- **CA-042-15:** *Dado* la versión 2 `paused` con `min_reviewers` 3 y la versión 1 con 2, *cuando* se calcula la cobertura, *entonces* el mínimo es 3.
- **CA-042-16:** *Dado* la versión 2 `paused`, *cuando* se publica la versión 3, *entonces* la 3 es la vigente y se puede calificar con ella, y la 2 sigue `paused` sin modificarse (DA-6).
- **CA-042-17:** *Dado* un tipo sin ninguna rúbrica publicada ni pausada, *cuando* el evaluador intenta calificar, *entonces* sigue ocurriendo `NoPublishedRubric` (sin regresión).

**Edición durante la pausa**
- **CA-042-18:** *Dado* una rúbrica `paused` sin evaluaciones, *cuando* el organizador la edita, *entonces* se guarda en sitio y **sigue `paused`**; con evaluaciones, se crea la versión siguiente en borrador y la pausada queda intacta (mismo comportamiento que `published`).

**Permisos y aislamiento**
- **CA-042-19:** *Dado* un usuario sin `rubrics.manage` (evaluador, ponente, miembro sin el permiso), *cuando* intenta pausar o reanudar, *entonces* se deniega y la rúbrica no cambia.
- **CA-042-20:** *Dado* un organizador de la organización A, *cuando* pide pausar o reanudar una rúbrica de la organización B (o de otro evento) por su identificador, *entonces* la respuesta es 404.
- **CA-042-21:** *Dado* la acción «Pausar» o «Reanudar» en la pantalla de rúbricas, *cuando* el usuario no tiene permiso, *entonces* el botón no aparece, y aun así el servidor rechaza la llamada directa (CA-042-19).

**Pantalla del organizador y datos**
- **CA-042-22:** *Dado* la lista de rúbricas del evento, *cuando* una está `paused`, *entonces* se muestra con la etiqueta «En pausa», con icono y texto (no solo color), sin error en ninguna fila; «Pausar» aparece solo en las `published` y «Reanudar» solo en las `paused`, ambas con confirmación.
  Manual: en la pantalla de rúbricas del evento, pausar y reanudar una rúbrica a ~375 px y a ~1280 px; sin errores en la consola.
- **CA-042-23:** *Dado* la migración aplicada, *cuando* se intenta guardar un `status` distinto de `draft`, `published` o `paused`, *entonces* la base lo rechaza; las filas existentes conservan su estado.
- **CA-042-24:** *Dado* la migración revertida con filas `paused`, *cuando* se ejecuta la reversa, *entonces* esas filas quedan `published` y el `CHECK` anterior se restablece sin error.

## 8. Riesgos

| Riesgo | Mitigación |
|---|---|
| **R-1:** al pausar la versión nueva, una versión antigua `published` vuelve a ser la vigente y el tipo se evalúa con una rúbrica obsoleta (o se destapa o cambia el modo ciego) | DA-3: una sola resolución de la versión vigente (F0) y los criterios CA-042-13 a 15 como pruebas que fallan primero |
| Un `match` sobre `RubricStatus` sin rama nueva lanza `UnhandledMatchError` y rompe la lista de rúbricas | F1 añade la rama y CA-042-22 lo cubre; se busca todo uso del enum antes de cerrar la fase |
| Un envío que ya empezó cuando alguien pausa podría guardarse justo después de la pausa | `SubmitReview` resuelve la rúbrica **dentro** de su transacción y, en F2, la lee con bloqueo compartido; la pausa bloquea la fila. Si el bloqueo no es viable, se documenta que un envío en vuelo en el instante exacto de la pausa puede completarse |
| Confusión del organizador con el cierre del periodo (también impide calificar) | Mensajes distintos y orden de motivos fijo (CA-042-11); el texto de ayuda de la acción explica la diferencia |
| La migración altera un `CHECK` de una tabla con datos | Reemplazo en una sola transacción, filas existentes cumplen el nuevo `CHECK`; aplicada por el humano en bases reales |
| Una versión pausada vieja con etiqueta «En pausa» confunde cuando ya hay otra vigente | DA-6 lo acepta; si molesta, se ajusta la etiqueta en un plan posterior |
| Sin aviso a los evaluadores, alguien puede perder el tiempo abriendo propuestas | DA-5: mensaje claro al entrar; el correo se puede añadir sin cambiar el contrato |

## 9. Registro de avance

> Se actualiza al cerrar cada fase, en un commit `docs(plans)`.

| Fase | Commit | Fecha | Notas (salida real de las validaciones) |
|---|---|---|---|
