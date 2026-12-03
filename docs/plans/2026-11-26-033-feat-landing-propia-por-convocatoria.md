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

- DA-11: **bloque de categoría de propuesta** (2026-12-03, a pedido de Gabriel: «agregar sección de categorías en los bloques del editor; se pueda poner el id de qué categoría es, personalizarla y que de ahí se extraigan los datos»). «Categoría» es el tipo de propuesta del evento (`SubmissionType`: sesión, panel, póster…; cada convocatoria tiene uno). Nuevo bloque `category`, ofrecido por la biblioteca de la landing del **evento y de las convocatorias** (decidido por Gabriel). Guarda solo `submissionTypeId` (uuid) y lo que se personaliza: título propio por idioma (vacío = el nombre de la categoría), texto con formato (≤ 2 000 caracteres), tono, alineación y dos interruptores (`showCalls`: estado y fechas de cada convocatoria; `showButton`: botón de enviar propuesta). El **nombre y las convocatorias publicadas** de esa categoría se leen de ella al mostrar la página (DA-3: no se copian). El servidor valida que el id sea de **ese evento** y de la organización en contexto (otro evento u otra organización, un id inexistente o que no es uuid se rechazan con error en `submissionTypeId`) y limita a 12 bloques `category` por landing. Una categoría **archivada** no se ofrece en el selector de un bloque nuevo, pero un bloque que ya la usa sigue mostrándose. Si la categoría deja de existir, la página pública **omite** el bloque sin romperse y el lienzo del editor muestra un aviso («La categoría ya no existe») hasta que se elija otra. No hay migración.
- DA-12: **«Columnas / Contenedor» con huecos** (2026-12-03, a pedido de Gabriel, con la referencia del «Contenedor» y la «Grid» de Elementor). El bloque `columns` (el tipo se conserva por compatibilidad; en la biblioteca y los ajustes se llama «Columnas / Contenedor») deja de guardar un texto o una imagen por columna: tiene de **1 a 4 columnas (dos por defecto)**, cada una un **hueco vacío** con «Agregar bloque aquí» (área punteada, accesible por teclado) que abre la biblioteca en modo «agregar a esta columna» y ofrece solo lo que cabe. En cada columna se apilan hasta **6 bloques**, con las mismas acciones que los de nivel superior (subir, bajar, duplicar, quitar, seleccionar para editarlos en Ajustes). **Lista blanca única** (`LandingBlockType::isNestable()`, copiada en `NESTABLE_BLOCK_TYPES` del editor y vigilada por una prueba): `rich_text`, `event_info`, `calls`, `tracks`, `category`, `faq`, `image_gallery`, `spacer` y, solo en la landing de una convocatoria, `call_dates`, `call_axes`, `call_requirements`, `call_steps`, `call_promos`. **No** caben la portada (`hero`, `call_hero`), el encabezado, el pie ni otro `columns` (profundidad máxima 1). Los bloques de dentro **cuentan contra los 30 de la landing** (y los de categoría contra los 12) y se validan con las mismas reglas que los de nivel superior, con la misma regla de ids (el servidor conserva el id de un bloque anidado solo si ya estaba en el borrador). Ajustes: número de columnas, relación de anchos (solo con dos: 50/50, 33/67, 67/33; con 3 o 4 son iguales y con 4 bajan a dos por fila hasta `lg`), alineación vertical y espacio entre columnas. En móvil las columnas se apilan; en la página pública una columna sin bloques no deja marcas ni espacio (se oculta en móvil y en escritorio solo conserva su ancho; sin bloques en ninguna no se dibuja nada). **Bajar el número de columnas nunca borra contenido:** los bloques de las columnas que sobran pasan, en su orden, al final de la última que se conserva y el panel lo avisa; si así esa columna superaría los 6 bloques, el cambio se **rechaza** con un aviso y hay que quitar bloques antes (decidido por ser lo más seguro: no hay confirmación que pueda perder datos por descuido). **Compatibilidad:** una landing guardada con el contenido simple de antes se lee como sus bloques equivalentes (un texto, `rich_text` ancho; una imagen, una galería de una imagen), sin migración. En las secciones `call_*` anidadas, el menú de la barra de la convocatoria (`navForBlocks`) solo mira los bloques de nivel superior.

## 4. Contrato

- **Ruta del panel:** `/admin/{organización}/events/{evento}/calls/{convocatoria}/landing` (página `EditCallLanding`, que extiende `EditEventLanding`). Convocatoria de otro evento o identificador inválido: 404; sin `events.manage`: 403.
- **Base de datos:** migración `add_call_id_to_event_landings_table` (columna nula, no cambia datos).
- **Props del editor:** `kind` (`event` | `call`), `template` (bloques de la plantilla o `null`) y `preview.call` (la convocatoria como la ve el público, logotipo, sus datos reales `data`, sus rutas `slugs` y las portadas de las otras convocatorias).
- **Prop de la página pública:** `callLanding: { blocks } | null` en `Calls/Show` (junto con `landing` y `slugs`, que completan lo vacío).
- **Encabezado y pie (DA-10):** `Calls/Show` recibe `header` y `footer` (siempre presentes: los publicados o los de por defecto); el editor del evento recibe además `preview.menuCalls` (convocatorias publicadas para elegir las del menú) y `preview.logoUrl`; el de una convocatoria recibe `preview.call.header`, `preview.call.footer` y `eventEditorUrl`.
- **Categoría de propuesta (DA-11):** el bloque público `category` lleva `name`, `title`, `bodyHtml`, `tone`, `align`, `showCalls`, `showButton` y `calls` (las convocatorias publicadas de esa categoría, con la forma de `calls`; vacías si ambos interruptores están apagados); nunca lleva el id. El editor recibe `preview.categories: [{id, name, archived, calls}]` (todas las categorías del evento) para elegir y para que el lienzo dibuje el bloque con los mismos datos que el público.
- **Columnas / Contenedor (DA-12):** el bloque `columns` guarda `ratio` (`50-50`, `33-67`, `67-33`; solo cuenta con dos columnas), `valign` (`start`, `center`), `gap` (`sm`, `md`, `lg`) y `columns: [{blocks: [...]}, ...]` (de 1 a 4), donde cada elemento de `blocks` es un bloque normal `{id, type, ...campos}`. La página pública lo recibe con cada bloque ya resuelto como uno de nivel superior (`columns: [{blocks: PublicLandingBlock[]}]`); el editor, con una clave de cliente (`id`) por columna. El formato anterior (`{kind: 'text', html}` o `{kind: 'image', image, alt}` por columna) se **normaliza al leer** y al validar lo que llega: un texto pasa a `rich_text` y una imagen a una galería de una imagen; sin migración de base.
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
- **CA-033-26:** *Dado* un bloque de categoría, *cuando* se guarda, *entonces* conserva el id de la categoría (en minúsculas), su título, su texto (saneado) y sus ajustes de aspecto, con valores por defecto (`light`, `start`, mostrar estado y fechas, mostrar botón); el id es obligatorio y debe ser un uuid, y el bloque no admite copias de los datos de la categoría ni valores fuera de lista.
- **CA-033-27:** *Dado* un bloque de categoría, *cuando* su id no existe, es de otro evento de la misma organización o es de otra organización, *entonces* se rechaza con error en `blocks.N.submissionTypeId` y no se guarda nada; una landing admite como máximo 12 bloques de categoría.
- **CA-033-28:** *Dado* la landing publicada del evento con un bloque de categoría, *cuando* se muestra la página, *entonces* el bloque lleva el nombre de la categoría (en el idioma pedido, con respaldo al base), su título y texto propios y solo las convocatorias **publicadas** de esa categoría (nunca borradores ni las de otra categoría), con estado, fechas y botón de enviar según los interruptores; si cambia el nombre de la categoría, la página lo muestra sin tocar la landing.
- **CA-033-29:** *Dado* un bloque cuya categoría ya no existe (borrada) o apunta a una de otra organización o evento, *cuando* se muestra la página pública, *entonces* el bloque se omite y el resto de la página se ve igual, sin exponer nada de la categoría ajena; en el lienzo del editor se ve un aviso («Elige una categoría» o «La categoría ya no existe»).
- **CA-033-30:** *Dado* una categoría archivada que un bloque ya usa, *cuando* se muestra la página, *entonces* el bloque sigue mostrándola, tanto en la landing del evento como en la de una convocatoria; el selector del editor no la ofrece para bloques nuevos pero la conserva en el que ya la usa.
- **CA-033-31:** *Dado* el editor de la landing del evento, *cuando* se abre, *entonces* recibe las categorías del evento (las archivadas marcadas) con sus convocatorias publicadas, y guardar un bloque de categoría válido lo conserva en el borrador mientras un id ajeno vuelve como error de campo.
- **CA-033-32:** *Dado* la biblioteca del editor del evento y la de una convocatoria, *cuando* se abren, *entonces* ofrecen la tarjeta «Categoría de propuesta»; al añadirla parte de la primera categoría activa del evento y, con 12 bloques de categoría, la tarjeta queda deshabilitada y lo dice.
  Manual: añadir un bloque de categoría en el editor del evento y en el de una convocatoria, cambiar la categoría, el título, el texto, el tono y los interruptores, y comprobar a 375 y 1280 px que el lienzo y la página pública se ven igual.
- **CA-033-33:** *Dado* el contenedor «Columnas», *cuando* se agrega, *entonces* nace con dos columnas vacías, cada una con su hueco «Agregar bloque aquí» alcanzable con el teclado; el hueco abre la biblioteca para esa columna, ofrece solo los tipos de la lista blanca única (sin portada, encabezado, pie ni otro contenedor; las secciones de convocatoria solo en el editor de una convocatoria) y elegir uno lo agrega al final de esa columna, lo selecciona y lo anuncia.
- **CA-033-34:** *Dado* un bloque `columns`, *cuando* se guarda, *entonces* conserva `ratio`, `valign` y `gap` (con sus valores por defecto si faltan, y rechazando los que no ofrece) y cada bloque anidado queda como un bloque normal con su id fijado por el servidor.
- **CA-033-35:** *Dado* un bloque dentro de una columna, *cuando* se selecciona, sube, baja, duplica o quita, *entonces* se comporta como uno de nivel superior pero dentro de su columna (los extremos deshabilitados, la copia debajo del original con ids nuevos, quitar con confirmación y sin tocar los demás), sus ajustes se editan en el mismo panel y los errores del servidor salen en sus propios campos (`blocks.1.columns.0.blocks.0.html.es`); un bloque conserva su identidad entre guardados.
- **CA-033-36:** *Dado* una columna, *cuando* llega un bloque que no cabe (portada, encabezado, pie, otro contenedor, un tipo desconocido o una sección de convocatoria fuera de su landing), más de 6 bloques, una columna con claves ajenas o un número de columnas fuera de 1 a 4, *entonces* el servidor lo rechaza con un error en la ruta del campo.
- **CA-033-37:** *Dado* bloques dentro de las columnas, *cuando* se cuentan los límites de la landing, *entonces* cuentan contra los 30 bloques y los 12 de categoría (y una categoría anidada debe ser de ESE evento); la columna llena (6) deshabilita su hueco y lo dice.
- **CA-033-38:** *Dado* una landing guardada con las columnas de antes (texto o imagen), *cuando* se lee en el editor, en la página pública o al contar sus imágenes, o se vuelve a guardar desde una pestaña vieja, *entonces* se trata como sus bloques equivalentes (texto → `rich_text`, imagen → galería de una imagen) sin perder datos y sin migración.
- **CA-033-39:** *Dado* un contenedor publicado, *cuando* se muestra la página, *entonces* cada bloque anidado sale ya resuelto como uno de nivel superior (los datos vivos —categoría, convocatorias, ejes— se leen al mostrar, y las secciones de convocatoria se resuelven con la convocatoria dueña); un bloque que no se puede mostrar (categoría borrada, de otra organización, o sección de convocatoria sin convocatoria) se omite sin romper la página, sin marcas en las columnas vacías y apilado en móvil.
- **CA-033-40:** *Dado* el editor, *cuando* se guarda un borrador con bloques en las columnas, *entonces* el borrador los conserva y, al reabrir, cada columna trae sus bloques con su id definitivo y su clave de cliente; la selección sigue al lugar del bloque tras guardar.
- **CA-033-41:** *Dado* los ajustes del contenedor, *cuando* se elige el número de columnas (1 a 4), *entonces* las nuevas nacen vacías, los anchos solo se ofrecen con dos columnas, y al bajar el número los bloques de las columnas que sobran pasan al final de la última con un aviso (sin borrar nada) o, si no caben (más de 6), el cambio se rechaza con un aviso.
  Manual: añadir un contenedor, cambiar a 1, 3 y 4 columnas, llenar los huecos con texto, preguntas frecuentes y una categoría, y comprobar a 375 y 1280 px que el lienzo y la página pública se ven igual y que se apilan en móvil.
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
| F5 | pendiente | 2026-12-03 | «Columnas / Contenedor» con huecos (DA-12, CA-033-33 a 41): 1 a 4 columnas, cada una con su lista de bloques (lista blanca única, máximo 6 por columna, cuentan contra los 30 de la landing), formato anterior normalizado al leer y sin migración. Validaciones reales (2026-12-03, una suite a la vez en `testing_c`): Pint limpio, Larastan completo sin errores, Pest Landings 153, Public 145, Calls 217, Privacy 221, LangParity 51, Arch 42 en verde; `check:criteria` 0 errores; `tsc` y ESLint sin errores, Vitest 485 en 57 archivos. NO ejecutado: suite completa de Pest ni cobertura global (≥ 94 %), y la comprobación en navegador a 375 y 1280 px (CA-033-41 «Manual»). |
| F4 | pendiente | 2026-12-03 | Bloque de categoría de propuesta (DA-11, CA-033-26 a 32): bloque `category` en la biblioteca del evento y de las convocatorias, selector por id, datos leídos de la categoría al mostrar; sin migración. Ver el resultado de las pruebas al cerrar la fase. |
| F3 | pendiente | 2026-11-30 | Encabezado y pie fijos del sitio (DA-10, CA-033-19 a 25) y biblioteca de bloques en tarjetas; ver el resultado de las pruebas al cerrar la fase. |
