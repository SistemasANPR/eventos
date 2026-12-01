import { isHttpsUrl } from '@/lib/html-edit';

/**
 * ¿Es un enlace válido del encabezado o del pie? Una dirección `https` o, si `allowAnchor`, un ancla de la misma página
 * (`#fechas`). Es lo mismo que exige el servidor (`LandingBlockRules`); aquí solo evita ofrecer lo que se va a rechazar.
 */
export function isSiteLink(value: string, allowAnchor: boolean): boolean {
    const trimmed = value.trim();

    if (allowAnchor && /^#[A-Za-z0-9_-]{1,60}$/.test(trimmed)) {
        return true;
    }

    return isHttpsUrl(trimmed);
}
