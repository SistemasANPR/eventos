import { describe, expect, it } from 'vitest';

import { parseVideoUrl, videoEmbedUrl, videoWatchUrl } from '@/lib/video-embed';

describe('parseVideoUrl (CA-038-41)', () => {
    it.each([
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s', 'youtube', 'dQw4w9WgXcQ'],
        ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'youtube', 'dQw4w9WgXcQ'],
        ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
        ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
        ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'youtube', 'dQw4w9WgXcQ'],
        ['https://vimeo.com/123456789', 'vimeo', '123456789'],
        ['https://player.vimeo.com/video/123456789?h=abc', 'vimeo', '123456789'],
    ])('reconoce %s', (url, provider, id) => {
        expect(parseVideoUrl(url)).toEqual({ provider, id });
    });

    it.each([
        '',
        'hola',
        'http://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'javascript:alert(1)',
        'https://evil.test/watch?v=dQw4w9WgXcQ',
        'https://www.youtube.com.evil.test/watch?v=dQw4w9WgXcQ',
        'https://user:pass@www.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://www.youtube.com:8443/watch?v=dQw4w9WgXcQ',
        'https://www.youtube.com/watch?v=<script>',
        'https://youtu.be/abc',
        'https://www.youtube.com/@canal',
        'https://vimeo.com/channels/staffpicks',
        'https://vimeo.com/123456789/abcdef0123',
    ])('rechaza %s', (url) => {
        expect(parseVideoUrl(url)).toBeNull();
    });

    it('arma el marco siempre sin cookies y la dirección canónica', () => {
        expect(videoEmbedUrl({ provider: 'youtube', id: 'dQw4w9WgXcQ' })).toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0');
        expect(videoEmbedUrl({ provider: 'vimeo', id: '123456789' })).toBe('https://player.vimeo.com/video/123456789?dnt=1');
        expect(videoWatchUrl({ provider: 'youtube', id: 'dQw4w9WgXcQ' })).toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        expect(videoWatchUrl({ provider: 'vimeo', id: '123456789' })).toBe('https://vimeo.com/123456789');
    });
});
