<?php

declare(strict_types=1);

namespace App\Support\Landings;

/**
 * Mapa de la landing (plan 038, F5, DA-3): Google Maps Embed API con la clave propia de la organización de la plataforma
 * (`GOOGLE_MAPS_EMBED_KEY`, leída por `config/services.php`).
 *
 * El marco y el enlace de respaldo se arman aquí, desde la dirección (un texto) y un zoom de lista cerrada; lo que escribió el
 * organizador solo viaja como el valor codificado del parámetro `q`, nunca como parte del servidor ni de la ruta. Sin clave no
 * hay marco: la página muestra el enlace «Ver en Google Maps», que no necesita clave. La clave no se guarda en el borrador ni en
 * la landing publicada: se lee de la configuración al mostrar la página. Es una clave de navegador y se restringe en Google Cloud
 * por referente HTTP y por API (`docs/operacion.md`); el servidor nunca la inventa ni la registra.
 */
final class MapEmbed
{
    /** Longitud máxima de la dirección o consulta que guarda el bloque. */
    public const MAX_QUERY_LENGTH = 200;

    /** Zoom del mapa (de lista cerrada) y el que se usa por defecto. */
    public const ZOOMS = ['10', '12', '14', '16', '18'];

    public const DEFAULT_ZOOM = '14';

    /** La clave de la Embed API, o `null` si no está configurada. */
    public static function key(): ?string
    {
        $key = config('services.google_maps.embed_key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    public static function isConfigured(): bool
    {
        return self::key() !== null;
    }

    /** La dirección del marco (Maps Embed API, modo «place»). */
    public static function embedUrl(string $query, string $zoom, string $key): string
    {
        return 'https://www.google.com/maps/embed/v1/place?'.http_build_query([
            'key' => $key,
            'q' => $query,
            'zoom' => in_array($zoom, self::ZOOMS, true) ? $zoom : self::DEFAULT_ZOOM,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** El enlace de respaldo: abre la búsqueda en Google Maps; no necesita clave. */
    public static function linkUrl(string $query): string
    {
        return 'https://www.google.com/maps/search/?'.http_build_query(['api' => '1', 'query' => $query], '', '&', PHP_QUERY_RFC3986);
    }
}
