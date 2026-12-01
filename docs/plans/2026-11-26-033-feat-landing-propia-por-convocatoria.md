# feat: Landing propia de cada convocatoria, con su editor y la plantilla de convocatoria

> Plan de mejora (fuera de la hoja de ruta R0 a R5). Es la especificación SDD (ADR-0001). `NNN` = 033: todos sus criterios son `CA-033-n`.
> `composer check:criteria` lee el **Estado** y los criterios de este archivo: no cambiar el formato de esas líneas.
> Amplía el plan 022 (landing del evento y su editor de bloques) y reutiliza su editor, su guardado, su publicación y sus imágenes.

- **Fecha:** 2026-11-26
- **Estado:** En curso (2026-11-27: F0 a F2 construidas y la plantilla alineada con la página; falta la verificación en navegador, CA-033-16, y registrar la suite completa)
- **Esfuerzo:** L
- **Deuda relacionada:** ninguna

## 1. Objetivo y alcance

Hoy «Diseñar landing» en la fila de una convocatoria abre el editor de la landing **del evento**: es la misma pantalla para el evento y para cada una de sus convocatorias, así que no se puede dar a una convocatoria su propia página. Además, el diseño de landing de convocatoria que se aplica a todas las convocatorias con sus datos (portada con estado y cuenta regresiva, fechas, ejes, requisitos, pasos, preguntas y anuncios de otras convocatorias) no se puede editar: sus textos viven en código.

Este plan da a **cada convocatoria su propia landing**, con su editor, y convierte ese diseño en una **plantilla opcional de bloques editables**.

**Dentro:**
- Una landing propia por convocatoria (`event_landings.call_id`), con borrador y versión publicada, creada con la plantilla de convocatoria al abrir su editor por primera vez, solo en borrador.
- El editor de la convocatoria: la misma pantalla del editor del evento, sobre la landing de esa convocatoria; «Diseñar landing» en la fila de la convocatoria lleva a él.
- Seis bloques propios de convocatoria: portada, fechas clave, ejes temáticos, requisitos y formulario, pasos y anuncio de otras convocatorias; más las preguntas frecuentes, que reutilizan el bloque `faq` con el diseño de la landing de convocatoria. Lo que cambia con la convocatoria (título, descripción, fechas, estado, ejes, formulario, límite de personas, otras convocatorias) se lee de ella al mostrar la página; el bloque solo guarda los textos que el organizador personaliza, y vacíos usan el dato real o un texto de relleno.
- «Usar la plantilla de convocatoria» en la biblioteca del editor: reemplaza los bloques por la plantilla, como cambio sin guardar que «Descartar» revierte.
- La página pública de la convocatoria usa su landing propia cuando está publicada; si no, la landing automática de siempre.

**Fuera:**
- Cambiar la landing del evento ni sus bloques.
- Landing propia de la convocatoria en inglés o portugués: igual que la automática, solo se usa en español (las etiquetas fijas del diseño están en español); en otros idiomas se conserva la página anterior.
- Duplicar la landing de una convocatoria al duplicar un evento.
- Historial de versiones y edición simultánea (como el plan 022).

## 2. Punto de partida

- **Editor:** `EditEventLanding` (Filament) monta el `LandingEditor` de React y guarda con `SaveLandingDraft`, `PublishEventLanding`, `DiscardLandingDraft` y `UploadLandingImage` sobre un `EventLanding`; una sola landing por evento (`unique(event_id)`).
- **Bloques:** lista blanca `LandingBlockType` con esquema por tipo en `LandingBlockRules`; `ResolveLandingBlocks` los convierte para el público y para el lienzo; `LandingRenderer` los dibuja igual en el sitio y en el lienzo.
- **Landing automática de convocatoria:** `CallLanding` (React) armada con `CallLandingData` y los textos de `lib/call-landings.ts`; diseño de la ANPR aprobado el 24 nov 2026.
- **Base de datos:** `call_for_submissions` ya tiene `unique(id, event_id, organization_id)` (plan 011).

## 3. Decisiones

Cerradas el 2026-11-26 por Gabriel (landing propia: «sí, una landing por convocatoria»; plantilla: «bloques editables por sección»).

- DA-1: la landing de la convocatoria **comparte tabla** con la del evento: `event_landings.call_id` opcional. Dos índices únicos parciales (una del evento, una por convocatoria) y clave foránea compuesta `(call_id, event_id, organization_id)`.
- DA-2: bloques `call_*` **solo** en la landing de una convocatoria; el servidor rechaza esos tipos en la del evento.
- DA-3: **datos vivos al mostrar**: fechas, estado, ejes, formulario y otras convocatorias salen de la convocatoria, nunca se copian a la landing.
- DA-4: la plantilla nace **en borrador**; la página pública no cambia hasta «Actualizar».
- DA-5: la portada del anuncio de otra convocatoria es la imagen de **su** portada, si su landing está publicada.
- DA-6: las imágenes de la landing de una convocatoria se sirven solo si su landing está publicada y la convocatoria **no es un borrador**.
- DA-8: **el editor muestra lo mismo que la página** (2026-11-27). La plantilla solo es la estructura: sus bloques salen vacíos y cada sección muestra lo que el organizador escribió y, donde lo dejó vacío, el contenido de la página automática de esa convocatoria (`buildLandingContent`: sus textos y portada propios de `lib/call-landings.ts`, si los tiene, y sus datos reales). El servidor ya no inventa textos de relleno; el lienzo y el sitio público arman ese contenido con los mismos datos (`preview.call.data` y `slugs`; `landing` y `slugs` en la página).
- DA-9 (reemplazada por DA-10 en lo de «se añade desde la biblioteca»): **encabezado del sitio como bloque del evento** (2026-11-27, decidido por Gabriel). El bloque `site_header` (nombre obligatorio, subtítulo y enlace https opcionales) solo existe en la landing del evento, una vez y arriba; el servidor lo rechaza en la de una convocatoria y no admite dos. Se guarda, se publica y se descarta con el mismo flujo de la landing. La página de cada convocatoria lo lee de la landing del evento **publicada** (`header`); sin él, la barra lleva el nombre de la organización. El menú de la barra no se guarda: se arma con las secciones que tiene la landing de esa convocatoria (fechas, ejes, requisitos, preguntas), en su orden.
- DA-10: **encabezado y pie fijos del sitio** (2026-11-30, a pedido de Gabriel: «que se vea en general y no que se agregue desde la biblioteca»). `site_header` y el nuevo `site_footer` siguen siendo bloques de la landing del evento (mismo guardado, borrador, publicación, descarte y versión), pero son **fijos**: la landing del evento siempre los tiene (si nadie los editó, el editor y el sitio público los completan con valores por defecto: el nombre de la organización), van el encabezado **primero** y el pie **último**, una vez cada uno, y no están en la biblioteca ni se mueven, duplican ni quitan (el servidor los reordena al guardar; la landing de una convocatoria los rechaza). No hay migración: los bloques guardados siguen valiendo y un `site_header` anterior se conserva con sus campos nuevos en su valor por defecto.
  - Encabezado: nombre y subtítulo por idioma, enlace del nombre (https), logotipo del evento (mostrar u ocultar), estilo (`brand` o `light`, sobre tokens), hasta 6 enlaces del menú (texto por idioma + https o ancla de la página), un botón destacado opcional y las convocatorias del menú (todas las publicadas por defecto, o las elegidas —hasta 20— en el orden elegido).
  - Pie: título, texto, hasta 8 enlaces, un botón opcional y los derechos (vacío: «© año Título»). Las «redes sociales» son enlaces del pie.
  - Menú: en la landing del evento lista los enlaces fijos y las convocatorias elegidas; en la página de cada convocatoria suma, después de los enlaces fijos, las secciones de esa landing (fechas, ejes, requisitos, preguntas). El botón de la barra de una convocatoria sigue siendo el de enviar propuesta.
  - Los enlaces admiten solo `https` o un ancla de la misma página (`#fechas`): nunca `http`, `javascript:` ni `data:`.
  - En el editor de una convocatoria el lienzo muestra el encabezado y el pie reales, de solo lectura, con un aviso y un enlace al editor del evento.
- DA-7: sin permiso nuevo: se reutiliza `events.manage` (`viewLanding`, `updateLanding`, `publishLanding`).

## 4. Contrato

- **Ruta del panel:** `/admin/{organización}/events/{evento}/calls/{convocatoria}/landing` (página `EditCallLanding`, que extiende `EditEventLanding`). Convocatoria de otro evento o identificador inválido: 404; sin `events.manage`: 403.
- **Base de datos:** migración `add_call_id_to_event_landings_table` (columna nula, no cambia datos).
- **Props del editor:** `kind` (`event` | `call`), `template` (bloques de la plantilla o `null`) y `preview.call` (la convocatoria como la ve el público, logotipo, sus datos reales `data`, sus rutas `slugs` y las portadas de las otras convocatorias).
- **Prop de la página pública:** `callLanding: { blocks } | null` en `Calls/Show` (junto con `landing` y `slugs`, que completan lo vacío).
- **Encabezado y pie (DA-10):** `Calls/Show` recibe `header` y `footer` (siempre presentes: los publicados o los de por defecto); el editor del evento recibe además `preview.menuCalls` (convocatorias publicadas para elegir las del menú) y `preview.logoUrl`; el de una convocatoria recibe `preview.call.header`, `preview.call.footer` y `eventEditorUrl`.
- **Bloques:** ver `LandingBlockRules::schema` y `CallBlocksResolver`; forma pública en `resources/js/types/landing.ts`.

## 5. Permisos, aislamiento y datos personales

- Mismos permisos que el editor del evento. El filtro de organización acota la convocatoria y la landing; la convocatoria debe ser del evento de la ruta.
- Ningún bloque guarda datos personales. La página pública no recibe identificadores internos.

## 6. Estrategia por fases

| Fase | Qué se hace | Esfuerzo |
|---|---|---|
| F0 | Migración, modelo, acción de creación, bloques y reglas, resolvedor, editor de convocatoria, página pública y pruebas de Pest | L |
| F1 | Frontend: tipos, renderizador con la convocatoria, formularios de ajustes, biblioteca y plantilla, página pública y pruebas de Vitest | L |
| F2 | Cierre: verificación en navegador a ~375 y ~1280 px, suite completa y registro en §9 | S |

## 7. Criterios de aceptación

Cada uno tiene al menos una prueba cuyo nombre lo cita (`CA-033-n: ...`) o declara su comprobación manual con una línea `Manual:` debajo.

### H-033-1 · Cada convocatoria tiene su landing y su editor

- **CA-033-1:** *Dado* una convocatoria, *cuando* se abre su editor por primera vez, *entonces* se crea su propia landing, en borrador y con la plantilla de convocatoria; la landing del evento no se toca y abrirlo otra vez no crea otra.
- **CA-033-2:** *Dado* el editor de una convocatoria, *cuando* se monta, *entonces* recibe sus bloques, la plantilla, los datos vivos de la convocatoria y el enlace a su página pública.
- **CA-033-3:** *Dado* el editor del evento, *cuando* se monta, *entonces* conserva su forma de siempre: sin plantilla ni datos de convocatoria.
- **CA-033-4:** *Dado* el editor de una convocatoria, *cuando* se guarda y se publica, *entonces* cambia solo su landing y su página pública la usa.
- **CA-033-5:** *Dado* la landing del evento, *cuando* se intenta guardar un bloque de convocatoria, *entonces* se rechaza con un error en el tipo.
- **CA-033-6:** *Dado* un bloque de convocatoria con textos inválidos (una sede sin su detalle, un icono que no existe), *cuando* se guarda, *entonces* vuelve con errores por campo y no se guarda nada.
- **CA-033-7:** *Dado* una convocatoria de otro evento, un identificador que no es una convocatoria o un visitante sin sesión, *cuando* se abre el editor, *entonces* responde 404 (o redirige al acceso).
- **CA-033-8:** *Dado* un miembro sin `events.manage`, *cuando* abre el editor de una convocatoria, *entonces* se le niega.
- **CA-033-9:** *Dado* crear la landing de una convocatoria, *cuando* se repite, *entonces* devuelve la misma; y quien no tiene `events.manage` no puede crearla.

### H-033-2 · La página pública usa la landing de la convocatoria

- **CA-033-10:** *Dado* una convocatoria con landing publicada, *cuando* un visitante abre su página, *entonces* recibe sus bloques ya resueltos, con los datos vivos de la convocatoria; antes de publicar recibe la landing automática de siempre.
- **CA-033-11:** *Dado* una landing de convocatoria en borrador, *cuando* se abre la página pública, *entonces* no cambia nada, y la página del evento solo mira la landing del evento.
- **CA-033-12:** *Dado* la imagen de la portada de una landing de convocatoria, *cuando* se pide al público, *entonces* se sirve solo con la landing publicada y la convocatoria que no es un borrador.

### H-033-3 · La plantilla es opcional y editable

- **CA-033-13:** *Dado* el editor de una convocatoria, *cuando* el organizador aplica la plantilla y confirma, *entonces* los bloques se reemplazan por los de la plantilla como cambio sin guardar; si cancela, no cambia nada.
- **CA-033-14:** *Dado* la biblioteca de bloques, *cuando* es la del evento, *entonces* no ofrece las secciones de convocatoria ni la plantilla; la de una convocatoria las ofrece primero.
- **CA-033-15:** *Dado* las secciones de convocatoria, *cuando* se dibujan con su convocatoria, *entonces* muestran sus fechas, estado, ejes y formulario reales, usan el logotipo del evento si no hay portada y bloquean el botón si la convocatoria no recibe propuestas.
- **CA-033-17:** *Dado* una convocatoria con o sin textos propios, *cuando* sus secciones están vacías, *entonces* el editor y la página pública muestran lo mismo que la página automática (título, texto, aviso, portada, fechas, ejes, requisitos con lo que pide el formulario, pasos, preguntas y anuncios); lo que el organizador escribe lo reemplaza solo en esa sección.
- **CA-033-18:** *Dado* la página pública o el lienzo del editor de una convocatoria, *cuando* se dibuja la barra de arriba, *entonces* lleva el nombre, subtítulo y enlace del encabezado de la landing del evento (o el nombre de la organización si no hay), y su menú tiene un enlace por cada sección que esa landing tiene, en su orden.
- **CA-033-19:** *Dado* la landing del evento, *cuando* nadie editó el encabezado y el pie, *entonces* siempre existen con valores por defecto (el nombre de la organización): la página de cada convocatoria los recibe, y al editar y publicar el encabezado la página recibe el publicado; mientras sea borrador usa el de por defecto. Ninguna biblioteca ofrece el encabezado ni el pie y se dibujan siempre arriba y abajo.
- **CA-033-20:** *Dado* el encabezado o el pie, *cuando* se intenta guardar en la landing de una convocatoria, dos del mismo en la del evento, o un encabezado sin nombre, *entonces* se rechaza y no se guarda nada.
- **CA-033-21:** *Dado* el editor del evento, *cuando* se abre, *entonces* recibe el encabezado primero y el pie último (los de por defecto si no están guardados), son seleccionables en el lienzo pero no se mueven, duplican ni quitan (ni con el teclado), un bloque nuevo cae entre ambos y el servidor deja siempre el encabezado arriba y el pie abajo.
- **CA-033-22:** *Dado* los enlaces y el botón del encabezado y del pie, *cuando* se guardan, *entonces* solo se aceptan `https` o un ancla de la página; `javascript:`, `http`, `data:`, direcciones sin esquema o vacías, un botón sin texto, más enlaces del máximo o una convocatoria con un identificador inválido se rechazan con su error por campo.
- **CA-033-23:** *Dado* el menú del encabezado, *cuando* se publica, *entonces* lista todas las convocatorias publicadas (por defecto) o solo las elegidas que existen, en el orden elegido; los enlaces fijos viajan aparte y la barra de cada convocatoria los muestra antes de las secciones de esa convocatoria.
- **CA-033-24:** *Dado* el pie, *cuando* se publica, *entonces* la página del evento y las de sus convocatorias lo dibujan con título, texto, enlaces, botón y derechos («© año Título» si están vacíos).
- **CA-033-25:** *Dado* la biblioteca de bloques del editor, *cuando* se abre en el panel lateral, *entonces* cada tipo es una tarjeta rectangular de radio moderado con su título y su descripción legibles, en una o dos columnas según el ancho, con foco y resaltado visibles.
  Manual: abrir la pestaña «Biblioteca» a 375 y 1280 px y comprobar que las tarjetas no se deforman ni desbordan.
- **CA-033-16:** *Dado* la página pública y el editor de una convocatoria, *cuando* se abren en un teléfono (~375 px) y en un escritorio (~1280 px), *entonces* se ven completos y sin desbordes, con la consola sin errores.
  Manual: verificar en navegador a 375 y 1280 px con la consola abierta y registrar el resultado en §9.

## 8. Riesgos

| Riesgo | Mitigación |
|---|---|
| Confundir la landing del evento con la de una convocatoria | `call_id` nulo identifica la del evento en todas las consultas (`currentPublished`, `Event::landing`, creación y editor); CA-033-1 |
| Una imagen de una convocatoria en borrador se vea en público | DA-6, CA-033-12 |
| Bloques de convocatoria en la landing del evento | DA-2, CA-033-5 |
| Datos de la convocatoria desactualizados en la landing | DA-3: se leen al mostrar |
| Migración en Railway | Es aditiva (columna nula e índices); la corre una persona con `php artisan migrate --force` |

## 9. Registro de avance

> Se actualiza al cerrar cada fase, en un commit `docs(plans)`.

| Fase | Commit | Fecha | Notas (salida real de las validaciones) |
|---|---|---|---|
| F0 | pendiente | 2026-11-26 | Construida; ver el resultado de las pruebas al cerrar la fase. |
| F1 | pendiente | 2026-11-26 | Construida; ver el resultado de las pruebas al cerrar la fase. |
| F3 | pendiente | 2026-11-30 | Encabezado y pie fijos del sitio (DA-10, CA-033-19 a 25) y biblioteca de bloques en tarjetas; ver el resultado de las pruebas al cerrar la fase. |
