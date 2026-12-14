import { ChoiceField } from '@/components/molecules/ChoiceField';
import { DeviceChoiceField } from '@/components/molecules/DeviceChoiceField';
import { LocalizedField } from '@/components/molecules/LocalizedField';
import { SettingsTabs } from '@/components/molecules/SettingsTabs';
import type { Viewport } from '@/components/molecules/ViewportFrame';
import { CHECKBOX_ROW, FOCUS_RING, FORM_CONTROL } from '@/lib/classes';
import { withDeviceValue } from '@/lib/landing-device';
import { isSiteLink } from '@/lib/site-link';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { ButtonOptions, DraftButtonBlock, HtmlTextSpace, HtmlTextToggle } from '@/types/landing';

interface ButtonBlockFormProps {
    block: DraftButtonBlock;
    onChange: (block: DraftButtonBlock) => void;
    /** Idioma de la pestaña activa y el base del evento. */
    locale: string;
    defaultLocale: string;
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    /** El dispositivo que muestra el lienzo: el tamaño y la alineación se editan para él (plan 038, F4). */
    viewport: Viewport;
    t: Translate;
}

const SPACES: readonly HtmlTextSpace[] = ['0', '1', '2', '3', '4', '6', '8'];

/**
 * Ajustes del widget «Botón» (plan 038, F2) en tres pestañas: **Contenido** (texto por idioma, enlace y «abrir en pestaña nueva»),
 * **Estilo** (principal o secundario, tamaño, alineación y ancho completo) y **Avanzado** (margen superior e inferior y ocultar por
 * dispositivo). Todo son opciones cerradas. Usar en: `BlockSettingsPanel`.
 */
export function ButtonBlockForm({ block, onChange, locale, defaultLocale, fieldErrors, fieldId, viewport, t }: ButtonBlockFormProps) {
    const set = <Key extends keyof ButtonOptions>(key: Key, value: ButtonOptions[Key]): void => onChange({ ...block, [key]: value });
    const option = <const Value extends string>(group: string, values: readonly Value[]) =>
        values.map((value) => ({ value, label: t(`landing_editor.button.option.${group}_${value}`) }));
    const toggle: Array<{ value: HtmlTextToggle; label: string }> = [
        { value: 'off', label: t('landing_editor.html_text.option.toggle_off') },
        { value: 'on', label: t('landing_editor.html_text.option.toggle_on') },
    ];
    const urlErrors = fieldErrors('url', false);
    const isUrlInvalid = block.url !== '' && !isSiteLink(block.url, true);
    const hasUrlError = isUrlInvalid || urlErrors.length > 0;

    const content = (
        <>
            <LocalizedField
                id={fieldId('label')}
                label={t('landing_editor.button.field.label')}
                value={block.label}
                onChange={(label) => onChange({ ...block, label })}
                isRequired
                errors={fieldErrors('label', true)}
                locale={locale}
                defaultLocale={defaultLocale}
                t={t}
            />
            <div className="flex flex-col gap-1">
                <label htmlFor={fieldId('url')} className="text-sm font-medium text-text">
                    {t('landing_editor.button.field.url')} <span aria-hidden="true">*</span>
                </label>
                <input
                    id={fieldId('url')}
                    type="text"
                    inputMode="url"
                    placeholder="https://"
                    value={block.url}
                    onChange={(event) => onChange({ ...block, url: event.target.value })}
                    aria-describedby={`${fieldId('url')}-hint`}
                    aria-invalid={hasUrlError ? true : undefined}
                    aria-required="true"
                    className={FORM_CONTROL}
                />
                <p id={`${fieldId('url')}-hint`} className="text-sm text-text-muted">
                    {t('landing_editor.button.field.url_hint')}
                </p>
                {hasUrlError && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {urlErrors.length > 0 ? urlErrors.join(' ') : t('landing_editor.field.link_url_invalid')}
                    </p>
                )}
            </div>
            <label className={CHECKBOX_ROW}>
                <input
                    type="checkbox"
                    checked={block.newTab === 'on'}
                    onChange={(event) => set('newTab', event.target.checked ? 'on' : 'off')}
                    className={cn('size-5 accent-primary', FOCUS_RING)}
                />
                {t('landing_editor.button.field.new_tab')}
            </label>
        </>
    );

    const style = (
        <>
            <ChoiceField
                id={fieldId('variant')}
                label={t('landing_editor.button.style.variant')}
                value={block.variant}
                options={option('variant', ['primary', 'secondary'])}
                onChange={(value) => set('variant', value)}
            />
            <p className="text-sm text-text-muted">{t('landing_editor.responsive.hint')}</p>
            <DeviceChoiceField
                id={fieldId('size')}
                label={t('landing_editor.button.style.size')}
                viewport={viewport}
                desktop={block.size}
                tablet={block.sizeTablet}
                mobile={block.sizeMobile}
                options={option('size', ['sm', 'md', 'lg'])}
                onChange={(device, value) => onChange(withDeviceValue(block, 'size', device, value))}
                t={t}
            />
            <DeviceChoiceField
                id={fieldId('align')}
                label={t('landing_editor.button.style.align')}
                viewport={viewport}
                desktop={block.align}
                tablet={block.alignTablet}
                mobile={block.alignMobile}
                options={option('align', ['start', 'center', 'end'])}
                onChange={(device, value) => onChange(withDeviceValue(block, 'align', device, value))}
                t={t}
            />
            <ChoiceField
                id={fieldId('full-width')}
                label={t('landing_editor.button.style.full_width')}
                value={block.fullWidth}
                options={toggle}
                onChange={(value) => set('fullWidth', value)}
            />
        </>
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

    const spaceOptions = SPACES.map((space) => ({ value: space, label: space === '0' ? '0' : `${Number(space) * 4} px` }));

    const advanced = (
        <>
            <ChoiceField
                id={fieldId('margin-top')}
                label={t('landing_editor.html_text.advanced.side_top')}
                value={block.marginTop}
                options={spaceOptions}
                onChange={(value) => set('marginTop', value)}
            />
            <ChoiceField
                id={fieldId('margin-bottom')}
                label={t('landing_editor.html_text.advanced.side_bottom')}
                value={block.marginBottom}
                options={spaceOptions}
                onChange={(value) => set('marginBottom', value)}
            />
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
            label={t('landing_editor.button.tabs.label')}
            tabs={[
                { id: 'content', label: t('landing_editor.html_text.tabs.content'), panel: content },
                { id: 'style', label: t('landing_editor.html_text.tabs.style'), panel: style },
                { id: 'advanced', label: t('landing_editor.html_text.tabs.advanced'), panel: advanced },
            ]}
        />
    );
}
