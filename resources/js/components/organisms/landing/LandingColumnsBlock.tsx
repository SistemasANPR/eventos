import type { ReactNode } from 'react';

import { cn } from '@/lib/utils';
import type { LandingColumnRatio, LandingGap, PublicColumn, PublicColumnsBlock, PublicLandingBlock } from '@/types/landing';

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
export function columnsGridClass(block: Pick<PublicColumnsBlock, 'ratio' | 'valign' | 'gap'> & { columns: readonly unknown[] }): string {
    return cn(
        'grid grid-cols-1',
        columnsTemplate(block.columns.length, block.ratio),
        GAP_CLASSES[block.gap],
        block.valign === 'center' ? 'items-center' : 'items-start',
    );
}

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
                <ColumnContent key={position} column={column} renderChild={renderChild} />
            ))}
        </div>
    );
}

function ColumnContent({ column, renderChild }: { column: PublicColumn; renderChild: (child: PublicLandingBlock) => ReactNode }) {
    return (
        <div className={cn(COLUMN_STACK_CLASS, column.blocks.length === 0 && 'hidden sm:block')}>
            {column.blocks.map((child) => (
                <div key={child.id}>{renderChild(child)}</div>
            ))}
        </div>
    );
}
