# Requisitos de la boletera para integrarse con Eventos

> Documento para el equipo de la boletera (Next.js + TypeScript, Stripe Connect). Describe lo que la boletera debe exponer para que la plataforma Eventos venda boletos por su medio. Es un borrador: el contrato definitivo vive en `docs/api/endpoints.md` cuando se apruebe el plan de integración (ADR-0007, ADR-0001).

## 1. Alcance

**Dentro:** catálogo de boletos por evento, compra incrustada en el sitio público del evento, órdenes y asistentes, reembolsos, check-in con QR y webhooks.

**Fuera (por ahora):** CFDI y facturación electrónica, cupones propios de Eventos, paquetes de patrocinio, suscripción del SaaS.

**Principio:** la boletera es la fuente de verdad del dinero y del estado del boleto (pagado, reembolsado, usado). Eventos guarda una copia de lectura y nunca recalcula esos estados.

## 2. Modelo de datos mínimo

| Concepto | Campos obligatorios |
|---|---|
| Organización | `id` de la boletera, `external_ref` (UUID de Eventos), cuenta Stripe Connect |
| Evento | `id`, `external_ref` (UUID del evento en Eventos), `organization_id`, nombre, zona horaria, moneda por defecto |
| Tipo de boleto | `id`, `event_id`, nombre, descripción, precio en **unidades menores (entero)**, moneda ISO 4217, cupo total, vendidos, ventana de venta (`sale_starts_at`, `sale_ends_at`, UTC), máximo por orden, estado (`active`, `paused`, `sold_out`, `archived`) |
| Orden | `id`, `event_id`, comprador (nombre, correo), total, moneda, estado (`pending`, `paid`, `refunded`, `partially_refunded`, `cancelled`, `expired`), `stripe_payment_intent_id` (único), fechas UTC |
| Boleto | `id`, `order_id`, `ticket_type_id`, titular (nombre, correo), código QR (valor opaco y único), estado (`valid`, `used`, `cancelled`), `checked_in_at` |

Reglas:

- `external_ref` es único por organización y evento. Es el vínculo con Eventos y no se reutiliza.
- Nunca se guardan datos de tarjeta; solo identificadores de Stripe.
- Fechas siempre en UTC (ISO 8601 con `Z`).
- Texto visible en es, en y pt cuando exista traducción; si falta, devolver el idioma por defecto del evento.

## 3. Autenticación y aislamiento entre organizaciones

1. **Clave de API por organización** (`Authorization: Bearer <clave>`), con prefijo identificable y mostrada una sola vez al crearla. Se almacena con hash.
2. Cada clave solo ve y modifica los eventos de su organización. Pedir un recurso ajeno responde **404**, no 403 (no revelar su existencia).
3. Claves rotables y revocables sin tiempo muerto: se aceptan dos activas a la vez durante la rotación.
4. Entornos separados: claves y datos de **prueba** (Stripe en modo test) y de **producción**. Una clave de prueba nunca toca datos reales.
5. Registro de auditoría de cada llamada de escritura: clave, recurso, hora e IP.

## 4. API REST (versionada: `/api/v1`)

Convenciones generales:

- JSON, `snake_case`. Importes en enteros de unidades menores con `currency`.
- Listas paginadas con `limit` (máximo **100**) y cursor (`next_cursor`).
- Errores con forma fija: `{ "error": { "code": "...", "message": "...", "details": {} } }` y el código HTTP correcto (400, 401, 404, 409, 422, 429, 5xx). Un fallo interno responde 5xx; **nunca** una lista vacía.
- Todas las escrituras aceptan `Idempotency-Key`; repetir la petición con la misma clave devuelve el mismo resultado sin duplicar.
- Límite de peticiones por clave con `429` y `Retry-After`.

### 4.1 Vinculación

| Método y ruta | Función |
|---|---|
| `PUT /api/v1/events/by-ref/{external_ref}` | Crea o actualiza el evento vinculado (nombre, zona horaria, moneda). Idempotente. |
| `GET /api/v1/events/by-ref/{external_ref}` | Devuelve el evento vinculado y el estado de su cuenta Stripe (`charges_enabled`). |

### 4.2 Catálogo y disponibilidad (lectura)

| Método y ruta | Función |
|---|---|
| `GET /api/v1/events/{id}/ticket-types` | Tipos de boleto con precio, disponibilidad real y ventana de venta. |
| `GET /api/v1/events/{id}/ticket-types/{type_id}` | Un tipo de boleto. |

La disponibilidad descuenta las reservas activas (ver §5).

### 4.3 Compra incrustada

| Método y ruta | Función |
|---|---|
| `POST /api/v1/events/{id}/checkout-sessions` | Crea una sesión de compra: líneas (`ticket_type_id`, `quantity`), idioma, `return_url`, `metadata` opcional. Devuelve `checkout_url`, `session_id` y `expires_at`. |
| `GET /api/v1/checkout-sessions/{id}` | Estado de la sesión (`open`, `completed`, `expired`) y la orden resultante. |

Requisitos de la página de compra (`checkout_url`):

- Se puede **incrustar en un `<iframe>`** dentro del sitio público del evento. La boletera responde con `Content-Security-Policy: frame-ancestors` limitado a los dominios que cada organización registre (lista de orígenes permitidos por organización; sin comodines).
- Pagos con Stripe (Embedded Checkout o Payment Element) dentro de la página de la boletera, con **Stripe Connect**: el cobro va a la cuenta conectada de la organización y la comisión de la plataforma se aplica como `application_fee`.
- Comunicación con la página contenedora por `postMessage` con origen verificado en ambos lados. Mensajes mínimos: `ready`, `resize` (alto), `completed` (con `order_id`) y `cancelled`.
- Responsive desde 375 px; accesible (AA); estados de carga, error, agotado y expirado; textos en es, en y pt.
- Al completar, redirige o notifica a `return_url` sin exponer datos personales en la URL.

### 4.4 Órdenes y asistentes (lectura)

| Método y ruta | Función |
|---|---|
| `GET /api/v1/events/{id}/orders` | Órdenes del evento; filtros `status`, `updated_since`. |
| `GET /api/v1/orders/{id}` | Una orden con sus boletos. |
| `GET /api/v1/events/{id}/tickets` | Boletos y titulares; filtros `status`, `updated_since`. |
| `GET /api/v1/tickets/{id}` | Un boleto. |

`updated_since` es obligatorio de soportar: permite a Eventos resincronizar tras una caída sin releer todo.

### 4.5 Reembolsos

| Método y ruta | Función |
|---|---|
| `POST /api/v1/orders/{id}/refunds` | Reembolso total o parcial (`amount`, `reason`). Idempotente. Responde `409` si ya está reembolsada o el monto excede lo cobrado. |

El reembolso lo ejecuta la boletera en Stripe y emite el webhook correspondiente. Un boleto reembolsado pasa a `cancelled`.

### 4.6 Check-in

| Método y ruta | Función |
|---|---|
| `POST /api/v1/events/{id}/check-ins` | Valida un código QR y marca el boleto como usado. Responde `409` si ya se usó (con la hora del primer uso) y `422` si es de otro evento o está cancelado. Idempotente por `Idempotency-Key`. |
| `POST /api/v1/events/{id}/check-ins/undo` | Revierte un check-in (acción del organizador, queda auditada). |

El valor del QR es **opaco** (no contiene datos personales) y firmado o no adivinable. Soportar el escaneo sin conexión queda para una fase posterior; el contrato debe permitir añadirlo (lote de check-ins con hora original).

## 5. Inventario sin sobreventa

- Al crear una sesión de compra se **reserva** el cupo durante un tiempo fijo (por ejemplo 15 min) y se libera al expirar o cancelar.
- La reserva y la venta son atómicas (transacción o bloqueo): dos compradores no pueden quedarse con el último boleto.
- Un reembolso devuelve el cupo solo si el organizador lo decide; por defecto no lo devuelve.

## 6. Webhooks salientes hacia Eventos

Eventos registra una URL por organización. La boletera envía `POST` con JSON.

**Eventos a emitir:**

| Tipo | Cuándo |
|---|---|
| `order.paid` | El pago se confirmó (a partir del webhook de Stripe, no de la redirección del navegador). |
| `order.refunded` | Reembolso total o parcial completado. |
| `order.expired` | La sesión expiró sin pago (libera cupo). |
| `ticket.checked_in` | Un boleto se usó. |
| `ticket.check_in_undone` | Se revirtió un check-in. |
| `ticket_type.updated` | Cambió precio, cupo, ventana o estado. |
| `dispute.opened` / `dispute.closed` | Contracargo en Stripe. |

**Forma del sobre:**

```json
{
  "id": "evt_...",
  "type": "order.paid",
  "api_version": "2026-11-01",
  "created_at": "2026-11-28T15:04:05Z",
  "organization_ref": "<uuid de Eventos>",
  "event_ref": "<uuid de Eventos>",
  "data": { "...": "mismo recurso que devuelve la API" }
}
```

**Requisitos de entrega:**

1. **Firma HMAC-SHA256** del cuerpo crudo con un secreto por organización, en la cabecera `X-Signature` junto con `X-Timestamp`. Eventos rechaza firmas inválidas y marcas de tiempo con más de 5 minutos de desfase.
2. `id` único e inmutable por evento: Eventos lo usa para **procesar una sola vez**. Reenviar el mismo evento reutiliza el mismo `id`.
3. **Reintentos** con espera exponencial (al menos 24 h) ante cualquier respuesta distinta de 2xx. Eventos responde 2xx apenas encola el trabajo.
4. **Sin garantía de orden:** cada recurso incluye `updated_at` y un `version` creciente para que el receptor descarte lo antiguo.
5. Panel o endpoint (`GET /api/v1/webhook-deliveries`) para ver entregas fallidas y **reenviar** manualmente.
6. Rotación del secreto con dos activos durante la transición.

## 7. Stripe Connect

- Cuenta conectada por organización (tipo y *onboarding* a decidir en el plan; se prefiere el flujo alojado por Stripe).
- Cargos como **destination charges** o **direct charges** según defina el plan; en ambos, `application_fee` para la comisión de la plataforma (DA-3 del ADR-0007).
- Los webhooks de Stripe se verifican con su firma, son idempotentes y se procesan en cola. La orden pasa a `paid` solo por el webhook, nunca por la redirección.
- Exponer en la API (`§4.1`) si la cuenta puede cobrar; con una cuenta incompleta, el catálogo se muestra pero la compra se bloquea con un mensaje claro.
- Política de reembolsos y disputas: la define cada organización (DA-5 del ADR-0007); la boletera la aplica, no la decide.

## 8. Datos personales

- Solo se comparte con Eventos lo necesario: nombre y correo del comprador y del titular, y el estado del boleto.
- Endpoint para **anonimizar o borrar** los datos de una persona a petición (`DELETE /api/v1/people/{email_hash}` o equivalente), conservando lo exigido por registros contables.
- No registrar datos personales en logs; los identificadores sustituyen al correo.
- Cifrado en tránsito (TLS 1.2 o superior) y en reposo.

## 9. Operación y calidad

- **Entorno de pruebas** (*sandbox*) estable, con Stripe en modo test y datos semilla, disponible para el desarrollo y la CI de Eventos.
- **Documentación OpenAPI 3.1** publicada y versionada; los cambios que rompen compatibilidad suben de versión y no se aplican a `v1`.
- Un endpoint `GET /api/v1/health` y métricas básicas (latencia, errores, entregas de webhook fallidas).
- Registro de errores con identificador de solicitud devuelto en la cabecera `X-Request-Id`.
- Pruebas automáticas de: aislamiento entre organizaciones, idempotencia, sobreventa concurrente, firma de webhooks, reembolsos parciales y expiración de reservas.

## 10. Lista de verificación para dar por lista la boletera

- [ ] Claves de API por organización con aislamiento probado (recurso ajeno responde 404).
- [ ] Vinculación por `external_ref` de organización y evento.
- [ ] Catálogo con disponibilidad que descuenta reservas.
- [ ] Sesión de compra con página incrustable (`frame-ancestors` por organización) y `postMessage`.
- [ ] Cobro con Stripe Connect y `application_fee`; orden `paid` solo por webhook.
- [ ] Órdenes y boletos consultables con `updated_since`.
- [ ] Reembolsos total y parcial, idempotentes.
- [ ] Check-in idempotente con QR opaco.
- [ ] Webhooks firmados, con `id` único, reintentos y reenvío manual.
- [ ] Sin sobreventa bajo concurrencia.
- [ ] Anonimización por persona.
- [ ] Sandbox y OpenAPI publicados.

## 11. Decisiones abiertas

| # | Pregunta | Recomendación |
|---|---|---|
| DA-1 | ¿Cargos directos o *destination charges*? | *Destination charges* con `application_fee`: la plataforma controla la comisión y la conciliación. |
| DA-2 | ¿Iframe o componente incrustado por script? | Iframe: aísla el alcance de PCI y de seguridad en la boletera. |
| DA-3 | ¿Quién crea la cuenta Connect de la organización? | La boletera, con el flujo alojado por Stripe, disparado desde Eventos. |
| DA-4 | ¿Los boletos los envía por correo la boletera o Eventos? | La boletera envía el boleto con QR (es su fuente de verdad); Eventos envía solo comunicaciones del evento. |
| DA-5 | ¿Check-in sin conexión? | Fase posterior; el contrato ya lo permite. |
