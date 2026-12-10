# feat: páginas públicas de patrocinadores y hospedajes (landing editable arriba y directorio automático abajo)

> Plan 041. Especificación SDD (ADR-0001). `NNN` = 041: todos sus criterios son `CA-041-n`.
> `composer check:criteria` lee el **Estado** y los criterios de este archivo: no cambiar el formato de esas líneas.

- **Fecha:** 2026-12-10
- **Estado:** Terminado en código (F0 a F4; la revisión en navegador a 375 y 1280 px y la migración en Railway quedan por hacer). Aprobado (Gabriel, 2026-12-10, por delegación de Antonio; pidió una landing por cada uno, con la liga `/patrocinadores` y `/hospedajes`, que muestre arriba el diseño y abajo los registrados «tipo directorio»)
- **Esfuerzo:** L
- **Deuda relacionada:** cierra DT-84 (ningún bloque ni página pública muestra hospedajes). Depende de los planes 030, 038 y 040.

## 1. Objetivo y alcance

Hoy los patrocinadores y los hospedajes que se registran en el panel solo se ven dentro de un bloque de la landing (patrocinadores) o no se ven en ningún lado (hospedajes). Se quieren **dos páginas públicas por evento**, una de patrocinadores y una de hospedajes, con:

- **Arriba:** una landing diseñada con el editor visual (portada, texto, botones, mapa, etc.).
- **Abajo:** el **directorio**: la lista de los registrados, que se actualiza sola cada vez que se registra uno.

**Dentro:**
- Dos páginas públicas con las ligas `…/events/{evento}/sponsors` y `…/events/{evento}/lodgings`. Las ligas en español `…/patrocinadores` y `…/hospedajes` redirigen a las anteriores (las rutas van en inglés, ADR-0006).
- La landing de cada página se edita con el **mismo editor visual** (plan 038) desde un botón «Editar página» en el panel de patrocinadores y en el de hospedaje; con borrador y publicar, como las demás landings.
- Directorio de patrocinadores: tarjetas agrupadas por categoría (como el bloque actual), con logotipo, nombre, descripción corta, sitio web y los campos públicos.
- Directorio de hospedajes: tarjetas con imagen, nombre, categoría en estrellas, dirección, tarifa o código, botón de reserva, enlace de ubicación y teléfono y correo (públicos).
- Buscador por nombre y filtro por categoría (patrocinadores), paginado (máximo 100).
- Un bloque «Directorio de patrocinadores» y otro «Directorio de hospedajes» disponibles también en cualquier landing del evento (cierra DT-84).
- El menú automático del encabezado (plan 038, `LandingChrome`) enlaza a estas páginas cuando están publicadas y tienen al menos un registro.
- Metadatos para buscadores (SSR), `noindex` si la página no está publicada (en ese caso responde 404).

**Fuera:** cuenta propia para patrocinadores o alojamientos; pagos o reservas dentro de la plataforma; mapa con todos los hospedajes (se propone como mejora); traducciones automáticas del contenido.

## 2. Reglas

- Una página pública solo existe si está **publicada**; si no, responde 404 (sin pistas). El evento debe estar publicado.
- El directorio muestra solo registros **visibles** de ese evento y solo campos **públicos** (plan 040): los campos internos (representante, teléfono y correo del patrocinador, notas internas, etc.) nunca salen. Un campo oculto en el formulario no se muestra.
- Aislamiento: el evento se resuelve por organización y slug; un identificador de otra organización responde 404.
- La landing de la página reutiliza el esquema v2, el saneado y los límites de 200 nodos, profundidad y 512 KB del plan 038.
- Las imágenes se entregan por las rutas públicas existentes (`public.sponsors.logo`, imágenes de hospedaje), nunca por rutas de archivo del disco.
- Listas paginadas, máximo 100; búsqueda con enlaces parametrizados, sin SQL interpolado.
- Los textos visibles por i18n (es/en) según el idioma del visitante dentro de los que ofrece el evento.

## 3. Decisiones abiertas

- **DA-1** Una sola tabla `event_landings` con una columna `page` (nula = inicio del evento; `sponsors`; `lodgings`) frente a una tabla nueva: **recomendado la columna**, porque reutiliza editor, borrador, publicación y versiones (aprobado).
- **DA-2** Ligas canónicas en inglés con alias en español que redirigen (301): **recomendado** (aprobado).
- **DA-3** El directorio va **siempre abajo** de la landing de la página y se puede ocultar con un interruptor; además existe como bloque para colocarlo en otra posición: **recomendado** (aprobado).
- **DA-4** Registros visibles: sin campo nuevo de «publicado» por registro en esta versión; se muestran todos los registrados en un evento publicado. Un campo de publicación por registro se propone como deuda si hace falta: **recomendado** (aprobado).

## 4. Criterios de aceptación

- **CA-041-1:** *Dado* un evento publicado con la página de patrocinadores publicada, *cuando* un visitante abre `…/events/{evento}/sponsors`, *entonces* ve la landing arriba y el directorio de sus patrocinadores abajo.
- **CA-041-2:** *Dado* la página de hospedajes publicada, *cuando* se abre `…/events/{evento}/lodgings`, *entonces* ve la landing arriba y los hospedajes abajo, con imagen, estrellas, dirección, tarifa, reserva, ubicación, teléfono y correo públicos.
- **CA-041-3:** *Dado* una página sin publicar, o un evento sin publicar, *cuando* se abre, *entonces* responde 404.
- **CA-041-4:** *Dado* que se registra un patrocinador u hospedaje nuevo, *cuando* se recarga la página pública, *entonces* aparece en el directorio sin tocar la landing.
- **CA-041-5:** *Dado* los campos internos o los ocultos en el formulario, *cuando* se renderiza el directorio, *entonces* no aparecen en el HTML ni en las props de Inertia.
- **CA-041-6:** *Dado* un administrador, *cuando* pulsa «Editar página» en patrocinadores u hospedaje, *entonces* abre el editor visual con la landing de esa página (borrador y publicar como las demás); un usuario sin permiso no ve el botón y el servidor lo deniega.
- **CA-041-7:** *Dado* una landing de página guardada con bloques, *cuando* se publica, *entonces* se saneó y respetó los límites del plan 038; si los excede, se rechaza con el mensaje del límite.
- **CA-041-8:** *Dado* el buscador o el filtro por categoría, *cuando* un visitante escribe un nombre o elige una categoría, *entonces* ve solo lo que coincide; la lista pagina con máximo 100 por página.
- **CA-041-9:** *Dado* las ligas `…/patrocinadores` y `…/hospedajes`, *cuando* se abren, *entonces* redirigen a las canónicas con 301.
- **CA-041-10:** *Dado* un evento con la página de patrocinadores publicada y al menos un patrocinador, *cuando* se ve el encabezado automático de cualquier landing, *entonces* el menú incluye el enlace; sin registros o sin publicar, no lo incluye.
- **CA-041-11:** *Dado* los bloques «Directorio de patrocinadores» y «Directorio de hospedajes», *cuando* se agregan a una landing, *entonces* muestran la lista del evento (DT-84) y respetan los campos públicos.
- **CA-041-12:** *Dado* un identificador o slug de otra organización, *cuando* se consulta una de estas páginas, *entonces* responde 404 y no filtra datos (aislamiento, guardianas de Tenancy).
- **CA-041-13:** *Dado* el título, la descripción y la imagen social de la página, *cuando* se renderiza con SSR, *entonces* trae metadatos propios; una página sin publicar no es indexable.
- **CA-041-14:** *Dado* un teléfono 375 px y uno de 1280 px, *cuando* se ve la página, *entonces* las tarjetas se reacomodan, sin desbordes y con la consola sin errores.
  Manual: abrir `/{organización}/events/{evento}/sponsors` y `/lodgings` a 375 y a 1280 px con la consola abierta; pendiente de hacerse en navegador (no se ejecutó en esta sesión).

## 5. Datos (propuesta para `docs/database-design.md` §6)

- `event_landings` gana la columna `page` (string 20, nula; valores `sponsors` o `lodgings`; nula = landing del evento o de una convocatoria) y su unicidad pasa a `(event_id, call_id, page)` con la regla de que `page` y `call_id` no pueden estar ambos presentes (restricción `CHECK`). Reversible. Sin datos que migrar: las filas actuales quedan con `page` nula.
- Las páginas no llevan tablas nuevas. El interruptor «mostrar directorio» y el título de la página viven en el borrador de la landing (esquema v2, campo de ajustes de la página).
- Las migraciones se generan aquí y las aplica el humano en Railway.

## 6. Fases

| Fase | Alcance | Esfuerzo |
|---|---|---|
| F0 | Migración `page` + modelo + reglas de unicidad + pruebas de aislamiento | S |
| F1 | Rutas públicas, alias en español, controladores y Actions de lectura, directorio con campos públicos, buscador, filtro y paginación | M |
| F2 | Editor: botón «Editar página» en los dos paneles, alcance `page` en el editor, borrador, publicar, permisos | M |
| F3 | Bloques «Directorio de patrocinadores» y «Directorio de hospedajes» + enlaces automáticos en el encabezado | M |
| F4 | SSR y metadatos, estados vacío, carga y error, revisión en navegador a 375 y 1280 px | S |

## 7. Pruebas

Una prueba por criterio con su `CA-041-n` en el nombre; Pest para rutas, campos públicos vs internos, aislamiento y permisos; Vitest para la vista del directorio y el filtro; guardianas de Tenancy para el alcance `page`.

## 8. Deuda que deja

- Campo de «publicado» por registro (DA-4).
- Mapa con todos los hospedajes.
- Las preguntas propias del evento (`extra_fields`) y la galería de patrocinadores no se muestran en el directorio (no hay ruta pública de imagen para la galería; las preguntas pueden pedir datos que no son para el público).
- El directorio de patrocinadores dentro de otra landing usa el bloque «Patrocinadores» que ya existía (DT-84 pedía solo hospedajes); el de hospedajes es el bloque nuevo `lodgings`.

## 9. Registro de avance

| Fase | Commit | Fecha | Notas |
|---|---|---|---|
| F0 | `48418ff` | 2026-12-10 |  |
| F1 | `6d414d1` | 2026-12-10 |  |
| F2 | `4d72e93` | 2026-12-10 |  |
| F3 | `8179c99` | 2026-12-10 |  |
| F4 | `3017f1b` | 2026-12-10 | Metadatos, propuesta de datos y cierre; DT-84 resuelta en `71dd31c` |
