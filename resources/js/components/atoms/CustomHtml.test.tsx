import { render } from '@testing-library/react';

import { CustomHtml } from '@/components/atoms/CustomHtml';

describe('CustomHtml (plan 038, F4)', () => {
    it('CA-038-10: keeps layout tags, safe classes, https links and https images', () => {
        const { container } = render(
            <CustomHtml html='<section class="lwc-a lwc-b"><h2>Título</h2><p>Texto <a href="https://example.test/x">enlace</a></p><img src="https://example.test/a.png" alt="Foto" width="40"></section>' />,
        );

        expect(container.querySelector('section.lwc-a.lwc-b h2')?.textContent).toBe('Título');
        expect(container.querySelector('a')?.getAttribute('href')).toBe('https://example.test/x');
        expect(container.querySelector('a')?.getAttribute('rel')).toBe('noopener noreferrer nofollow');
        expect(container.querySelector('img')?.getAttribute('src')).toBe('https://example.test/a.png');
        expect(container.querySelector('img')?.getAttribute('width')).toBe('40');
    });

    it('CA-038-10: drops scripts, frames, forms, handlers, inline styles and unsafe links or images, even if the server missed them', () => {
        const { container } = render(
            <CustomHtml
                html={
                    '<div onclick="alert(1)" style="position:fixed" id="x"><script>alert(1)</script><iframe src="https://e.test"></iframe><form><input></form>' +
                    '<a href="javascript:alert(1)">mala</a><a href="/admin">relativa</a><img src="http://e.test/a.png"><img src="data:image/png;base64,AAA" onerror="alert(1)"><p class="a&quot; onclick=&quot;x b">ok</p></div>'
                }
            />,
        );
        const html = container.innerHTML;

        expect(html).not.toContain('<script');
        expect(html).not.toContain('<iframe');
        expect(html).not.toContain('<form');
        expect(html).not.toContain('<input');
        expect(html).not.toContain('onclick');
        expect(html).not.toContain('onerror');
        expect(html).not.toContain('style=');
        expect(html).not.toContain('id="x"');
        expect(html).not.toContain('javascript:');
        expect(html).not.toContain('href="/admin"');
        expect(container.querySelector('img')).toBeNull();
        expect(container.querySelector('p')?.className).toBe('b');
        expect(container.textContent).toContain('mala');
        expect(container.textContent).not.toContain('alert(1)');
    });
});
