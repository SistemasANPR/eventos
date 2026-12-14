# feat: Constructor visual de landings (estilo Elementor)

- **Fecha:** 2026-12-07
- **Estado:** Terminado en código (F0 a F5); la verificación manual en navegador a 375 y 1280 px queda pendiente (ver las líneas `Manual:` de §7). Propuesta de datos de F5 aprobada por Gabriel el 2026-12-10 (`docs/database-design.md` §8.7)
- **Esfuerzo:** L
- **Deuda relacionada:** ninguna. Amplía los planes 022 y 033 y absorbe la petición del bloque «Editor de texto» (trabajo parcial `html_text` sin confirmar, ver §2).

> Gabriel aprobó el 2026-12-07 las decisiones DA-1 a DA-3 (alcance) y, el mismo día, aceptó todas las recomendaciones de DA-4 a DA-11 (arrastre nativo con teclado, textarea propio para código, SVG propios, excepción acotada del panel oscuro, HTML saneado por widget, esquema v2 en el mismo jsonb, límites 200 nodos / profundidad 4 / 512 KB, video YouTube y Vimeo sin cookies). Todas quedan cerradas.

## 1. Objetivo y alcance

El editor de landings (plan 022/033) es una lista de bloques con un panel de ajustes. Quien arma landings necesita un constructor visual: panel de widgets con iconos y búsqueda, contenedores anidados (flexbox y cuadrícula) con huecos para soltar widgets, pestañas Disposición / Estilo / Avanzado, vista previa en vivo por dispositivo, capas, deshacer y rehacer, plantillas guardadas y un widget de HTML con CSS propio y de Google Maps. Lo publicado debe verse idéntico a la vista previa.

**Dentro:**
- Panel izquierdo de widgets (tarjetas con icono, dos columnas, búsqueda, pestañas Elementos / Globales, categorías Disposición, Básico, Contenido, Multimedia, Avanzado y widgets propios de ANPR).
- Contenedores flex y grid anidados, selector de estructura (1 columna, 2 iguales, 30/70, 70/30, 3, 4, vacío flex, grid), agregar contenedor debajo del último, entre secciones y dentro de otro.
- Pestañas Disposición / Estilo / Avanzado en todo widget y contenedor; ajustes por dispositivo (escritorio, tableta, móvil) y ocultar por dispositivo.
- Arrastrar y soltar desde el panel y entre contenedores, con alternativa de teclado.
- Capas (navegador), deshacer/rehacer, copiar/pegar estilos, menú contextual, duplicar, historial, plantillas guardadas.
- Widget HTML y editor «Código» (HTML y CSS con numeración de línea y resaltado), CSS propio por widget, contenedor y landing, siempre saneado en el servidor.
- Widget Google Maps (Maps Embed API).
- Conservar landings, datos, permisos y funciones existentes (bloques, encabezado y pie fijos, columnas, patrocinadores, temas, categorías).

**Fuera:**
- JavaScript propio (DA-2: se descarta; ni widget ni campo).
- Un editor de landings para portales con sesión (Filament).
- Cambios de pagos, formularios o permisos fuera de la landing.
- Animaciones de entrada, efectos de scroll y plantillas prediseñadas de la comunidad.
- Mapas con otro proveedor.

## 2. Punto de partida

Medido el 2026-12-07:

- `event_landings` guarda `draft_blocks` y `published_blocks` (jsonb, listas planas con hijos solo en tipos anidables), `version` para concurrencia optimista, `call_id` nulo y `published_at`.
- El editor persiste por Livewire (`saveDraft(array $blocks, int $version)`, publicar, descartar, `uploadImage`); no hay rutas JSON. Autoriza con `events.manage`.
- `LandingBlockType` y `isNestable()` en PHP se reflejan en `NESTABLE_BLOCK_TYPES` en TypeScript. Validan `LandingBlockRules` y `LandingBlocks` (máximo 30 bloques, los anidados cuentan; borrador de 128 KB, plan 022).
- `ResolveLandingBlocks` resuelve datos vivos; `LandingRenderer` lo usa tanto el lienzo como el sitio público. El cambio de dispositivo usa `ViewportFrame` con un `iframe` de ancho fijo (`FRAME_WIDTH`), de modo que las consultas de medios del CSS responden de verdad.
- Restricciones vigentes: plan 022 DA-2 (sin arrastre con ratón), DA-15 (variantes sobre tokens, sin CSS libre), `design.md` §4 (modo claro único, sin `dark:`), AGENTS.md acción 4 (sin dependencias nuevas sin permiso; no hay librería de arrastre, editor de código ni iconos en `package.json`), `resources/js/CLAUDE.md` §7 (HTML de usuario solo saneado en servidor), `docs/seguridad.md` §7 (CSP; `frame-src` para el mapa).
- Trabajo parcial sin confirmar (sin commit, sin verificar): bloque `html_text` con `LandingHtmlSanitizer`, `RichHtml`, `HtmlTextEditor`, `HtmlTextBlockForm`, `SettingsTabs`, `html-allowlist.ts` y `HtmlTextBlockTest`. Sus comentarios citan «plan 033, DA-14», que no existe. Se reconcilia en F0 y se reutiliza como widget «Editor de texto» en F4.

## 3. Decisiones

Cerradas por Gabriel el 2026-12-07:

### DA-1 · Entrega por fases — **cerrada**
Se entrega en fases F0 a F5; cada una deja el repo en verde y termina en su commit.

### DA-2 · JavaScript propio — **cerrada: no**
HTML y CSS sí; JavaScript no. Evita ejecutar código de usuario en el sitio público y mantiene la CSP.

### DA-3 · Mapa — **cerrada: Maps Embed API con clave propia**
Clave en variable de entorno `GOOGLE_MAPS_EMBED_KEY`, leída por `config/services.php`, con valor ficticio en `.env.example`. Sin clave, el widget degrada a un enlace «Ver en Google Maps». Pasos para el humano: crear proyecto en Google Cloud (puede exigir facturación; verificar precios), habilitar **Maps Embed API**, crear clave, restringirla por referente HTTP (dominios del sitio) y por API, y guardarla en Railway. Nunca en el repositorio ni en `VITE_*`.

Abiertas (cada una con recomendación):

### DA-4 · Arrastrar y soltar — se recomienda **API nativa de HTML5 más alternativa de teclado**
Revierte la DA-2 del plan 022 («sin arrastre con ratón»). Opciones: (a) nativa, sin dependencias, accesible con botones mover arriba/abajo/dentro; (b) `@dnd-kit` (acción 4: exige permiso). Recomendada (a); (b) solo si (a) resulta inestable en táctil.

### DA-5 · Editor de código — se recomienda **`textarea` con numeración y resaltado propios**
CodeMirror requiere dependencia nueva (acción 4). Para HTML y CSS acotados, un `textarea` superpuesto basta; se reevalúa si se pide autocompletado.

### DA-6 · Iconos de widgets — se recomienda **SVG propios en un solo módulo**
`lucide-react` no está autorizado. Un módulo `widget-icons.tsx` con SVG en línea.

### DA-7 · Panel oscuro frente a `design.md` §4 — se recomienda **excepción acotada**
El panel del constructor usa tokens `--editor-*` limitados al contenedor del editor; el sitio público y el resto del panel siguen en modo claro. Requiere aprobación porque `design.md` prevalece en lo visual.

### DA-8 · Alcance del HTML — se recomienda **widget HTML y CSS por elemento y por landing, saneado**
Allowlist de etiquetas y atributos (sin `script`, `iframe`, `style` embebido ni manejadores `on*`; enlaces `http(s)`/`mailto`/`tel`). El CSS propio se filtra: sin `@import`, `url()` externos, `expression`, `behavior`; se aísla con un prefijo por widget (`.lw-<id>`). Pregunta abierta: ¿editar la landing completa como HTML? Se recomienda no.

### DA-9 · Modelo de datos — se recomienda **mismo jsonb, esquema v2 con `schema_version`**
Sin migración destructiva: los bloques actuales se leen tal cual y se normalizan al abrir (un bloque sin `responsive` equivale a «igual en los tres dispositivos»). Plantillas e historial sí requieren tablas (ver §4).

### DA-10 · Límites — se recomienda **200 nodos, profundidad 4, 512 KB por landing**
Sube los 30 bloques y los 128 KB del plan 022; el límite de Livewire para el borrador se ajusta con él.

### DA-11 · Video y medios incrustados — se recomienda **YouTube y Vimeo con dominio sin cookies**
Solo por URL permitida; exige `frame-src` en la CSP. Se decide en F5.

### DA-12 · Simplificación del editor: Sección → Columnas → Widgets — **cerrada** (Gabriel, 2026-12-08)
El editor era demasiado técnico: contenedores dentro de contenedores con el mismo nombre, bordes punteados por todos lados, barras azules de ancho completo y varias zonas de inserción juntas. Decisión: **el editor ya no anida contenedores** (`EDITOR_NESTS_CONTAINERS = false` en `landing-blocks.ts`). Una sección es un contenedor de 1 a 3 columnas y dentro de cada columna solo van widgets. Lo que ya está guardado con contenedores dentro de contenedores **se sigue leyendo, mostrando y guardando sin pérdida**; la profundidad máxima de 4 del servidor (DA-10) queda **solo como tope de lectura**, no como algo que el editor ofrezca, y el esquema v2 no cambia. Los contenedores anidados antiguos se ven en el lienzo sin etiquetas ni capas extra, y en el navegador de estructura sus widgets salen directo bajo la columna. Lo demás de F1 se conserva (límites de nodos y bytes, estructuras, capas, hueco que recibe un widget arrastrado). El `name` de una sección (campo nuevo y opcional del contenedor, texto por idioma de hasta 60 caracteres) solo vive en el editor: no llega a la página pública. Los widgets se nombran solos por su tipo y su contenido (un botón, por su texto); renombrarlos queda fuera. Los colores del editor se afinan sobre los tokens existentes: el azul institucional es el `--color-primary` oficial (`#012787`, no `#002080`); el panel oscuro pasa a `#273244`, el lienzo a `#f5f7fa` y los bordes suaves a `#d7dee8` (tokens `--color-editor-*`), solo en el editor y nunca en las landings publicadas.

## 4. Contrato

- **Sin rutas JSON nuevas.** Persistencia por los métodos Livewire existentes; se añaden `saveTemplate`, `applyTemplate`, `deleteTemplate`, `restoreVersion`. Ninguno entra en `docs/api/endpoints.md`.
- **Form Requests / reglas:** `LandingBlockRules` pasa a validar el esquema v2 (nodos con `type`, `id`, `settings`, `style`, `responsive`, `hidden_on`, `children`). Cada campo de estilo es de un enum cerrado o un valor acotado (longitud con unidad, color hexadecimal, entero). `LandingHtmlSanitizer` sanea HTML y CSS en el servidor y es la única fuente de verdad.
- **Tipos TS:** `types/landing.ts` incorpora `LandingNode`, `ResponsiveStyle`, `Device`.
- **Datos (propuesta `docs/database-design.md` §6, a presentar en F1/F5):**
  - `landing_templates`: `id`, `organization_id`, `name`, `blocks` jsonb, `created_by`, marcas de tiempo. Usa `BelongsToOrganization` y RLS.
  - `landing_versions`: `id`, `organization_id`, `event_landing_id`, `blocks` jsonb, `reason` (autosave, publicación, restauración), `created_by`, `created_at`. Se conservan las últimas 30 por landing.
  - Ambas se agregan a la Purge del plan 037 y al inventario de datos personales (guardián CA-014-26).
- **Configuración:** `services.google_maps.embed_key`; `GOOGLE_MAPS_EMBED_KEY` en `.env.example` con valor ficticio.

## 5. Permisos, aislamiento y datos personales

| Pregunta | Respuesta |
|---|---|
| Roles y acciones | Editar, publicar, guardar plantillas y restaurar versiones: `events.manage` (igual que hoy). Ver la vista previa: quien edita. |
| Policies y pruebas | `EventPolicy::updateLanding` cubre todo; plantillas y versiones se autorizan por la misma habilidad. Prueba por rol: permitido y denegado. |
| Modelos nuevos con datos de organización | `LandingTemplate` y `LandingVersion` con `BelongsToOrganization`, RLS y prueba en `Feature/Tenancy/`. |
| Cruce de eventos / `event_assignments` | Una plantilla es de la organización, no del evento; aplicarla copia bloques sin datos vivos. Un editor asignado solo a otro evento no puede editar esta landing. |
| Datos personales | Solo el HTML que el editor escribe. Los widgets de datos vivos (patrocinadores, ponentes) no copian nada a la landing. El borrado de organización purga plantillas y versiones. |
| Archivos | Imágenes por `uploadImage` existente (validación de tipo y tamaño actual). Sin subida de HTML ni fuentes. |
| Dinero, pagos, webhooks | No aplica. |
| Correos | No aplica. |
| Auditoría | Publicar, restaurar versión y guardar o borrar plantilla quedan en activitylog. |

## 6. Estrategia por fases

Cada fase deja el repo en verde y termina en su propio commit; no se mezcla con el trabajo parcial de `html_text`.

| Fase | Qué se hace | Esfuerzo |
|---|---|---|
| F0 | Reconciliar y verificar el trabajo parcial `html_text`; añadir la DA citada a un plan; esquema v2 de nodos con lectura compatible, `schema_version`, normalizador y límites (DA-9, DA-10). Sin cambio visible. | M |
| F1 | Contenedores reales flex y grid anidados, selector de estructura, huecos punteados, agregar debajo, entre secciones y dentro; capas (navegador). | L |
| F2 | Panel de widgets (tarjetas, iconos, búsqueda, categorías, Elementos / Globales) y pestañas Disposición / Estilo / Avanzado; tema oscuro acotado (DA-7). | L |
| F3 | Arrastrar y soltar con teclado (DA-4); deshacer/rehacer; copiar/pegar estilos; menú contextual; duplicar. | M |
| F3b | Simplificación del editor (DA-12): sección → columnas → widgets sin anidar contenedores, lienzo limpio, barra flotante de iconos, una sola zona de inserción, «+» entre secciones, biblioteca en 2 columnas, navegador de estructura con nombres, modo vista previa, colores del editor. Sin cambio en lo publicado. | M |
| F4 | Responsive por dispositivo y ocultar por dispositivo; widget HTML, editor «Código» y CSS propio saneado (DA-5, DA-8); widget Editor de texto. | L |
| F5 | Widget Google Maps (DA-3), video (DA-11), plantillas guardadas, historial de versiones, retoque final y verificación manual a 375 y 1280 px. | L |

## 7. Criterios de aceptación

Cada uno tiene prueba cuyo nombre lo cita, o línea `Manual:`.

- **CA-038-1:** *Dado* una landing existente con bloques actuales, *cuando* se abre en el constructor, *entonces* se ve y se publica igual que antes, sin migrar datos.
- **CA-038-19:** *Dado* un widget Editor de texto (`html_text`) con HTML, *cuando* se guarda, *entonces* el servidor lo sanea con una lista blanca y rechaza opciones fuera de sus enums (CA-038-19..23 en `HtmlTextBlockTest`: saneado, opciones, ancla única, anidado en columna y página pública).

- **CA-038-2:** *Dado* el panel de widgets, *cuando* se escribe en la búsqueda, *entonces* solo quedan los widgets cuyo nombre coincide; con cero resultados aparece un estado vacío.
  Manual: abrir el editor, buscar «mapa» y «zzz» a 375 y 1280 px.
- **CA-038-3:** *Dado* un contenedor vacío, *cuando* se elige una estructura (1, 2 iguales, 30/70, 70/30, 3, 4, flex vacío, grid), *entonces* se crea con ese número de columnas y huecos para agregar widgets.
- **CA-038-4:** *Dado* un contenedor, *cuando* se agrega otro dentro, *entonces* queda anidado hasta la profundidad máxima; pasada la profundidad se rechaza con mensaje claro.
- **CA-038-5:** *Dado* el último contenedor, *cuando* se pulsa «agregar contenedor», *entonces* se crea debajo; también entre dos secciones y dentro de otro.
- **CA-038-6:** *Dado* un widget o contenedor, *cuando* se cambia un ajuste en Disposición, Estilo o Avanzado, *entonces* el lienzo se actualiza en vivo y lo publicado coincide con la vista previa.
  Manual: comparar vista previa y sitio público a 375 y 1280 px.
- **CA-038-7:** *Dado* un widget del panel, *cuando* se arrastra a un hueco o se usa «mover» con teclado, *entonces* queda en ese lugar; el mismo resultado por ambos caminos.
- **CA-038-8:** *Dado* un cambio, *cuando* se pulsa deshacer y luego rehacer, *entonces* el estado vuelve y se reaplica exactamente.
- **CA-038-9:** *Dado* un ajuste hecho en «Tableta», *cuando* se ve en escritorio y móvil, *entonces* esos dispositivos no cambian; el widget oculto en un dispositivo no se pinta allí, ni en lo publicado.
- **CA-038-10:** *Dado* un widget HTML con `<script>`, un `onclick`, un `iframe` o `javascript:`, *cuando* se guarda y se publica, *entonces* el servidor lo elimina y lo publicado no ejecuta código.
- **CA-038-11:** *Dado* CSS propio con `@import`, `url()` externo o `expression`, *cuando* se guarda, *entonces* se descarta esa regla y el resto se conserva, con el estilo aislado al widget.
- **CA-038-12:** *Dado* que no hay `GOOGLE_MAPS_EMBED_KEY`, *cuando* se agrega el widget de mapa, *entonces* se muestra un enlace «Ver en Google Maps» y no falla la página; con clave, se incrusta el mapa de la dirección.
- **CA-038-13:** *Dado* una landing de otra organización, *cuando* una persona intenta leer, editar, aplicar o borrar sus plantillas o versiones, *entonces* se deniega (aislamiento y Policy).
- **CA-038-14:** *Dado* una persona sin `events.manage`, *cuando* intenta guardar el borrador, publicar o restaurar una versión, *entonces* el servidor lo rechaza.
- **CA-038-15:** *Dado* dos pestañas editando la misma landing, *cuando* la segunda guarda con una `version` vieja, *entonces* se rechaza con aviso de conflicto sin perder la primera.
- **CA-038-16:** *Dado* un borrador mayor que el límite o con más de 200 nodos, *cuando* se guarda, *entonces* se rechaza con mensaje claro.
- **CA-038-17:** *Dado* el panel de widgets, *cuando* se navega solo con teclado, *entonces* se puede abrir, buscar, agregar y mover un widget con foco visible y nombres accesibles (AA).
  Manual: recorrer con Tab y lector de pantalla.
- **CA-038-24:** *Dado* el widget Botón, *cuando* se agrega (desde el panel Elementos o el botón redondo del hueco vacío) y se guarda, *entonces* lleva texto por idioma y enlace https o ancla, estilo, tamaño, alineación, ancho completo, margen y ocultar por dispositivo, todo de listas cerradas; con «pestaña nueva» el enlace sale con `target="_blank"` y `rel="noopener noreferrer"`, y un botón sin enlace no se publica (`ButtonBlockTest`, `ElementsPanel.test.tsx`).
- **CA-038-25:** *Dado* un bloque con aspecto propio (botón, espacio, contenedor, editor de texto, portada, categoría, patrocinadores o texto), *cuando* se copian sus estilos y se pegan en otro bloque del MISMO tipo, *entonces* el segundo toma solo el aspecto (colores, tamaños, alineación, márgenes, ocultar por dispositivo) y conserva su texto y su enlace; en un bloque de otro tipo la acción sale deshabilitada, y el pegado es un solo paso de deshacer (`landing-styles.test.ts`, `LandingEditorMoves.test.tsx`).
- **CA-038-26:** *Dado* un bloque del lienzo, *cuando* se hace clic derecho sobre él, se usa «Más acciones» de su barra o se pulsa la tecla de menú (Shift+F10), *entonces* se abre un menú con mover, duplicar, copiar estilos, pegar estilos y eliminar, que se recorre con las flechas y se cierra con Escape; duplicar respeta el tope de bloques y de la columna (`LandingEditorMoves.test.tsx`).
- **CA-038-27:** *Dado* el editor, *cuando* se agrega una sección sencilla («Agregar sección» al final o el «+» entre dos secciones), *entonces* se crea UN solo contenedor de una columna con una única zona «+ Agregar widget», sin contenedores dentro (`ContainerBuilder.test.tsx`).
- **CA-038-28:** *Dado* el menú de secciones, *cuando* se elige dos o tres columnas, *entonces* se muestran exactamente esas columnas, cada una con su zona de inserción y sin capas extra (`ContainerBuilder.test.tsx`).
- **CA-038-29:** *Dado* el editor, *entonces* no ofrece ni permite poner un contenedor dentro de otro: sin botón de anidar, sin la sección «Disposición» al elegir una columna, y el arrastre o el modo mover lo rechazan; el servidor conserva la profundidad máxima solo para leer (`ContainerBuilder.test.tsx`, `landing-containers.test.ts`, `landing-moves.test.ts`).
- **CA-038-30:** *Dado* el lienzo, *cuando* no hay nada seleccionado, *entonces* no muestra barras de herramientas ni botones «Subir/Bajar/Quitar»; *cuando* se selecciona un elemento, *entonces* aparece UNA barra flotante compacta de iconos con mover, editar, duplicar, eliminar y más acciones, con ayuda emergente (`EditorSimplified.test.tsx`).
- **CA-038-31:** *Dado* una columna vacía, *entonces* muestra una única zona «+ Agregar widget» que desaparece al agregar el widget; *dado* el espacio entre dos secciones, *entonces* hay un «+» discreto (visible al pasar el cursor y siempre en pantallas táctiles) con una zona, dos columnas, tres columnas y «Plantilla guardada» deshabilitada, una sola abierta a la vez, y al final siempre «Agregar sección» (`ContainerBuilder.test.tsx`, `EditorSimplified.test.tsx`).
- **CA-038-32:** *Dado* un elemento seleccionado, *cuando* se usan los botones de su barra, *entonces* duplicar copia el elemento, editar abre sus ajustes, mover entra al modo mover, eliminar pide confirmación y más abre el menú (`EditorSimplified.test.tsx`).
- **CA-038-33:** *Dado* el panel de widgets, *entonces* las tarjetas salen en dos columnas, con icono centrado y nombre debajo, categorías Disposición, Básico y Contenido del evento, buscador y pestañas Widgets y Globales (`EditorSimplified.test.tsx`).
- **CA-038-34:** *Dado* el navegador de estructura, *entonces* muestra Sección → Columna → Widget con nombres descriptivos, resalta el elemento seleccionado en el lienzo, y una sección se puede renombrar; el nombre (hasta 60 caracteres, por idioma) se guarda con la sección y vuelve en el borrador del editor pero no llega a la página pública (`ContainerBuilder.test.tsx`, `NestedContainersTest.php`).
- **CA-038-35:** *Dado* el editor, *cuando* se activa «Vista previa», *entonces* se ocultan todos los controles (barra, zonas de inserción, contornos y panel lateral) y queda solo la landing; «Edición» los devuelve (`EditorSimplified.test.tsx`).
- **CA-038-36:** *Dado* una landing guardada con contenedores dentro de contenedores, *cuando* se abre, se guarda de nuevo o se publica, *entonces* no se pierde nada: el lienzo la muestra simplificada, el navegador no crea capas técnicas y los ids se conservan (`ContainerBuilder.test.tsx`, `NestedContainersTest.php`).
- **CA-038-37:** *Dado* el editor, *entonces* sus colores usan los tokens oficiales (azul institucional `--color-primary`, solo para lo seleccionado y las acciones principales) y los del editor (`--color-editor-*`), y no cambian los colores de las landings publicadas. Nota 2026-12-09: el panel «Elementos» pasó de oscuro a gris claro por petición de Gabriel: fondo `#e9edf2`, tarjetas `#f8f9fb` (hover `#ffffff`), borde `#cdd4de`, texto `#1c2430` (13.3:1 sobre el fondo), secundario `#566070` (5.4:1) y acento azul institucional `#012787` (10.9:1 sobre el fondo; texto blanco sobre el acento 12.8:1). Manual: verlo en navegador.
  Manual: abrir el editor y la landing publicada de una convocatoria y comparar a ~375 y ~1280 px; el azul de las acciones y del elemento seleccionado es el institucional, el panel oscuro «Elementos» es gris carbón neutro, sin tinte azul (fondo `#1f2124`, tarjetas `#2a2d31` y `#34383d` al pasar el cursor, bordes `#3b4045`, texto `#e6e8ea` y secundario `#a0a6ac`) y la landing publicada no cambia. Contraste calculado (WCAG): texto 13.1:1 sobre el fondo, 11.3:1 sobre la tarjeta y 9.6:1 en hover; secundario 6.6:1, 5.6:1 y 4.8:1; acento `#d2dd0a` sobre el fondo 10.8:1.
- **CA-038-38:** *Dado* el editor, *cuando* se elige un dispositivo (Escritorio, Tableta, Móvil) en la barra superior, *entonces* el lienzo toma el ancho de ese dispositivo (sin mover nada de lo guardado), y los ajustes con valor por dispositivo (alineación y tamaño del Editor de texto y del Botón, las columnas y la disposición del contenedor) se editan para ese dispositivo y «Heredar» deja el valor de escritorio; lo publicado los aplica con clases de Tailwind por punto de corte (`CA-038-9` cubre el servidor; `ResponsiveEditor.test.tsx`).
- **CA-038-39:** *Dado* un contenedor, *cuando* se elige la disposición «Rejilla» o «Flexible» y el reparto (inicio, centro, fin, entre), *entonces* se guarda en listas cerradas (por defecto rejilla e inicio), una landing guardada antes de F4 se publica como rejilla y el contenedor NO ofrece anidar otros (`CustomHtmlBlockTest.php`, `ContainerLayout.test.tsx`).
- **CA-038-40:** *Dado* el widget «HTML personalizado» del panel Elementos, *cuando* se agrega, *entonces* se edita con un campo de código (pestañas «Código» y «Vista previa»; el CSS en su propio campo) con contador de caracteres, y la vista previa (y el lienzo) muestran el borrador en un marco aislado sin permisos (`sandbox` vacío, sin JavaScript, política de contenido que solo admite estilos e imágenes https); la página publicada dibuja el HTML ya saneado por el servidor con elementos de React desde una lista blanca (`CustomHtml`, sin inyectar HTML) y el CSS acotado al bloque (`ResponsiveAndCode.test.tsx`, `CustomHtml.test.tsx`, `CustomHtmlBlockTest.php`).
- **CA-038-41:** *Dado* el widget Video, *cuando* se guarda una dirección, *entonces* solo se acepta una de YouTube o Vimeo (watch, youtu.be, embed, shorts, player.vimeo.com), se guarda en su forma canónica sin parámetros y el marco sale siempre de `VideoEmbed` en modo sin cookies (`youtube-nocookie.com`, Vimeo con `dnt=1`); otro servidor, `http`, credenciales, puerto, `javascript:`, un dominio parecido o código HTML se rechazan, y una dirección que ya no se reconoce no se publica (`VideoBlockTest.php`, `video-embed.test.ts`). Los servidores del marco quedan listados en `VideoEmbed::FRAME_HOSTS` para la CSP futura (hoy el sitio no envía CSP).
  Manual: abrir una landing con un video de YouTube y uno de Vimeo a 375 y 1280 px y comprobar que reproducen.
- **CA-038-42:** *Dado* el widget Google Maps, *cuando* hay `GOOGLE_MAPS_EMBED_KEY`, *entonces* la página incrusta el mapa de la dirección con `maps/embed/v1/place`, y *cuando* no hay clave, *entonces* muestra el enlace «Ver en Google Maps» y el editor avisa; la clave nunca se guarda en el borrador (`MapBlockTest.php`).
  Manual: con una clave real de Google, ver el mapa a 375 y 1280 px.
- **CA-038-43:** *Dado* los widgets Encabezado, Imagen, Separador e Icono, *cuando* se guardan, *entonces* cumplen sus listas cerradas (nivel h1 a h6, alt obligatorio en la imagen, iconos del set propio) y se publican; ninguno acepta HTML ni CSS libre (`BasicWidgetsTest.php`).
- **CA-038-44:** *Dado* una sección o una landing, *cuando* se guarda como plantilla, se inserta o se elimina, *entonces* la plantilla guarda los bloques ya saneados, se inserta con identificadores nuevos como un borrador (sin tocar lo publicado), respeta los límites de nodos y tamaño, y queda en la auditoría sin su contenido (`LandingTemplatesTest.php`).
- **CA-038-45:** *Dado* una landing, *cuando* se publica o se guarda una versión a mano, *entonces* se crea un registro del historial con autor y fecha, se conservan las últimas 30 por landing y la restauración deja el borrador igual a esa versión sin cambiar lo publicado (`LandingVersionsTest.php`; amplía CA-038-18).
  Manual: en el editor, guardar una sección como plantilla, insertarla desde el «+» entre secciones, eliminarla; publicar, abrir «Historial» y restaurar una versión; comprobar a 375 y 1280 px que la barra de plantilla y el panel no desbordan.
- **CA-038-18:** *Dado* una landing publicada, *cuando* se restaura una versión del historial, *entonces* el borrador toma esos bloques y queda registrada en la auditoría.

## 8. Riesgos

| Riesgo | Mitigación |
|---|---|
| Romper landings existentes | Lectura compatible y normalizador (DA-9); prueba CA-038-1 con datos reales anonimizados; sin migración destructiva. |
| XSS por HTML o CSS de usuario | Saneo solo en servidor con allowlist; sin JavaScript (DA-2); pruebas con cargas hostiles; CSP. |
| Arrastre nativo poco fiable en táctil | Alternativa de teclado y botones mover; si falla, pedir permiso para `@dnd-kit` (DA-4). |
| Borrador mayor y más lento | Límites DA-10; autoguardado con antirrebote; medir en F0. |
| Clave de Maps expuesta o con cobro inesperado | Restricción por referente y por API; cuotas diarias en Google Cloud; degradación sin clave. |
| Conflicto con `design.md` (panel oscuro) | Excepción acotada pedida en DA-7 antes de F2. |
| Dos sesiones tocando `html_text` a la vez | F0 lo reconcilia primero; nada de F1 en adelante parte sin él confirmado. |
| CSP bloquea mapa y video | `frame-src` limitado a Google Maps, YouTube-nocookie y Vimeo, añadido en F5. |

## 9. Registro de avance

> Se actualiza al cerrar cada fase, en un commit `docs(plans)`.

| Fase | Commit | Fecha | Notas (salida real de las validaciones) |
|---|---|---|---|
| F0 | f9d0f26 | 2026-12-07 | Widget `html_text` conciliado (CA-038-19..23); esquema v2 como lectura `LandingNodes::fromBlocks` sin migrar datos (CA-038-1); limites v2 declarados (200 nodos, profundidad 4, 512 KB) y aplicados desde F1. |
| F1 | 8411dc5 | 2026-12-08 | Contenedores anidados hasta 4 niveles (un contenedor dentro de la columna de otro; CA-038-4), limites v2 aplicados en servidor y en la base (200 bloques, 512 KB; migracion `2026_12_08_200000`, reversible; CA-038-16), hueco vacio punteado con botones redondos de icono, selector de estructuras (1, 2 iguales, 3, 4, 30/70, 70/30; CA-038-3), agregar contenedor entre secciones, bajo la ultima y en una landing vacia (CA-038-5) y navegador de capas. Decision: la profundidad 4 cuenta niveles de CONTENEDORES (no nodos del arbol); la distincion flex / grid queda para F4 (hoy todo contenedor es una rejilla de 1 a 4 columnas). |
| F2 | 8edcd00 | 2026-12-08 | Panel «Elementos» oscuro (excepcion acotada `--color-editor-*`, DA-7) con busqueda, pestanas Widgets/Globales, secciones Disposicion (Contenedor = 1 columna, Grid = 3) y Basico (Editor de texto, Boton, Espaciador; Encabezado, Imagen, Video, Separador, Google Maps e Icono como «Proximamente» deshabilitados), tarjetas con icono SVG propio; widget **Boton** nuevo (`button`, anidable; texto, enlace, estilo, tamano, alineacion, ancho completo, pestana nueva segura, margen y ocultar por dispositivo; CA-038-24) y boton redondo «Boton» en el hueco vacio. Pendiente a proposito: arrastrar desde el panel (F3), pestana Globales vacia, pestanas Disposicion/Estilo/Avanzado para todos los widgets (necesitan el esquema de estilo de F4; Boton y Editor de texto ya usan Contenido/Estilo/Avanzado). |
| F3 | ea76ff1 | 2026-12-08 | Arrastre HTML5 nativo (DA-4) desde el panel Elementos y entre bloques y columnas, con indicador de destino; no deja soltar donde no cabe (hueco fijo del encabezado y pie, columna llena, mas de 4 niveles, un contenedor dentro de si mismo) (CA-038-7). Alternativa de teclado: modo mover (M, flechas, Enter, Escape, anuncios aria-live) y barra con botones Destino anterior/siguiente, Soltar y Cancelar; el mismo resultado que el arrastre (CA-038-7, CA-038-17). Deshacer/rehacer con historial de 100 pasos que agrupa la edicion seguida de un mismo bloque (Ctrl+Z, Ctrl+Shift+Z / Ctrl+Y; dentro de un campo manda el del campo) (CA-038-8). Copiar y pegar estilos entre bloques del mismo tipo (CA-038-25) y menu del bloque con clic derecho, «Mas acciones» y Shift+F10: mover, duplicar, copiar y pegar estilos, eliminar (CA-038-26). Decisiones: guardar o descartar borra el historial (el servidor cambia los ids); el arrastre nativo no funciona en tactil, alli se usa el modo mover con botones; las tarjetas «Proximamente» no se arrastran. Tambien corrige una clase repetida de F2 (`CHECKBOX_ROW`) que hacia fallar `classes.test.ts`. Validaciones: tsc y eslint sin errores, Vitest 573 pruebas verdes (tras el arreglo de `classes`), build, Pint, `check:criteria` 0 errores, Pest LangParity y Arch (94) verdes. No verificado: navegador a 375 y 1280 px ni arrastre real con raton. |
| F3b | c0084f4 | 2026-12-08 | Simplificación del editor (DA-12). Sección → columnas → widgets sin anidar en el editor (lo ya guardado anidado se sigue leyendo sin pérdida), lienzo limpio, barra flotante de iconos, una sola zona de inserción, «+» entre secciones, biblioteca en 2 columnas, navegador de estructura con secciones renombrables (campo `name` opcional del contenedor, solo del editor), modo vista previa y colores del editor sobre los tokens oficiales. Decisión: los widgets no se renombran, se nombran solos. |
| F4 | 4480c91 | 2026-12-09 | Valores por dispositivo (alineacion y tamano del Editor de texto y del Boton: escritorio, tableta y movil con «Igual que escritorio»; el selector de dispositivo del lienzo decide cual se edita; CA-038-9 y CA-038-38); contenedor con disposicion rejilla o flexible y reparto de columnas, sin anidar en la UI (CA-038-39); widget **HTML personalizado** (`custom_html`: HTML por idioma y CSS propio) saneado en el servidor (`LandingCustomHtmlSanitizer` y `LandingCssSanitizer`: lista blanca, clases `lwc-`, CSS acotado al bloque, sin `@import`, `url()`, `//` ni selectores globales), dibujado con `CustomHtml` sin inyectar HTML y con vista previa en marco aislado sin scripts (CA-038-10, CA-038-11 y CA-038-40). Panel oscuro en gris carbon neutro (da76c36, CA-038-37). **Limites a proposito:** las pestanas Disposicion/Estilo/Avanzado con valores por dispositivo solo estan en el Editor de texto, el Boton, el HTML personalizado y el contenedor; los demas widgets conservan sus ajustes actuales (cambiarlos exigiria ampliar el esquema de cada tipo). El campo de codigo es un `textarea` propio (DA-5), sin resaltado de sintaxis. No verificado en navegador a 375 y 1280 px. |
| F5 | 372f9f7, 3524c93, d2e317c, 0cc4cf9 | 2026-12-10 | Cinco entregas: widget **Video** (YouTube y Vimeo sin cookies, el marco solo sale de proveedor + id; CA-038-41), **Google Maps** (Maps Embed API con clave solo de configuracion y enlace de respaldo; CA-038-42), widgets **Encabezado, Imagen, Separador e Icono** (CA-038-43), **plantillas guardadas** (`landing_templates`; CA-038-44) e **historial de versiones** (`landing_versions`, ultimas 30, restauracion como borrador; CA-038-45 y CA-038-18). Las dos ultimas van en un solo commit porque comparten el editor, los metodos Livewire, la politica y los idiomas. Migraciones `2026_12_10_100000` y `2026_12_10_100100`, reversibles; las aplica el humano en Railway (`php artisan migrate --force`). Decisiones: las plantillas no guardan imagenes ni bloques propios del evento y no existen para convocatorias; las imagenes que cita una version del historial se conservan al publicar (por eso cambiaron dos pruebas de CA-022-33). Validaciones: Pest (Landings, Tenancy, Arch, Privacy, Deletion, Public, Panel, LangParity) verde, Larastan sin errores, Pint, `check:criteria` 0 errores, tsc, eslint, Vitest 73 archivos y 621 pruebas (mas 7 nuevas) y build. **No verificado:** navegador a 375 y 1280 px, reproduccion real de video, mapa con clave real de Google. |
