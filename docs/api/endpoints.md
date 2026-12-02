# Catálogo de endpoints JSON y webhooks

> Se documenta **antes** de implementar (ADR-0001). Solo lo que consumen sistemas externos o interacciones sin navegación: API pública, webhooks, búsquedas y check-in. Las páginas de Inertia y de Filament no se catalogan aquí: su contrato son las props y los Form Requests.

## Reglas

```
Prefijo:    /api/v1/
Formato:    kebab-case, sustantivos en plural, sin verbo ni barra final
Parámetros: camelCase en query; en ruta, el nombre del modelo ({event}, {submission})
Ámbito:     /api/v1/orgs/{organization}/... para recursos de una organización (binding acotado)
Versión:    un cambio incompatible crea /api/v2; el v1 se mantiene hasta anunciar su retiro
```

**Verbos:** `GET` leer (sin efectos) · `POST` crear → 201 · `PATCH` actualizar parcial → 200 · `DELETE` eliminar (borrado lógico) → 204.

**Códigos:** 200 · 201 · 204 · 400 validación mal formada · 401 sin autenticar · 403 sin permiso · 404 no encontrado (también un recurso de otra organización) · 409 conflicto de unicidad · 422 validación o regla de negocio · 429 límite de peticiones · 500 error no manejado.

**Sobre de respuesta**

```json
{ "success": true, "data": {}, "meta": { "total": 150, "page": 1, "perPage": 20, "lastPage": 8 } }
{ "success": false, "error": { "code": "RESOURCE_NOT_FOUND", "message": "…", "field": "submissionId" } }
```

Códigos de error en `UPPER_SNAKE` en inglés. Base: `UNAUTHENTICATED`, `FORBIDDEN`, `VALIDATION_FAILED`, `RESOURCE_NOT_FOUND`, `UNIQUE_CONFLICT`, `RATE_LIMITED`, `INTERNAL_ERROR`. Los del dominio se añaden aquí: `[RELLENAR]`.

**Paginación:** `page` y `perPage` (máximo 100). Toda lista pagina.

**Visibilidad**

| Prefijo | Autenticación | Límite de peticiones |
|---|---|---|
| `/api/v1/public/*` | Ninguna | Estricto por IP |
| `/api/v1/orgs/{organization}/*` | Token con ámbito de la organización | Por token |
| `/api/v1/webhooks/*` | Firma del proveedor (sin usuario) | Por proveedor |
| `/up` | Ninguna (salud) | Sin límite |

## Catálogo

| Método y ruta | Auth | Entrada | Respuesta | Errores | Plan |
|---|---|---|---|---|---|
| [RELLENAR] | | | | | |

## Páginas públicas del programa (Inertia, no JSON)

Páginas de **solo lectura** del sitio público (plan 029, E-19), sin sesión ni sobre de respuesta; su contrato son las props de Inertia, no un JSON. Se listan aquí solo para que las rutas y su 404 uniforme estén a la vista. Bajo `/{organization}/events/{event}/...`; todas pasan por `EnsureEventIsAvailable` (evento publicado; si no, 404/410). Un uuid de otro evento u organización o que no sea uuid responde 404.

| Método y ruta | Página | Notas | Plan |
|---|---|---|---|
| `GET .../program` (`events.program`) | Programa del evento, un día por vista | Solo actividades programadas y visibles al público | 029 |
| `GET .../speakers` (`events.speakers.index`) | Lista paginada de ponentes publicados | Paginada, máximo 100 | 029 |
| `GET .../speakers/{speaker}` (`events.speakers.show`) | Ficha del ponente | Lista cerrada de campos (`docs/privacidad.md`) | 029 |
| `GET .../activities/{activity}` (`events.activities.show`) | Detalle de la actividad | Con lugar, cupo y responsables marcados públicos | 029 |

Las imágenes que usan estas páginas son las de la sección siguiente.

## Imágenes públicas del programa (no JSON)

Rutas web del sitio público que sirven archivos del disco privado `media` (plan 021, DA-11, CA-021-18). Sin autenticación ni sobre de respuesta: devuelven la imagen o 404. Bajo `/{organization:slug}/events/{event:slug}/...` (organización y evento acotados por la ruta; uno de otra organización responde 404).

| Método y ruta | Auth | Respuesta | Errores | Plan |
|---|---|---|---|---|
| `GET /{organization}/events/{event}/speakers/{speaker}/photo` (`public.speakers.photo`) | Ninguna | 200 con la fotografía del ponente (`image/jpeg`, `png` o `webp`), `Cache-Control: public, max-age=300`, `X-Content-Type-Options: nosniff` | 404 si el evento no está publicado, el ponente no es de ese evento, no está publicado, está borrado, no tiene fotografía, el identificador no es un uuid o el archivo falta | 021 |
| `GET /{organization}/events/{event}/activities/{activity}/{type}` con `type` = `icon` o `image` (`public.activities.media`) | Ninguna | 200 con el icono o la imagen de la actividad, mismas cabeceras | 404 en los mismos casos que la fotografía; otro valor de `type` también responde 404 | 021 |

### Imágenes de la landing del evento (plan 022, DA-7, CA-022-32)

| Método y ruta | Auth | Respuesta | Errores | Plan |
|---|---|---|---|---|
| `GET /{organization}/events/{event}/landing/images/{image}` (`public.landings.image`) | Ninguna | 200 con la imagen (`image/jpeg`, `png` o `webp`), `Cache-Control: public, max-age=300`, `X-Content-Type-Options: nosniff` | 404 si el evento no está publicado, no hay landing publicada, la imagen no figura en `published_blocks`, está borrada, es de otro evento u organización, el identificador no es un uuid o el archivo falta | 022 |
| `GET /{organization}/events/{event}/logo` (`public.events.logo`) | Ninguna | 200 con el logotipo del evento (`image/jpeg`, `png` o `webp`), `Cache-Control: public, max-age=300`, `X-Content-Type-Options: nosniff` | 404 uniforme si el evento no está publicado (borrador o archivado), no tiene logotipo, es de otra organización o el archivo falta | 027 |

El editor del panel ve las imágenes del borrador por una ruta autenticada propia (`admin/{organization}/events/{event}/landing/images/{image}`, `events.manage`); esa ruta no es pública.
El formulario del panel ve el logotipo del evento, también en borrador, por `admin/{organization}/events/{event}/logo` (`event-logo.show`, `events.manage`, `Cache-Control: private, no-store`); esa ruta no es pública (plan 027).

Una imagen de un registro no publicado nunca se sirve: el panel la previsualiza con una miniatura incrustada hecha en el servidor, no con estas rutas. La caché corta (5 minutos) acota cuánto sigue visible una imagen tras despublicarla.

## Webhooks

| Proveedor | Ruta | Firma | Eventos que procesa | Idempotencia |
|---|---|---|---|---|
| [RELLENAR: ver ADR-0007] | | | | Guarda el identificador del evento del proveedor |
