<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Qué imagen del programa se sube (plan 021, DA-11): la fotografía de un ponente, la imagen de
 * una actividad o su icono. Cada tipo fija su tope de tamaño y el directorio donde se guarda.
 */
enum ProgramImageType: string
{
    case Photo = 'photo';
    case Image = 'image';
    case Icon = 'icon';
    /** Imagen de la landing del evento (plan 022, DA-7): mismas reglas que la de una actividad. */
    case Landing = 'landing';
    /** Logotipo del evento (plan 027, DA-2): PNG, JPEG o WebP de hasta 2 MB; sin SVG. */
    case EventLogo = 'event_logo';
    /** Logotipo de un patrocinador (plan 030, DA-3): PNG, JPEG o WebP de hasta 2 MB; sin SVG. */
    case SponsorLogo = 'sponsor_logo';
    /** Imagen de la galería de un hospedaje (plan 030, DA-5): PNG, JPEG o WebP de hasta 2 MB; sin SVG. */
    case LodgingImage = 'lodging_image';
    /** Imagen de la galería de un patrocinador (plan 040, F1): PNG, JPEG o WebP de hasta 2 MB; sin SVG. */
    case SponsorImage = 'sponsor_image';
    /** Logotipo de un hospedaje (plan 040, F2): PNG, JPEG o WebP de hasta 2 MB; sin SVG. */
    case LodgingLogo = 'lodging_logo';

    /** Fotografía, imagen y landing hasta 5 MB; logotipo e imagen de hospedaje hasta 2 MB; icono hasta 256 KB. */
    public function maxBytes(): int
    {
        return match ($this) {
            self::Photo, self::Image, self::Landing => 5 * 1024 * 1024,
            self::EventLogo, self::SponsorLogo, self::LodgingImage, self::SponsorImage, self::LodgingLogo => 2 * 1024 * 1024,
            self::Icon => 256 * 1024,
        };
    }

    public function maxSizeLabel(): string
    {
        return match ($this) {
            self::Photo, self::Image, self::Landing => '5 MB',
            self::EventLogo, self::SponsorLogo, self::LodgingImage, self::SponsorImage, self::LodgingLogo => '2 MB',
            self::Icon => '256 KB',
        };
    }
}
