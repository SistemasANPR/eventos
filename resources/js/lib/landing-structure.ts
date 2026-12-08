import { isChromeBlock } from '@/lib/landing-blocks';
import { blockLabelKey } from '@/lib/landing-draft';
import type { Translate } from '@/lib/translate';
import type { ColumnChild, DraftColumnsBlock, LandingBlockDraft, LocalizedText } from '@/types/landing';

/** Una fila del navegador de estructura: una sección, una de sus columnas o un widget, con su nombre descriptivo. */
export type StructureRow =
    | {
          kind: 'section';
          id: string;
          block: LandingBlockDraft;
          depth: 0;
          label: string;
          isRenamable: boolean;
      }
    | { kind: 'column'; id: string; depth: 1; label: string }
    | {
          kind: 'widget';
          id: string;
          block: LandingBlockDraft;
          depth: 2;
          label: string;
      };

/** El texto de un campo por idioma: el del idioma de la vista, con respaldo al base y, si no, al primero que no esté vacío. */
export function localizedText(value: LocalizedText | undefined, locale: string, defaultLocale: string): string {
    if (value === undefined) {
        return '';
    }

    const preferred = [value[locale], value[defaultLocale], ...Object.values(value)].find((text) => text !== undefined && text.trim() !== '');

    return preferred?.trim() ?? '';
}

/** Nombre de una columna según cuántas hay: «Columna principal», «izquierda»/«derecha», con tres también «central», y con cuatro por número. */
function columnLabel(position: number, total: number, t: Translate): string {
    if (total === 1) {
        return t('landing_editor.structure.column.single');
    }

    if (total === 2) {
        return t(position === 0 ? 'landing_editor.structure.column.left' : 'landing_editor.structure.column.right');
    }

    if (total === 3) {
        return t(
            ['left', 'center', 'right'].map((side) => `landing_editor.structure.column.${side}`)[position] ?? 'landing_editor.structure.column.left',
        );
    }

    return t('landing_editor.structure.column.number', {
        number: String(position + 1),
    });
}

/** Nombre descriptivo de un widget: su tipo y, donde el contenido lo da (un botón), su texto. */
export function widgetLabel(block: LandingBlockDraft, t: Translate, locale: string, defaultLocale: string): string {
    const name = t(blockLabelKey(block.type));

    if (block.type === 'button') {
        const text = localizedText(block.label, locale, defaultLocale);

        return text === '' ? name : `${name}: ${text}`;
    }

    return name;
}

/**
 * Los widgets de una columna para el navegador. Un contenedor guardado DENTRO de la columna (landings anteriores a la simplificación,
 * que el editor ya no crea) no aparece como capa propia: se muestran sus widgets en la misma columna, para que no haya capas
 * técnicas. Nada se pierde: el contenedor sigue en los datos y se puede seleccionar en el lienzo.
 */
function widgetsOf(children: readonly ColumnChild[]): LandingBlockDraft[] {
    return children.flatMap((child) => (child.type === 'columns' ? child.columns.flatMap((column) => widgetsOf(column.blocks)) : [child]));
}

/** Nombre de una sección: el que le dio el organizador o «Sección N»; las demás secciones llevan el nombre de su tipo («Sección: Preguntas frecuentes»). */
export function sectionLabel(block: LandingBlockDraft, position: number, t: Translate, locale: string, defaultLocale: string): string {
    if (isChromeBlock(block)) {
        return t(blockLabelKey(block.type));
    }

    if (block.type === 'columns') {
        const custom = localizedText(block.name, locale, defaultLocale);

        return custom === ''
            ? t('landing_editor.structure.section_number', {
                  number: String(position + 1),
              })
            : t('landing_editor.structure.section', { name: custom });
    }

    return t('landing_editor.structure.section', {
        name: t(blockLabelKey(block.type)),
    });
}

/**
 * El árbol de la landing como filas descriptivas: Sección → Columna → Widget (sin capas técnicas). Usar en: `LayersPanel`.
 * `position` de una sección cuenta solo las que no son el encabezado ni el pie fijos.
 */
export function structureRows(blocks: readonly LandingBlockDraft[], t: Translate, locale: string, defaultLocale: string): StructureRow[] {
    let sectionNumber = 0;

    return blocks.flatMap((block): StructureRow[] => {
        const position = isChromeBlock(block) ? 0 : sectionNumber++;
        const section: StructureRow = {
            kind: 'section',
            id: block.id,
            block,
            depth: 0,
            label: sectionLabel(block, position, t, locale, defaultLocale),
            isRenamable: block.type === 'columns',
        };

        if (block.type !== 'columns') {
            return [section];
        }

        return [section, ...columnRows(block, t, locale, defaultLocale)];
    });
}

function columnRows(block: DraftColumnsBlock, t: Translate, locale: string, defaultLocale: string): StructureRow[] {
    return block.columns.flatMap((column, position): StructureRow[] => [
        {
            kind: 'column',
            id: column.id,
            depth: 1,
            label: columnLabel(position, block.columns.length, t),
        },
        ...widgetsOf(column.blocks).map((widget): StructureRow => ({
            kind: 'widget',
            id: widget.id,
            block: widget,
            depth: 2,
            label: widgetLabel(widget, t, locale, defaultLocale),
        })),
    ]);
}
