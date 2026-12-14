import { ChoiceField } from '@/components/molecules/ChoiceField';
import { DeviceChoiceField } from '@/components/molecules/DeviceChoiceField';
import { SettingsTabs } from '@/components/molecules/SettingsTabs';
import type { Viewport } from '@/components/molecules/ViewportFrame';
import { HtmlTextEditor } from '@/components/organisms/landing-editor/HtmlTextEditor';
import { CHECKBOX_ROW, FOCUS_RING, FORM_CONTROL } from '@/lib/classes';
import { withDeviceValue } from '@/lib/landing-device';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { DraftHtmlTextBlock, HtmlTextOptions, HtmlTextSpace, HtmlTextToggle } from '@/types/landing';

interface HtmlTextBlockFormProps {
    block: DraftHtmlTextBlock;
    onChange: (block: DraftHtmlTextBlock) => void;
    /** Idioma de la pestaña activa y el base del evento. */
    locale: string;
    defaultLocale: string;
    /** Errores del servidor de un campo: `localized` si va por idioma. */
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    /** El dispositivo que muestra el lienzo: el alineado y el tamaño se editan para él (plan 038, F4). */
    viewport: Viewport;
    t: Translate;
}

const SPACES: readonly HtmlTextSpace[] = ['0', '1', '2', '3', '4', '6', '8'];

/** Un paso de la escala de espacio en píxeles (una unidad del tema son 4 px). */
function spaceLabel(space: HtmlTextSpace): string {
    return space === '0' ? '0' : `${Number(space) * 4} px`;
}

/** El ancla que acepta el servidor: minúsculas, números y guiones, sin guion al principio, al final ni dobles. */
const ANCHOR_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

/**
 * Ajustes del bloque «Editor de texto» (plan 038, F0) en tres pestañas, como el editor de texto de un maquetador de páginas:
 * **Contenido** (el editor Visual/Código por idioma), **Estilo** (alineación, tamaño, colores, espaciado de párrafos, columnas de
 * texto y mayúsculas) y **Avanzado** (margen y relleno, ancho, alineación del bloque, ancla y ocultar por dispositivo). Todo son
 * opciones cerradas: nada de CSS libre. Usar en: `BlockSettingsPanel`.
 */
export function HtmlTextBlockForm({ block, onChange, locale, defaultLocale, fieldErrors, fieldId, viewport, t }: HtmlTextBlockFormProps) {
    const set = <Key extends keyof HtmlTextOptions>(key: Key, value: HtmlTextOptions[Key]): void => onChange({ ...block, [key]: value });
    const option = <const Value extends string>(group: string, values: readonly Value[]) =>
        values.map((value) => ({ value, label: t(`landing_editor.html_text.option.${group}_${value}`) }));
    const toggle: Array<{ value: HtmlTextToggle; label: string }> = [
        { value: 'off', label: t('landing_editor.html_text.option.toggle_off') },
        { value: 'on', label: t('landing_editor.html_text.option.toggle_on') },
    ];
    const anchorErrors = fieldErrors('anchor', false);
    const isAnchorInvalid = block.anchor !== '' && !ANCHOR_PATTERN.test(block.anchor);

    const content = (
        <HtmlTextEditor
            id={fieldId('html')}
            label={t('landing_editor.field.text')}
            value={block.html[locale] ?? ''}
            locale={locale}
            defaultLocale={defaultLocale}
            fallback={block.html[defaultLocale] ?? ''}
            onChange={(html) => onChange({ ...block, html: { ...block.html, [locale]: html } })}
            t={t}
            errors={fieldErrors('html', true)}
        />
    );

    const style = (
        <>
            <p className="text-sm text-text-muted">{t('landing_editor.responsive.hint')}</p>
            <DeviceChoiceField
                id={fieldId('align')}
                label={t('landing_editor.html_text.style.align')}
                viewport={viewport}
                desktop={block.align}
                tablet={block.alignTablet}
                mobile={block.alignMobile}
                options={option('align', ['start', 'center', 'end', 'justify'])}
                onChange={(device, value) => onChange(withDeviceValue(block, 'align', device, value))}
                t={t}
            />
            <DeviceChoiceField
                id={fieldId('size')}
                label={t('landing_editor.html_text.style.size')}
                viewport={viewport}
                desktop={block.size}
                tablet={block.sizeTablet}
                mobile={block.sizeMobile}
                options={option('size', ['sm', 'base', 'lg', 'xl'])}
                onChange={(device, value) => onChange(withDeviceValue(block, 'size', device, value))}
                t={t}
            />
            <ChoiceField
                id={fieldId('color')}
                label={t('landing_editor.html_text.style.color')}
                value={block.color}
                options={option('color', ['text', 'muted', 'primary', 'support'])}
                onChange={(value) => set('color', value)}
            />
            <ChoiceField
                id={fieldId('link-color')}
                label={t('landing_editor.html_text.style.link_color')}
                value={block.linkColor}
                options={option('link_color', ['primary', 'text', 'support'])}
                onChange={(value) => set('linkColor', value)}
            />
            <ChoiceField
                id={fieldId('paragraph-gap')}
                label={t('landing_editor.html_text.style.paragraph_gap')}
                value={block.paragraphGap}
                options={option('gap', ['sm', 'md', 'lg'])}
                onChange={(value) => set('paragraphGap', value)}
            />
            <ChoiceField
                id={fieldId('text-columns')}
                label={t('landing_editor.html_text.style.text_columns')}
                value={block.textColumns}
                options={option('columns', ['1', '2', '3'])}
                onChange={(value) => set('textColumns', value)}
            />
            {block.textColumns !== '1' && (
                <ChoiceField
                    id={fieldId('column-gap')}
                    label={t('landing_editor.html_text.style.column_gap')}
                    value={block.columnGap}
                    options={option('gap', ['sm', 'md', 'lg'])}
                    onChange={(value) => set('columnGap', value)}
                />
            )}
            <ChoiceField
                id={fieldId('uppercase')}
                label={t('landing_editor.html_text.style.uppercase')}
                value={block.uppercase}
                options={toggle}
                onChange={(value) => set('uppercase', value)}
            />
        </>
    );

    const sides = (group: 'margin' | 'padding') => (
        <fieldset className="flex flex-col gap-2">
            <legend className="text-sm font-medium text-text">{t(`landing_editor.html_text.advanced.${group}`)}</legend>
            <div className="grid grid-cols-2 gap-3">
                {(['Top', 'Right', 'Bottom', 'Left'] as const).map((side) => {
                    const key = `${group}${side}` as const;

                    return (
                        <ChoiceField
                            key={key}
                            id={fieldId(key)}
                            label={t(`landing_editor.html_text.advanced.side_${side.toLowerCase()}`)}
                            value={block[key]}
                            options={SPACES.map((space) => ({ value: space, label: spaceLabel(space) }))}
                            onChange={(value) => set(key, value)}
                        />
                    );
                })}
            </div>
        </fieldset>
    );

    const hide = (key: 'hideMobile' | 'hideTablet' | 'hideDesktop', label: string) => (
        <label key={key} className={CHECKBOX_ROW}>
            <input
                type="checkbox"
                checked={block[key] === 'on'}
                onChange={(event) => set(key, event.target.checked ? 'on' : 'off')}
                className={cn('size-5 accent-primary', FOCUS_RING)}
            />
            {label}
        </label>
    );

    const advanced = (
        <>
            {sides('margin')}
            {sides('padding')}
            <ChoiceField
                id={fieldId('width')}
                label={t('landing_editor.html_text.advanced.width')}
                value={block.width}
                options={option('width', ['default', 'narrow', 'wide', 'full'])}
                onChange={(value) => set('width', value)}
            />
            <ChoiceField
                id={fieldId('block-align')}
                label={t('landing_editor.html_text.advanced.block_align')}
                value={block.blockAlign}
                options={option('block_align', ['start', 'center', 'end'])}
                onChange={(value) => set('blockAlign', value)}
            />
            <div className="flex flex-col gap-1">
                <label htmlFor={fieldId('anchor')} className="text-sm font-medium text-text">
                    {t('landing_editor.html_text.advanced.anchor')}
                </label>
                <input
                    id={fieldId('anchor')}
                    type="text"
                    maxLength={60}
                    autoCapitalize="none"
                    autoComplete="off"
                    spellCheck={false}
                    value={block.anchor}
                    onChange={(event) => onChange({ ...block, anchor: event.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-') })}
                    aria-describedby={`${fieldId('anchor')}-hint`}
                    aria-invalid={isAnchorInvalid || anchorErrors.length > 0 ? true : undefined}
                    className={FORM_CONTROL}
                />
                <p id={`${fieldId('anchor')}-hint`} className="text-sm text-text-muted">
                    {t('landing_editor.html_text.advanced.anchor_hint')}
                </p>
                {isAnchorInvalid && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {t('landing_editor.html_text.advanced.anchor_invalid')}
                    </p>
                )}
                {anchorErrors.length > 0 && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {anchorErrors.join(' ')}
                    </p>
                )}
            </div>
            <fieldset className="flex flex-col gap-1">
                <legend className="text-sm font-medium text-text">{t('landing_editor.html_text.advanced.hide')}</legend>
                {hide('hideMobile', t('landing_editor.html_text.advanced.hide_mobile'))}
                {hide('hideTablet', t('landing_editor.html_text.advanced.hide_tablet'))}
                {hide('hideDesktop', t('landing_editor.html_text.advanced.hide_desktop'))}
            </fieldset>
        </>
    );

    return (
        <SettingsTabs
            id={fieldId('tabs')}
            label={t('landing_editor.html_text.tabs.label')}
            tabs={[
                { id: 'content', label: t('landing_editor.html_text.tabs.content'), panel: content },
                { id: 'style', label: t('landing_editor.html_text.tabs.style'), panel: style },
                { id: 'advanced', label: t('landing_editor.html_text.tabs.advanced'), panel: advanced },
            ]}
        />
    );
}
