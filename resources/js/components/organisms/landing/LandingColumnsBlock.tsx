import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';
import type { LandingColumnRatio, LandingGap, LandingJustify, PublicColumn, PublicColumnsBlock, PublicLandingBlock } from '@/types/landing';

interface LandingColumnsBlockProps {
    block: PublicColumnsBlock;
    /** Dibuja un bloque que va dentro de una columna: lo aporta `LandingRenderer`, que conoce el idioma, `t` y la convocatoria. */
    renderChild: (child: PublicLandingBlock) => ReactNode;
}

const RATIO_CLASSES: Record<LandingColumnRatio, string> = {
    '50-50': 'sm:grid-cols-2',
    '33-67': 'sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]',
    '67-33': 'sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]',
};

const GAP_CLASSES: Record<LandingGap, string> = {
    sm: 'gap-4',
    md: 'gap-6',
    lg: 'gap-10',
};

const JUSTIFY_CLASSES: Record<LandingJustify, string> = {
    start: 'sm:justify-start',
    center: 'sm:justify-center',
    end: 'sm:justify-end',
    between: 'sm:justify-between',
};

/** Columnas desde `sm` según cuántas hay: la relación de anchos solo cuenta con dos; cuatro bajan a dos por fila hasta `lg`. */
function columnsTemplate(count: number, ratio: LandingColumnRatio): string {
    switch (count) {
        case 1:
            return 'grid-cols-1';
        case 2:
            return RATIO_CLASSES[ratio];
        case 3:
            return 'sm:grid-cols-3';
        default:
            return 'sm:grid-cols-2 lg:grid-cols-4';
    }
}

/**
 * Clases de la rejilla del contenedor «Columnas»: una sola columna en móvil (375 px) y, desde `sm`, las que eligió el organizador
 * (1 a 4), con la relación de anchos (solo con dos), la alineación vertical y el espacio. Las comparten la página pública y el
 * lienzo del editor.
 */
export function columnsGridClass(
    block: Pick<PublicColumnsBlock, 'ratio' | 'valign' | 'gap' | 'layout' | 'justify'> & { columns: readonly unknown[] },
): string {
    const align = block.valign === 'center' ? 'items-center' : 'items-start';

    // Flexible (plan 038, F4): una columna en móvil y, desde `sm`, en fila; las columnas se reparten el ancho y saltan de línea.
    if (block.layout === 'flex') {
        return cn('flex flex-col sm:flex-row sm:flex-wrap', GAP_CLASSES[block.gap], JUSTIFY_CLASSES[block.justify], align);
    }

    return cn('grid grid-cols-1', columnsTemplate(block.columns.length, block.ratio), GAP_CLASSES[block.gap], align);
}

/** Clases de una columna de un contenedor flexible: crece desde un ancho mínimo y salta de línea cuando no cabe. */
export const FLEX_COLUMN_CLASS = 'sm:min-w-56 sm:flex-1 sm:basis-56';

/** Clases de una columna: sus bloques apilados. */
export const COLUMN_STACK_CLASS = 'flex min-w-0 flex-col gap-6';

/**
 * Contenedor de 1 a 4 columnas con los bloques que se les agregaron, que se apilan en móvil. Una columna sin bloques no deja marcas ni espacio
 * visible: en móvil se oculta y en escritorio solo conserva su ancho; sin bloques en ninguna, no se dibuja nada.
 * Usar en: `LandingRenderer`.
 */
export function LandingColumnsBlock({ block, renderChild }: LandingColumnsBlockProps) {
    if (block.columns.every((column) => column.blocks.length === 0)) {
        return null;
    }

    return (
        <div className={columnsGridClass(block)}>
            {block.columns.map((column, position) => (
                <ColumnContent key={position} column={column} renderChild={renderChild} isFlex={block.layout === 'flex'} />
            ))}
        </div>
    );
}

function ColumnContent({
    column,
    renderChild,
    isFlex,
}: {
    column: PublicColumn;
    renderChild: (child: PublicLandingBlock) => ReactNode;
    isFlex: boolean;
}) {
    return (
        <div className={cn(COLUMN_STACK_CLASS, isFlex && FLEX_COLUMN_CLASS, column.blocks.length === 0 && 'hidden sm:block')}>
            {column.blocks.map((child) => (
                <div key={child.id}>{renderChild(child)}</div>
            ))}
        </div>
    );
}
