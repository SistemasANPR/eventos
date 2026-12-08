# feat: eliminar versiones del aviso de privacidad de un evento

- **Fecha:** 2026-12-08
- **Estado:** Aprobado (Gabriel, 2026-12-08, por delegación de Antonio; pidió «que el aviso de privacidad se pueda quitar del evento o eliminar»)
- **Esfuerzo:** S
- **Deuda relacionada:** cierra DA-5 del plan 037

## 1. Objetivo y alcance

Hoy ninguna versión del aviso se puede borrar (un borrador se edita; uno publicado lo impide un disparador de la base) y un evento con aviso publicado no se puede eliminar. Gabriel pidió poder quitarlo.

**Dentro:** acción «Eliminar» en la pestaña «Aviso de privacidad» del evento; borrador siempre; versión publicada solo si ninguna propuesta la aceptó; solo `org_admin`; el disparador de la base sigue prohibiendo **modificar** una versión publicada pero permite borrarla; eliminar un evento ya borra también sus avisos publicados.

**Fuera:** borrar el consentimiento guardado en propuestas (sigue siendo evidencia); cambios al flujo de publicar.

## 2. Reglas

- Borrador: se elimina siempre.
- Publicada: se elimina solo si **ninguna** propuesta (ni borrada lógicamente) guarda esa versión (`submissions.privacy_notice_version_id`; además la clave foránea `restrictOnDelete` lo garantiza en la base).
- La **única** versión publicada de un evento con alguna convocatoria que no sea borrador no se elimina: se publica otra en su lugar.
- Sin ninguna versión publicada y sin convocatorias en uso, el evento queda sin aviso y debe publicar uno antes de abrir una convocatoria (regla existente de `PublishCall`).
- Auditoría `privacy_notice_deleted` con identificadores y versión, sin el texto.

## 3. Criterios de aceptación

- **CA-039-1:** *Dado* un borrador, *cuando* un administrador lo elimina, *entonces* desaparece.
- **CA-039-2:** *Dado* una versión publicada que nadie aceptó, *cuando* se elimina, *entonces* desaparece y las demás versiones quedan.
- **CA-039-3:** *Dado* una versión aceptada por una propuesta, *cuando* se intenta eliminar, *entonces* se rechaza con una explicación y no se borra.
- **CA-039-4:** *Dado* la única versión publicada de un evento con una convocatoria no borrador, *cuando* se intenta eliminar, *entonces* se rechaza; con solo convocatorias en borrador o ninguna, se elimina.
- **CA-039-5:** *Dado* un organizador o un administrador de otra organización, *cuando* intenta eliminar, *entonces* se deniega.
- **CA-039-6:** *Dado* la base de datos, *cuando* se borra una versión publicada sin propuestas se permite; modificarla sigue prohibido.
- **CA-039-7:** *Dado* un borrado, *cuando* se consulta la auditoría, *entonces* hay una entrada con identificadores y versión, sin texto.
- **CA-039-8:** *Dado* un evento con aviso publicado, *cuando* se elimina el evento, *entonces* se borra con sus avisos (plan 037, CA-037-8 reemplazado).
- **CA-039-9:** *Dado* el panel, *cuando* un administrador elimina un borrador desde la pestaña «Aviso de privacidad», *entonces* desaparece de la lista.

## 4. Datos

Migración `2026_12_08_100000` reemplaza la función del disparador (reversible) y `2026_12_08_100100` resiembra roles con `privacy_notices.delete` (solo `org_admin`).

## 5. Registro de avance

| Fase | Commit | Fecha | Notas |
|---|---|---|---|
| F0 | pendiente de commit | 2026-12-08 | Action, Policy, permiso, migraciones, acción del panel, `EventEraser`/`DeleteEvent`, pruebas. |
