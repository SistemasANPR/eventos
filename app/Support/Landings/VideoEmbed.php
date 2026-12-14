<?php

declare(strict_types=1);

namespace App\Support\Landings;

/**
 * Video incrustado de la landing (plan 038, F5, DA-11): solo YouTube y Vimeo, siempre en su modo sin cookies.
 *
 * Lo que el organizador pega es una dirección; el servidor la reconoce, se queda con el proveedor y el identificador del video y
 * descarta todo lo demás (parámetros, hora de inicio, listas, credenciales). El marco que se pinta se construye aquí, desde esos dos
 * datos, nunca desde el texto que escribió la persona: no hay forma de colar otro servidor, otro esquema ni otros parámetros.
 *
 * `FRAME_HOSTS` es la lista cerrada de servidores que la página pública podría necesitar en `frame-src` el día que exista una CSP
 * (hoy el sitio no envía `Content-Security-Policy`, `docs/seguridad.md` §7); una prueba la mantiene sincronizada con lo que esta clase genera.
 */
final class VideoEmbed
{
    public const PROVIDER_YOUTUBE = 'youtube';

    public const PROVIDER_VIMEO = 'vimeo';

    /** Servidores desde donde la landing incrusta marcos (videos y mapas); la CSP futura debe permitir solo estos en `frame-src`. */
    public const FRAME_HOSTS = ['www.youtube-nocookie.com', 'player.vimeo.com', 'www.google.com'];

    /** Los `www.`, `m.` y el propio dominio de cada proveedor. */
    private const YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];

    private const VIMEO_HOSTS = ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'];

    /**
     * El proveedor y el identificador de una dirección de video, o `null` si no es de un video de YouTube o Vimeo.
     *
     * @return array{provider: string, id: string}|null
     */
    public static function parse(string $url): ?array
    {
        $url = trim($url);

        if ($url === '' || strlen($url) > 2048 || preg_match('/[\s\x00-\x1F\x7F]/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || isset($parts['user'], $parts['pass']) || isset($parts['port'])) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);

        if ($host === 'youtu.be') {
            return self::youtube(trim($path, '/'));
        }

        if (in_array($host, self::YOUTUBE_HOSTS, true)) {
            if ($path === '/watch') {
                return self::youtube(is_string($query['v'] ?? null) ? $query['v'] : '');
            }

            if (preg_match('#^/(?:embed|shorts|live|v)/([^/]+)/?$#', $path, $match) === 1) {
                return self::youtube($match[1]);
            }

            return null;
        }

        if (in_array($host, self::VIMEO_HOSTS, true)) {
            if (preg_match('#^/(?:video/)?(\d{5,12})/?$#', $path, $match) === 1) {
                return ['provider' => self::PROVIDER_VIMEO, 'id' => $match[1]];
            }

            // Un video no listado lleva además una clave (`vimeo.com/123456789/abcdef0123`); sin ella el embed no abre, y no la guardamos.
            return null;
        }

        return null;
    }

    /**
     * La dirección canónica del video para guardar en el borrador y para el enlace de respaldo.
     *
     * @param  array{provider: string, id: string}  $video
     */
    public static function watchUrl(array $video): string
    {
        return $video['provider'] === self::PROVIDER_VIMEO
            ? 'https://vimeo.com/'.$video['id']
            : 'https://www.youtube.com/watch?v='.$video['id'];
    }

    /**
     * La dirección del marco, siempre sin cookies de seguimiento: YouTube en su dominio `youtube-nocookie.com` y Vimeo con `dnt=1`.
     *
     * @param  array{provider: string, id: string}  $video
     */
    public static function embedUrl(array $video): string
    {
        return $video['provider'] === self::PROVIDER_VIMEO
            ? 'https://player.vimeo.com/video/'.$video['id'].'?dnt=1'
            : 'https://www.youtube-nocookie.com/embed/'.$video['id'].'?rel=0';
    }

    /** @return array{provider: string, id: string}|null */
    private static function youtube(string $id): ?array
    {
        return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1 ? ['provider' => self::PROVIDER_YOUTUBE, 'id' => $id] : null;
    }
}
