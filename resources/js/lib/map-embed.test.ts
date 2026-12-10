import { describe, expect, it } from 'vitest';

import { mapLinkUrl } from '@/lib/map-embed';

describe('mapLinkUrl (CA-038-42)', () => {
    it('codifica la dirección y no necesita clave', () => {
        expect(mapLinkUrl('Parque Central, Mazatlán')).toBe(
            'https://www.google.com/maps/search/?api=1&query=Parque%20Central%2C%20Mazatl%C3%A1n',
        );
    });

    it('no deja que el texto agregue parámetros ni cambie el servidor', () => {
        const url = mapLinkUrl('x&key=evil#frag');

        expect(url.startsWith('https://www.google.com/maps/search/?api=1&query=')).toBe(true);
        expect(url).not.toContain('&key=');
        expect(url).not.toContain('#');
    });
});
