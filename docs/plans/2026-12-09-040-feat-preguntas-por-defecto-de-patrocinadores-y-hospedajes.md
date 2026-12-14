# feat: preguntas por defecto de patrocinadores y hospedajes (campos fijos nuevos y tipo calificación con estrellas)

> Plan 040. Especificación SDD (ADR-0001). `NNN` = 040: todos sus criterios son `CA-040-n`.
> `composer check:criteria` lee el **Estado** y los criterios de este archivo: no cambiar el formato de esas líneas.

- **Fecha:** 2026-12-09
- **Estado:** Aprobado (Gabriel, 2026-12-09, por delegación de Antonio: «escríbelo, está bien»; la categoría en estrellas se agrega como calificación con estrellas)
- **Esfuerzo:** L
- **Deuda relacionada:** ninguna abierta. Amplía los planes 030 (hospedaje y patrocinadores) y 035/038 solo en lectura.

## 1. Objetivo y alcance

Hoy los formularios de patrocinadores y hospedajes tienen pocos campos **fijos** (los de `FormFields::CATALOG`) y lo demás son preguntas **propias de cada evento** que se guardan en el campo genérico `extra_fields`. Gabriel usa en patrocinadores las preguntas propias *Acerca del Patrocinador, Representante, Teléfono, Correo electrónico* y *Galería*, y quiere que sean **por defecto** (en todos los eventos, no se borran, solo se ocultan) y que hospedajes tenga también foto/logo, descripción, sitio web, teléfono y correo, más una **categoría en estrellas**.

**Dentro:**
- Campos fijos nuevos en **patrocinadores**: descripción, representante, teléfono, correo y galería de imágenes.
- Campos fijos nuevos en **hospedajes**: logotipo, sitio web, teléfono, correo y categoría (estrellas, 1 a 5). La descripción ya existe.
- Tipo de pregunta nuevo **calificación con estrellas** (1 a 5), disponible también para preguntas propias.
- Preguntas recomendadas (F4): patrocinadores: redes sociales, logotipo en versión oscura, folleto en PDF, video (enlace), casilla de autorización de imagen, notas internas; hospedajes: distancia a la sede, contacto de reservas, vigencia de la tarifa, servicios incluidos (opción múltiple de una lista fija), enlace de ubicación, política de cancelación, redes sociales, notas internas.
- Migración de datos: las preguntas propias existentes que coinciden con las nuevas fijas pasan a ellas **sin perder respuestas**.
- Privacidad: cada campo fijo declara si es **público** o **interno**; teléfono, correo y representante del patrocinador son internos por defecto; teléfono y correo del hospedaje son públicos por defecto. Entran al inventario de datos personales (CA-014-26).

**Fuera:** mostrar los campos nuevos en el bloque de la landing más allá de lo público declarado (queda a F5 solo para los públicos); pagos; plantillas de formulario entre eventos.

## 2. Reglas

- Un campo fijo se identifica por su clave (`fixed_key`) y respalda una columna real; nunca se borra, solo se oculta, salvo el nombre que es siempre visible y obligatorio.
- El tipo de un campo fijo no cambia. Etiqueta, ayuda, obligatoriedad, visibilidad y orden se ajustan como hoy.
- Un campo interno nunca se entrega a la landing, a la API pública ni al sitio público; solo lo ve el equipo del evento con permiso sobre patrocinadores u hospedajes.
- Calificación con estrellas: entero de 1 a 5 o vacío; se muestra como estrellas en el panel y en la landing si el campo es público.
- La migración de datos solo toca preguntas propias de **patrocinadores y hospedajes** cuya etiqueta (sin mayúsculas ni tildes) y tipo coinciden con la lista cerrada de §5; las demás quedan intactas.
- Todo con aislamiento por organización y evento (los modelos nuevos usan `BelongsToOrganization`).

## 3. Decisiones abiertas

- **DA-1** Público/interno por campo: recomendado como en §1 (aprobado).
- **DA-2** Migración de datos existentes por coincidencia de etiqueta con lista cerrada y reversible: recomendado (aprobado).
- **DA-3** Servicios incluidos de hospedaje con lista fija (desayuno, Wi-Fi, traslado, estacionamiento, alberca, gimnasio) en `lang/`: recomendado (aprobado).
- **DA-4** «Beneficios incluidos» de patrocinadores queda fuera de esta versión (necesita opciones por evento): se propone como deuda.

## 4. Criterios de aceptación

- **CA-040-1:** *Dado* el tipo calificación, *cuando* se guarda un valor entre 1 y 5, *entonces* se acepta; 0, 6, texto o decimal se rechazan; vacío se acepta si no es obligatorio.
- **CA-040-2:** *Dado* un evento nuevo, *cuando* se abre el editor del formulario de patrocinadores, *entonces* están descripción, representante, teléfono, correo y galería como campos fijos sin botón de borrar.
- **CA-040-3:** *Dado* un patrocinador, *cuando* se guarda con los campos nuevos, *entonces* quedan en sus columnas y la galería acepta imágenes válidas y rechaza otros tipos.
- **CA-040-4:** *Dado* un campo fijo de patrocinador oculto, *cuando* se guarda, *entonces* no se pide ni se guarda; si es obligatorio y visible, falta → error con su etiqueta.
- **CA-040-5:** *Dado* un evento nuevo, *cuando* se abre el editor de hospedajes, *entonces* están logotipo, descripción, sitio web, teléfono, correo y categoría (estrellas) como fijos.
- **CA-040-6:** *Dado* un hospedaje, *cuando* se guarda con categoría 4, *entonces* se guarda 4 y el panel lo muestra como 4 estrellas.
- **CA-040-7:** *Dado* teléfono y correo con formato inválido, *cuando* se guarda, *entonces* se rechaza con mensaje por campo.
- **CA-040-8:** *Dado* un evento con preguntas propias *Acerca del Patrocinador, Representante, Teléfono, Correo Electrónico* y *Galería*, *cuando* corre la migración de datos, *entonces* las respuestas pasan a los campos fijos, las definiciones propias duplicadas se retiran y ningún valor se pierde.
- **CA-040-9:** *Dado* una pregunta propia con otra etiqueta, *cuando* corre la migración, *entonces* queda intacta.
- **CA-040-10:** *Dado* la migración aplicada, *cuando* se revierte, *entonces* se recrean las definiciones propias y los valores vuelven a `extra_fields`.
- **CA-040-11:** *Dado* un campo interno, *cuando* se consulta la landing, el sitio público o la API, *entonces* no aparece su valor.
- **CA-040-12:** *Dado* un campo público (teléfono y correo de hospedaje), *cuando* se muestra la landing, *entonces* aparece si el campo es visible.
  Manual: hoy ninguna superficie pública muestra hospedajes (no existe bloque de hospedajes en la landing ni ruta pública), así que el criterio se cumple por declaración: `FormFields::isPublic` marca teléfono y correo de hospedaje como públicos y la prueba `InternalFieldsNotPublicTest` lo fija; mostrarlos exige el bloque de hospedajes (DT-84), que respetará esa marca y la visibilidad del campo.
- **CA-040-13:** *Dado* el inventario de datos personales, *cuando* corre la prueba guardiana, *entonces* teléfono, correo y representante están declarados con su categoría y retención (CA-014-26).
- **CA-040-14:** *Dado* un administrador de otra organización, *cuando* intenta ver o editar los campos de este evento, *entonces* se deniega (aislamiento) y las tablas nuevas pasan las guardianas de tenancy.
- **CA-040-15:** *Dado* las preguntas recomendadas (F4), *cuando* se guardan, *entonces* cumplen su tipo (enlace válido, fecha, opción múltiple de la lista fija, casilla, archivo PDF permitido) y las internas no se publican.

## 5. Datos (propuesta para `docs/database-design.md` §6)

- `sponsors`: columnas `description` (text, nula), `contact_name` (string 160, nula), `phone` (string 40, nula), `email` (string 254, nula). Nueva tabla `sponsor_images` (como `lodging_images`: `id` uuid, `organization_id`, `event_id`, `sponsor_id`, `path`, `position`; `BelongsToOrganization`, RLS, claves foráneas con borrado en cascada).
- `lodgings`: columnas `logo_path` (string 255, nula), `website_url` (string 2048, nula), `phone` (string 40, nula), `email` (string 254, nula), `stars` (smallint, nula, 1 a 5 con restricción de rango).
- F4: columnas nulas adicionales de cada módulo para las preguntas recomendadas (redes, video, política de cancelación, distancia, vigencia, ubicación, servicios en jsonb, autorización de imagen, notas internas, `brochure_path`, `logo_dark_path`).
- Migración de datos (F3): por evento, para patrocinadores y hospedajes, mueve valores de `extra_fields[definition_id]` a la columna fija cuando la etiqueta normalizada y el tipo coinciden con la lista: «acerca del patrocinador», «descripcion», «representante», «telefono», «correo electronico»/«correo», «galeria», «logotipo»/«logo», «paginas web»/«sitio web». Después retira la definición propia y su clave de `extra_fields`. Reversible.
- Todas las migraciones se generan aquí y las aplica el humano en Railway; se prueban en la base local de pruebas.

## 6. Fases

| Fase | Alcance | Esfuerzo |
|---|---|---|
| F0 | Tipo calificación con estrellas (modelo, validación, entrada y vista del panel) | S |
| F1 | Patrocinadores: campos fijos descripción, representante, teléfono, correo, galería (+ tabla, Actions, panel, inventario) | M |
| F2 | Hospedajes: campos fijos logotipo, sitio web, teléfono, correo y estrellas (+ columnas, Actions, panel, inventario) | M |
| F3 | Migración de datos de preguntas propias a fijas, reversible | S |
| F4 | Preguntas recomendadas (§1) | M |
| F5 | Landing y sitio público: mostrar solo los campos públicos; verificación en navegador | S |

## 7. Pruebas

Una prueba por criterio con su `CA-040-n` en el nombre; Vitest para entradas de estrellas si hay componente React; guardianas de tenancy y de inventario de datos personales; la migración de datos con pruebas de subida y bajada.

## 8. Deuda que deja

- Beneficios incluidos del patrocinador (DA-4).
- Los archivos de la galería y del folleto dependen de resolver el almacenamiento persistente en Railway (Volume o S3).

## 9. Registro de avance

| Fase | Commit | Fecha | Notas |
|---|---|---|---|
| F0 | 882b861 | 2026-12-09 | Tipo calificacion con estrellas |
| F1 | 826d145 | 2026-12-09 | Patrocinadores; representante cubierto en privacidad |
| F2 | 611051b | 2026-12-09 | Hospedajes: logo, web, telefono, correo, estrellas |
| F3 | 8637d66 | 2026-12-09 | Migracion de datos reversible (extra_field_moves) |
| F4 | 50f945c | 2026-12-09 | Campos recomendados ocultos por defecto; DT-83 en d574dbe |
| F5 | 4332af6 | 2026-12-09 | Guardiana de internos; CA-040-12 manual (DT-84). Pendiente: verificacion en navegador a 375 y 1280 px y aplicar migraciones en Railway |
