import { canPasteStyle, copyStyle, hasStyles, pasteStyle } from '@/lib/landing-styles';
import type { DraftButtonBlock, LandingBlockDraft } from '@/types/landing';

const button = (id: string, variant: 'primary' | 'secondary', label: string): DraftButtonBlock => ({
    id,
    type: 'button',
    label: { es: label },
    url: 'https://example.org',
    newTab: 'off',
    variant,
    size: 'md',
    sizeTablet: 'inherit',
    sizeMobile: 'inherit',
    align: 'start',
    alignTablet: 'inherit',
    alignMobile: 'inherit',
    fullWidth: 'off',
    marginTop: '0',
    marginBottom: '0',
    hideMobile: 'off',
    hideTablet: 'off',
    hideDesktop: 'off',
});

describe('copy and paste styles (plan 038, F3)', () => {
    it('CA-038-25: pasting styles copies only the look of a block of the same type, never its text or link', () => {
        const source: LandingBlockDraft = {
            ...button('a', 'secondary', 'Origen'),
            size: 'lg',
            fullWidth: 'on',
            newTab: 'on',
            url: 'https://source.test',
        };
        const target = button('b', 'primary', 'Destino');

        const pasted = pasteStyle(target, copyStyle(source));

        expect(pasted).toMatchObject({
            id: 'b',
            variant: 'secondary',
            size: 'lg',
            fullWidth: 'on',
            url: 'https://example.org',
            newTab: 'off',
        });
        expect(pasted.type === 'button' ? pasted.label : null).toEqual({ es: 'Destino' });
        // El bloque original no se muta.
        expect(target).toMatchObject({ variant: 'primary', size: 'md' });
    });

    it('CA-038-25: styles of one type are not pasted into another type', () => {
        const spacer: LandingBlockDraft = { id: 's', type: 'spacer', size: 'lg' };
        const clipboard = copyStyle(button('a', 'secondary', 'Origen'));

        expect(canPasteStyle(clipboard, spacer)).toBe(false);
        expect(pasteStyle(spacer, clipboard)).toBe(spacer);
        expect(canPasteStyle(null, spacer)).toBe(false);
    });

    it('CA-038-25: a type without styles to copy gives nothing, and a container copies its layout', () => {
        expect(hasStyles('faq')).toBe(false);
        expect(hasStyles('columns')).toBe(true);
        expect(copyStyle({ id: 'f', type: 'faq', title: { es: '' }, items: [] })).toBeNull();

        const container: LandingBlockDraft = {
            id: 'k',
            type: 'columns',
            ratio: '33-67',
            valign: 'center',
            gap: 'lg',
            layout: 'grid',
            justify: 'start',
            columns: [{ id: 'c', blocks: [] }],
        };

        expect(copyStyle(container)).toEqual({ type: 'columns', values: { ratio: '33-67', valign: 'center', gap: 'lg' } });
    });
});
