/**
 * El enlace de respaldo «Ver en Google Maps» para la vista previa del editor (plan 038, F5, DA-3). Es un espejo de
 * `App\Support\Landings\MapEmbed::linkUrl()`: el servidor es quien arma el marco y el enlace de la página publicada. La clave de la
 * Embed API nunca llega al editor: este módulo no la conoce.
 */
export function mapLinkUrl(query: string): string {
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query.trim())}`;
}
