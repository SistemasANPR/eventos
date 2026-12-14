import type { PublicLandingBlock, PublicSiteFooterBlock, PublicSiteHeaderBlock } from '@/types/landing';
import type { ProgramNav, SeoMeta } from '@/types/program';
import type { PublicEvent, PublicOrganization } from '@/types/event';

export type DirectoryKind = 'sponsors' | 'lodgings';

/** Un patrocinador en el directorio público: solo campos públicos (plan 041, CA-041-5). */
export interface DirectorySponsor {
    id: string;
    name: string;
    category: string | null;
    categoryId: string | null;
    description: string | null;
    websiteUrl: string | null;
    logoUrl: string | null;
}

/** Un hospedaje en el directorio público: solo campos públicos (plan 041, CA-041-5). */
export interface DirectoryLodging {
    id: string;
    name: string;
    address: string | null;
    description: string | null;
    rate: string | null;
    stars: number | null;
    bookingUrl: string | null;
    websiteUrl: string | null;
    mapUrl: string | null;
    phone: string | null;
    email: string | null;
    logoUrl: string | null;
    imageUrl: string | null;
}

export interface DirectoryCategory {
    id: string;
    name: string;
}

export interface DirectoryData<T> {
    items: T[];
    categories: DirectoryCategory[];
    total: number;
    currentPage: number;
    lastPage: number;
    filters: { q: string; category: string | null };
    prevUrl: string | null;
    nextUrl: string | null;
    /** Dirección de la página sin filtros ni paginación: el formulario de búsqueda la usa. */
    actionUrl: string;
    /** Idioma pedido explícitamente con `?lang=`, para conservarlo al buscar. */
    language: string | null;
}

export interface DirectoryPageProps {
    kind: DirectoryKind;
    event: PublicEvent;
    organization: PublicOrganization;
    header: PublicSiteHeaderBlock;
    footer: PublicSiteFooterBlock;
    /** Bloques de la landing de la página, ya resueltos. */
    blocks: PublicLandingBlock[];
    /** Si el organizador apagó el directorio, solo se muestra la landing. */
    showDirectory: boolean;
    directory: DirectoryData<DirectorySponsor> | DirectoryData<DirectoryLodging>;
    nav: ProgramNav;
    seo: SeoMeta & {
        title: string;
        description: string | null;
        noindex: boolean;
    };
    privacyUrl: string | null;
}
