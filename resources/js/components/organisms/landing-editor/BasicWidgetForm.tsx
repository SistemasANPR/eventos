import type { ReactNode } from 'react';

import { ChoiceField } from '@/components/molecules/ChoiceField';
import { DeviceChoiceField } from '@/components/molecules/DeviceChoiceField';
import { ImageField } from '@/components/molecules/ImageField';
import { LocalizedField } from '@/components/molecules/LocalizedField';
import { SettingsTabs } from '@/components/molecules/SettingsTabs';
import type { Viewport } from '@/components/molecules/ViewportFrame';
import { WidgetAdvancedFields } from '@/components/molecules/WidgetAdvancedFields';
import { withDeviceValue } from '@/lib/landing-device';
import { LANDING_ICON_NAMES } from '@/lib/landing-widgets';
import type { Translate } from '@/lib/translate';
import type {
    DividerLine,
    DraftDividerBlock,
    DraftHeadingBlock,
    DraftIconBlock,
    DraftImageBlock,
    HeadingLevel,
    IconColor,
    IconSize,
    LandingUploadResult,
    WidgetAlign,
    WidgetBasicOptions,
    WidgetWidth,
} from '@/types/landing';

type BasicWidgetDraft = DraftHeadingBlock | DraftImageBlock | DraftDividerBlock | DraftIconBlock;

interface BasicWidgetFormProps {
    block: BasicWidgetDraft;
    onChange: (block: BasicWidgetDraft) => void;
    onUpload: (file: File) => Promise<LandingUploadResult>;
    /** El dispositivo que muestra el lienzo: la alineación del encabezado se edita para él. */
    viewport: Viewport;
    /** Idioma de la pestaña activa y el base del evento. */
    locale: string;
    defaultLocale: string;
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    t: Translate;
}

const LEVELS: readonly HeadingLevel[] = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
const ALIGNS: readonly WidgetAlign[] = ['start', 'center', 'end'];
const WIDTHS: readonly WidgetWidth[] = ['full', 'wide', 'narrow'];
const LINES: readonly DividerLine[] = ['solid', 'dashed', 'dotted'];
const SIZES: readonly IconSize[] = ['sm', 'md', 'lg'];
const COLORS: readonly IconColor[] = ['primary', 'text', 'muted', 'support'];

/**
 * Ajustes de los widgets Encabezado, Imagen, Separador e Icono (plan 038, F5) en tres pestañas: **Contenido**, **Estilo** (listas
 * cerradas; la alineación del encabezado es por dispositivo) y **Avanzado** (margen y ocultar por dispositivo). Usar en:
 * `BlockSettingsPanel`.
 */
export function BasicWidgetForm({
    block,
    onChange,
    onUpload,
    viewport,
    locale,
    defaultLocale,
    fieldErrors,
    fieldId,
    t,
}: BasicWidgetFormProps) {
    const common = { locale, defaultLocale, t };
    const option = <Value extends string>(group: string, values: readonly Value[]) =>
        values.map((value) => ({ value, label: t(`landing_editor.basic.option.${group}_${value}`) }));

    let content: ReactNode = null;
    let style: ReactNode = null;

    switch (block.type) {
        case 'heading':
            content = (
                <LocalizedField
                    id={fieldId('text')}
                    label={t('landing_editor.basic.heading.field.text')}
                    value={block.text}
                    onChange={(text) => onChange({ ...block, text })}
                    isRequired
                    errors={fieldErrors('text', true)}
                    {...common}
                />
            );
            style = (
                <>
                    <ChoiceField
                        id={fieldId('level')}
                        label={t('landing_editor.basic.heading.style.level')}
                        value={block.level}
                        options={option('level', LEVELS)}
                        onChange={(level) => onChange({ ...block, level })}
                    />
                    <p className="text-sm text-text-muted">{t('landing_editor.responsive.hint')}</p>
                    <DeviceChoiceField
                        id={fieldId('align')}
                        label={t('landing_editor.basic.heading.style.align')}
                        viewport={viewport}
                        desktop={block.align}
                        tablet={block.alignTablet}
                        mobile={block.alignMobile}
                        options={option('align', ALIGNS)}
                        onChange={(device, value) => onChange(withDeviceValue(block, 'align', device, value))}
                        t={t}
                    />
                </>
            );
            break;
        case 'image':
            content = (
                <>
                    <ImageField
                        label={t('landing_editor.field.image')}
                        image={block.image}
                        onChange={(image) => onChange({ ...block, image })}
                        onUpload={onUpload}
                        errors={fieldErrors('image', false)}
                        t={t}
                    />
                    <LocalizedField
                        id={fieldId('alt')}
                        label={t('landing_editor.field.image_alt')}
                        hint={t('landing_editor.field.image_alt_hint')}
                        value={block.alt}
                        onChange={(alt) => onChange({ ...block, alt })}
                        isRequired
                        errors={fieldErrors('alt', true)}
                        {...common}
                    />
                </>
            );
            style = (
                <>
                    <ChoiceField
                        id={fieldId('width')}
                        label={t('landing_editor.basic.image.style.width')}
                        value={block.width}
                        options={option('width', WIDTHS)}
                        onChange={(width) => onChange({ ...block, width })}
                    />
                    <ChoiceField
                        id={fieldId('align')}
                        label={t('landing_editor.basic.image.style.align')}
                        value={block.align}
                        options={option('align', ALIGNS)}
                        onChange={(align) => onChange({ ...block, align })}
                    />
                </>
            );
            break;
        case 'divider':
            content = <p className="text-sm text-text-muted">{t('landing_editor.library.description.divider')}</p>;
            style = (
                <>
                    <ChoiceField
                        id={fieldId('line')}
                        label={t('landing_editor.basic.divider.style.line')}
                        value={block.line}
                        options={option('line', LINES)}
                        onChange={(line) => onChange({ ...block, line })}
                    />
                    <ChoiceField
                        id={fieldId('width')}
                        label={t('landing_editor.basic.divider.style.width')}
                        value={block.width}
                        options={option('width', WIDTHS)}
                        onChange={(width) => onChange({ ...block, width })}
                    />
                </>
            );
            break;
        case 'icon':
            content = (
                <>
                    <ChoiceField
                        id={fieldId('icon')}
                        label={t('landing_editor.basic.icon.field.icon')}
                        value={block.icon}
                        options={option('icon', LANDING_ICON_NAMES)}
                        onChange={(icon) => onChange({ ...block, icon })}
                    />
                    <LocalizedField
                        id={fieldId('label')}
                        label={t('landing_editor.basic.icon.field.label')}
                        hint={t('landing_editor.basic.icon.field.label_hint')}
                        value={block.label}
                        onChange={(label) => onChange({ ...block, label })}
                        errors={fieldErrors('label', true)}
                        {...common}
                    />
                </>
            );
            style = (
                <>
                    <ChoiceField
                        id={fieldId('size')}
                        label={t('landing_editor.basic.icon.style.size')}
                        value={block.size}
                        options={option('size', SIZES)}
                        onChange={(size) => onChange({ ...block, size })}
                    />
                    <ChoiceField
                        id={fieldId('color')}
                        label={t('landing_editor.basic.icon.style.color')}
                        value={block.color}
                        options={option('color', COLORS)}
                        onChange={(color) => onChange({ ...block, color })}
                    />
                    <ChoiceField
                        id={fieldId('align')}
                        label={t('landing_editor.basic.icon.style.align')}
                        value={block.align}
                        options={option('align', ALIGNS)}
                        onChange={(align) => onChange({ ...block, align })}
                    />
                </>
            );
            break;
    }

    const advanced = (
        <WidgetAdvancedFields
            values={block}
            onChange={(values: WidgetBasicOptions) => onChange({ ...block, ...values })}
            fieldId={fieldId}
            t={t}
        />
    );

    return (
        <SettingsTabs
            id={fieldId('tabs')}
            label={t('landing_editor.basic.tabs.label')}
            tabs={[
                { id: 'content', label: t('landing_editor.html_text.tabs.content'), panel: content },
                { id: 'style', label: t('landing_editor.html_text.tabs.style'), panel: style },
                { id: 'advanced', label: t('landing_editor.html_text.tabs.advanced'), panel: advanced },
            ]}
        />
    );
}
