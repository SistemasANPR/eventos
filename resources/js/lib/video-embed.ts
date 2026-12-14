/**
 * Reconocimiento de una dirección de video de YouTube o Vimeo (plan 038, F5, DA-11) para la vista previa del editor. Es un espejo de
 * `App\Support\Landings\VideoEmbed` (el servidor es quien decide al guardar y al mostrar): mismas direcciones, mismo marco sin cookies.
 */
export type VideoProvider = 'youtube' | 'vimeo';

export interface ParsedVideo {
    provider: VideoProvider;
    id: string;
}

const YOUTUBE_HOSTS = [
    'youtube.com',
    'www.youtube.com',
    'm.youtube.com',
    'music.youtube.com',
    'youtube-nocookie.com',
    'www.youtube-nocookie.com',
];
const VIMEO_HOSTS = ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'];
const YOUTUBE_ID = /^[A-Za-z0-9_-]{11}$/;

/** `true` si el texto trae caracteres de control (0 a 31 y 127), que ninguna dirección válida lleva. */
function hasControlCharacter(value: string): boolean {
    return [...value].some((character) => {
        const code = character.charCodeAt(0);

        return code < 32 || code === 127;
    });
}

function youtube(id: string): ParsedVideo | null {
    return YOUTUBE_ID.test(id) ? { provider: 'youtube', id } : null;
}

/** El proveedor y el identificador de una dirección de video, o `null` si no es de un video de YouTube o Vimeo. */
export function parseVideoUrl(input: string): ParsedVideo | null {
    const value = input.trim();

    if (value === '' || value.length > 2048 || /\s/.test(value) || hasControlCharacter(value)) {
        return null;
    }

    let url: URL;

    try {
        url = new URL(value);
    } catch {
        return null;
    }

    if (url.protocol !== 'https:' || url.username !== '' || url.password !== '' || url.port !== '') {
        return null;
    }

    const host = url.hostname.toLowerCase();
    const path = url.pathname;

    if (host === 'youtu.be') {
        return youtube(path.replace(/^\/+|\/+$/g, ''));
    }

    if (YOUTUBE_HOSTS.includes(host)) {
        if (path === '/watch') {
            return youtube(url.searchParams.get('v') ?? '');
        }

        const match = /^\/(?:embed|shorts|live|v)\/([^/]+)\/?$/.exec(path);

        return match?.[1] === undefined ? null : youtube(match[1]);
    }

    if (VIMEO_HOSTS.includes(host)) {
        const match = /^\/(?:video\/)?(\d{5,12})\/?$/.exec(path);

        return match?.[1] === undefined ? null : { provider: 'vimeo', id: match[1] };
    }

    return null;
}

/** El marco siempre sin cookies: YouTube en su dominio `youtube-nocookie.com` y Vimeo con `dnt=1`. */
export function videoEmbedUrl(video: ParsedVideo): string {
    return video.provider === 'vimeo'
        ? `https://player.vimeo.com/video/${video.id}?dnt=1`
        : `https://www.youtube-nocookie.com/embed/${video.id}?rel=0`;
}

/** La dirección canónica del video. */
export function videoWatchUrl(video: ParsedVideo): string {
    return video.provider === 'vimeo' ? `https://vimeo.com/${video.id}` : `https://www.youtube.com/watch?v=${video.id}`;
}
