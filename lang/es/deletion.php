<?php

declare(strict_types=1);

return [
    'actions' => [
        'delete' => 'Eliminar',
        'confirm' => 'Eliminar definitivamente',
        'delete_selected' => 'Eliminar seleccionadas',
    ],

    // «Escribe «Congreso 2027» para confirmar»: el texto exacto que se pide.
    'confirm_label' => 'Escribe «:text» para confirmar',
    'confirm_help' => 'Esta acción no se puede deshacer.',

    // Enumera lo que se borra: «12 propuestas, 31 participantes y 45 archivos».
    'and' => 'y',
    'nothing' => 'ningún otro dato',

    'event' => [
        'heading' => 'Eliminar evento',
        'warning' => 'Vas a eliminar este evento para siempre, con todo lo que contiene: :counts. También se borran sus archivos y imágenes. Si solo quieres que deje de verse, archívalo: eliminar no se puede deshacer.',
        'notice_blocked' => 'Este evento tiene :count aviso(s) de privacidad publicado(s). Es evidencia legal que no se puede borrar, así que el evento no se puede eliminar. Archívalo en su lugar.',
        'done' => 'Evento eliminado.',
    ],

    'call' => [
        'heading' => 'Eliminar convocatoria',
        'warning' => 'Vas a eliminar esta convocatoria para siempre, con todo lo suyo: :counts. También se borran los archivos de sus propuestas. Los formularios, ejes y categorías del evento se conservan. Si solo quieres dejar de recibir propuestas, ciérrala: eliminar no se puede deshacer.',
        'done' => 'Convocatoria eliminada.',
    ],

    'submission' => [
        'heading' => 'Eliminar propuesta',
        'warning' => 'Vas a eliminar esta propuesta para siempre, con todo lo suyo: :counts. También se borran sus archivos. Esta acción no se puede deshacer.',
        'done' => 'Propuesta eliminada.',
    ],

    'submissions' => [
        'heading' => 'Eliminar propuestas seleccionadas',
        'warning' => 'Vas a eliminar para siempre las propuestas seleccionadas, con todo lo suyo: :counts. También se borran sus archivos. Esta acción no se puede deshacer.',
        'confirm_word' => 'Escribe «:text» (en mayúsculas) para confirmar',
        'done' => 'Propuestas eliminadas.',
    ],

    // Una clave por tipo de dato que se borra; la advertencia las junta con su cantidad.
    'counts' => [
        'submissions' => '{1} :count propuesta|[2,*] :count propuestas',
        'participants' => '{1} :count participante|[2,*] :count participantes',
        'files' => '{1} :count archivo|[2,*] :count archivos',
        'assignments' => '{1} :count asignación de evaluador|[2,*] :count asignaciones de evaluadores',
        'reviews' => '{1} :count evaluación|[2,*] :count evaluaciones',
        'status_changes' => '{1} :count cambio de estado|[2,*] :count cambios de estado',
        'calls' => '{1} :count convocatoria|[2,*] :count convocatorias',
        'landings' => '{1} :count landing|[2,*] :count landings',
        'speakers' => '{1} :count ponente|[2,*] :count ponentes',
        'activities' => '{1} :count actividad|[2,*] :count actividades',
        'lodgings' => '{1} :count hospedaje|[2,*] :count hospedajes',
        'sponsors' => '{1} :count patrocinador|[2,*] :count patrocinadores',
    ],

    'errors' => [
        'confirmation' => 'El texto no coincide. Escribe «:expected» tal cual para confirmar.',
        'too_many' => 'Solo se pueden eliminar hasta :max propuestas a la vez.',
        'published_notice' => 'El evento tiene un aviso de privacidad publicado, que es evidencia legal y no se puede borrar. Archívalo en lugar de eliminarlo.',
    ],
];
