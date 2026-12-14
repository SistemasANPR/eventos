# Auditoría de planes abiertos (2026-12-08)

> Solo lectura: se contrastó el estado declarado de cada plan con el código, las pruebas y su registro de avance (§9). No se cambió el `Estado` de ninguno de estos planes. «Con prueba» cuenta los `CA-NNN-n` citados en `tests/` o `resources/js/`; «Manual» son los que declaran una línea `Manual:` (el script de criterios los acepta). Nada de esto se verificó en navegador: lo manual sigue pendiente salvo que el plan diga lo contrario.

## Cerrados en esta revisión

| Plan | Cambio |
|---|---|
| 037 Eliminar eventos, convocatorias y propuestas | Terminado: los 17 criterios citan su prueba por nombre. CA-037-8 se reescribió (el plan 039 permite eliminar un evento con aviso publicado). Pendiente a mano: CA-037-15 (ventana de eliminación a 375 y 1280 px). |
| 022 Landing del evento con editor de bloques | Terminado en código. F5 la entregó el plan 038. F6 (accesibilidad, navegador) pasa al plan 038; la copia al duplicar el evento depende del plan 019. No se marcó «Reemplazado» porque F0 a F4 siguen vigentes. |
| 033 Landing propia por convocatoria | Terminado en código. Hashes de F0 a F6 registrados. Pendiente a mano: CA-033-16 (navegador a 375 y 1280 px). |

## Estado real de los demás

| Plan | Declarado | Real según código y pruebas | Pendiente concreto | Esfuerzo | Bloquea |
|---|---|---|---|---|---|
| 002 Entorno, CI y esqueleto | En curso | Esqueleto, CI (`.github/workflows/ci.yml`), catálogo `/components` y guardianas existen. 10 de 31 criterios con prueba; los otros 21 declaran `Manual:` (infraestructura). | Comprobaciones manuales de entorno y CI; el catálogo interno (DT-06) figura «sin commit aún» en §9 y habría que registrar su hash. | S | Nadie; falta quien las ejecute |
| 006 Envío de propuestas y acceso del autor | En curso | 57 de 58 criterios con prueba; F0 a F6 construidas. | CA-006-58 (manual) y un envío real de punta a punta. | S | Persona con acceso a un entorno con correo real |
| 008 Correos: catálogo y plantillas | Terminado en código | 27 de 30 con prueba. | Manuales CA-008-14, CA-008-29 y CA-008-30. El nivel evento pasó al plan 013. | S | Persona que revise correos reales |
| 009 Panel de propuestas | Terminado en código | 21 de 21 con prueba. | Verificación en navegador a 375 y 1280 px; una exportación real contra S3 (depende de definir el almacenamiento, ver `docs/operacion.md`). | S | Gabriel / decisión de almacenamiento |
| 010 Producción y operación | Borrador | Sin criterios con prueba (0 de 21). Existe `docs/operacion.md` y el despliegue en Railway funciona, pero el plan nunca se aprobó ni se construyó como tal. | Decidir si se aprueba, se parte en tareas (almacenamiento de archivos, respaldos, vigilancia, Sentry) o se cierra como documentación. | L | Antonio (aprobación) |
| 011 Evaluación por comité | En curso | 60 de 60 criterios con prueba; F0 a F6 construidas. | Verificación en navegador y la deuda DT-20 a DT-41. | M | Nadie |
| 012 Decisiones y resultados | Aprobado | 29 de 29 con prueba; F0 a F3 construidas y fusionadas a `staging` (merge `3de278e`). El estado declarado quedó desactualizado: debería ser «Terminado en código». | Fecha de resultados de la convocatoria 2027 (dato del negocio, no bloquea). Actualizar el estado. | S | Antonio (fecha) |
| 013 Correos avanzados | Borrador | 0 de 29 con prueba; `SendNotification` y plantillas existen del plan 008, pero no hay nivel evento, webhook de entrega ni historial por persona. | Aprobar y construir completo; el webhook de entrega arrastra DT-49. | L | Antonio (aprobación) |
| 014 Endurecimiento y privacidad | Aprobado | 30 de 37 con prueba; F0 a F5 en código. | Manuales CA-014-14, 16, 17, 18, 31, 32 y 37: ensayo de restauración real en `staging`, plazos de retención y respaldos, decisión del escaneo, activar RLS en `staging` y producción. Deuda DT-46 a DT-53. | L | Persona con acceso a infraestructura; Antonio |
| 015 Tema del panel | En curso | 13 de 14 con prueba; F0 a F2 registradas. | Revisión visual manual de CA-015-3, CA-015-8 y CA-015-13 a 375 y 1280 px. | S | Quien revise la interfaz |
| 017 Inicio de sesión único | En curso | 13 de 14 con prueba; existe `PortalDestination` y el límite de intentos. §9 no registra fases ni hashes. | CA-017-14 (manual con un organizador y con plataforma) y completar el registro de avance. | S | Nadie |
| 019 Duplicar evento | Borrador | 0 de 20; no existe la Action `DuplicateEvent`. | Aprobar y construir. Bloquea la copia de la landing al duplicar (plan 022 F6). | M | Antonio (aprobación) |
| 024 Tarjeta operativa de evento | Borrador | 0 de 11 con prueba; no hay una tarjeta operativa dedicada (solo tarjetas de lista del plan 015). | Aprobar y construir. | M | Antonio (aprobación) |
| 036 API pública v1 y app móvil | Borrador | 0 de 20; `routes/` solo tiene `web.php`, `author.php` y `console.php`: no hay rutas de API. | Aprobar y construir; dos entregables (API y app Expo). | L | Antonio (aprobación; ADR de la app) |

## Lectura rápida

- **Falta solo comprobar a mano** (sin código nuevo): 002, 006, 008, 009, 015 y 017. Es trabajo de unas horas en navegador y entorno real.
- **Estado desactualizado**: 012 (ya está construido) y 037, 022 y 033 (corregidos hoy).
- **Sin construir y esperando aprobación**: 010, 013, 019, 024 y 036.
- **Mayor riesgo abierto**: 014 (RLS sin activar en producción y ensayo de restauración sin hacer) y el almacenamiento de archivos (010 y 009).
- Los puntos de deuda técnica no se movieron en esta revisión: ninguna evidencia nueva cierra uno.
