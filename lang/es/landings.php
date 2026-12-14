<?php

declare(strict_types=1);

/*
 * Textos de la landing del evento (plan 022): errores de validación de los bloques, mensajes del
 * editor y etiquetas del panel. Las etiquetas fijas de la página pública viven en `public.php`.
 */
return [
    // Páginas públicas de patrocinadores y de hospedajes (plan 041): portada que trae la plantilla de cada una.
    'pages' => [
        'hide_directory' => 'Ocultar el directorio',
        'show_directory' => 'Mostrar el directorio',
        'directory_saved' => 'Directorio actualizado.',
        'edit_page' => 'Editar página',
        'view_page' => 'Ver página',
        'sponsors' => ['title' => 'Patrocinadores', 'subtitle' => 'Las organizaciones que hacen posible este evento.'],
        'lodgings' => ['title' => 'Hospedaje', 'subtitle' => 'Hoteles y alojamientos recomendados para tu estancia.'],
    ],
    'errors' => [
        'invalid' => 'El valor no es válido.',
        'required' => 'Este campo es obligatorio.',
        'unknown_field' => 'Este campo no lo admite el bloque.',
        'locale_not_offered' => 'El evento no ofrece este idioma.',
        'too_long' => 'No puede superar :max caracteres.',
        'too_many' => 'No puede tener más de :max elementos.',
        'too_many_blocks' => 'La landing no puede tener más de :max bloques.',
        'too_many_images' => 'La landing no puede usar más de :max imágenes.',
        'one_header' => 'La landing solo puede tener un encabezado y un pie.',
        'category_not_found' => 'La categoría no existe en este evento.',
        'too_many_categories' => 'La landing no puede tener más de :max bloques de categoría.',
        'sponsor_category_not_found' => 'La categoría de patrocinador no existe en este evento.',
        'sponsor_categories_required' => 'Elige al menos una categoría.',
        'too_many_sponsors_blocks' => 'La landing no puede tener más de :max bloques de patrocinadores.',
        'too_large' => 'El contenido de la landing no puede superar :max KB.',
        'block_type' => 'El tipo de bloque no es válido.',
        'anchor_taken' => 'Ese ancla ya la usa otro bloque o una sección de la página. Elige otra.',
        'url_https' => 'El enlace debe ser una dirección https externa.',
        'link' => 'El enlace debe ser una dirección https externa o un ancla de la página (por ejemplo #fechas).',
        'video_url' => 'Pega la dirección de un video de YouTube o de Vimeo (por ejemplo https://www.youtube.com/watch?v=... o https://vimeo.com/123456789).',
        'map_query' => 'Escribe la dirección o el nombre del lugar del mapa (hasta 200 caracteres, en una sola línea).',
        'version_image_missing' => 'Una imagen de esa versión ya no existe: no se puede restaurar.',
        'template_name' => 'Escribe un nombre de hasta :max caracteres.',
        'template_empty' => 'No hay nada que guardar: elige una sección o una landing con contenido.',
        'template_event_specific' => 'Esta plantilla no se puede guardar: incluye una categoría de propuesta o patrocinadores de categorías elegidas, que son propios de este evento.',
        'template_limit' => 'La organización ya tiene el máximo de :max plantillas. Elimina alguna para guardar otra.',
        'template_not_for_calls' => 'Las plantillas se guardan desde la landing del evento.',
        'template_gone' => 'La plantilla ya no existe.',
        'version_gone' => 'Esa versión ya no existe.',
        'image_not_found' => 'La imagen no existe en esta landing.',
        'image_limit' => 'La landing ya tiene :max imágenes; quita alguna antes de subir otra.',
        'image_in_use' => 'La imagen está en la versión publicada; quítala de los bloques y actualiza primero.',
        'nothing_to_discard' => 'La landing todavía no tiene versión publicada: no hay a qué volver.',
        'version_conflict' => 'La landing cambió desde que la abriste. Recarga el editor para ver la versión más reciente.',
    ],
    'editor' => [
        'navigation' => 'Diseñar landing',
        'title' => 'Landing de :name',
        'call_title' => 'Editor de :call · :name',
        'page_title' => 'Editor de :page · :name',
        'saved' => 'Borrador guardado.',
        'published' => 'Landing actualizada.',
        'discarded' => 'Cambios descartados.',
        'template_saved' => 'Plantilla guardada.',
        'template_deleted' => 'Plantilla eliminada.',
        'version_restored' => 'Versión restaurada como borrador. Revísala y publícala cuando quieras.',
        'image_uploaded' => 'Imagen subida.',
        'failed' => 'No se pudo guardar la landing.',
        'unavailable' => 'El editor no está disponible en esta compilación.',
    ],
];
