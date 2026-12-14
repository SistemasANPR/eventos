import { ChoiceField } from '@/components/molecules/ChoiceField';
import { SettingsTabs } from '@/components/molecules/SettingsTabs';
import { LandingCustomHtmlBlock } from '@/components/organisms/landing/LandingCustomHtmlBlock';
import { CHECKBOX_ROW, FOCUS_RING, FORM_CONTROL } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { CustomHtmlOptions, DraftCustomHtmlBlock, HtmlTextSpace } from '@/types/landing';

interface CustomHtmlBlockFormProps {
    block: DraftCustomHtmlBlock;
    onChange: (block: DraftCustomHtmlBlock) => void;
    /** Idioma de la pestaña activa y el base del evento. */
    locale: string;
    defaultLocale: string;
    /** Errores del servidor de un campo: `localized` si va por idioma. */
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    t: Translate;
}

/** Los topes del servidor (`LandingBlockRules::MAX_CUSTOM_HTML_CHARACTERS` y `MAX_CSS_CHARACTERS`). */
export const CUSTOM_HTML_MAX = 20_000;
export const CUSTOM_CSS_MAX = 20_000;

const SPACES: readonly HtmlTextSpace[] = ['0', '1', '2', '3', '4', '6', '8'];

/** El ancla que acepta el servidor: minúsculas, números y guiones, sin guion al principio, al final ni dobles. */
const ANCHOR_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

/**
 * Ajustes del widget «HTML personalizado» (plan 038, F4): **Código** (el HTML por idioma y el CSS del bloque, en campos de código con
 * contador), **Vista previa** (el resultado en un marco aislado, sin JavaScript) y **Avanzado** (margen superior e inferior, ancla y
 * ocultar por dispositivo). Lo que escribe se envía tal cual; el servidor lo sanea al guardar. Usar en: `BlockSettingsPanel`.
 */
export function CustomHtmlBlockForm({ block, onChange, locale, defaultLocale, fieldErrors, fieldId, t }: CustomHtmlBlockFormProps) {
    const set = <Key extends keyof CustomHtmlOptions>(key: Key, value: CustomHtmlOptions[Key]): void =>
        onChange({ ...block, [key]: value });
    const html = block.html[locale] ?? '';
    const fallback = block.html[defaultLocale] ?? '';
    const htmlErrors = fieldErrors('html', true);
    const cssErrors = fieldErrors('css', false);
    const anchorErrors = fieldErrors('anchor', false);
    const isAnchorInvalid = block.anchor !== '' && !ANCHOR_PATTERN.test(block.anchor);
    const spaceOptions = SPACES.map((space) => ({ value: space, label: space === '0' ? '0' : `${Number(space) * 4} px` }));

    const code = (
        <>
            <div className="flex flex-col gap-1">
                <label htmlFor={fieldId('html')} className="text-sm font-medium text-text">
                    {t('landing_editor.custom_html.field.html', { field: locale.toUpperCase() })} <span aria-hidden="true">*</span>
                </label>
                <textarea
                    id={fieldId('html')}
                    rows={12}
                    maxLength={CUSTOM_HTML_MAX}
                    spellCheck={false}
                    autoCapitalize="none"
                    autoComplete="off"
                    value={html}
                    placeholder={locale === defaultLocale ? undefined : fallback}
                    onChange={(event) => onChange({ ...block, html: { ...block.html, [locale]: event.target.value } })}
                    aria-describedby={`${fieldId('html')}-hint ${fieldId('html')}-count`}
                    aria-invalid={htmlErrors.length > 0 ? true : undefined}
                    aria-required="true"
                    className={cn(FORM_CONTROL, 'font-mono text-sm')}
                />
                <p id={`${fieldId('html')}-hint`} className="text-sm text-text-muted">
                    {t('landing_editor.custom_html.field.html_hint')}
                </p>
                <p id={`${fieldId('html')}-count`} className="text-sm text-text-muted">
                    {t('landing_editor.custom_html.field.count', { count: String(html.length), max: String(CUSTOM_HTML_MAX) })}
                </p>
                {htmlErrors.length > 0 && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {htmlErrors.join(' ')}
                    </p>
                )}
            </div>
            <div className="flex flex-col gap-1">
                <label htmlFor={fieldId('css')} className="text-sm font-medium text-text">
                    {t('landing_editor.custom_html.field.css')}
                </label>
                <textarea
                    id={fieldId('css')}
                    rows={8}
                    maxLength={CUSTOM_CSS_MAX}
                    spellCheck={false}
                    autoCapitalize="none"
                    autoComplete="off"
                    value={block.css}
                    onChange={(event) => onChange({ ...block, css: event.target.value })}
                    aria-describedby={`${fieldId('css')}-hint ${fieldId('css')}-count`}
                    aria-invalid={cssErrors.length > 0 ? true : undefined}
                    className={cn(FORM_CONTROL, 'font-mono text-sm')}
                />
                <p id={`${fieldId('css')}-hint`} className="text-sm text-text-muted">
                    {t('landing_editor.custom_html.field.css_hint')}
                </p>
                <p id={`${fieldId('css')}-count`} className="text-sm text-text-muted">
                    {t('landing_editor.custom_html.field.count', { count: String(block.css.length), max: String(CUSTOM_CSS_MAX) })}
                </p>
                {cssErrors.length > 0 && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {cssErrors.join(' ')}
                    </p>
                )}
            </div>
        </>
    );

    const shown = html.trim() === '' ? fallback : html;

    const preview = (
        <div className="flex flex-col gap-2">
            <p className="text-sm text-text-muted">{t('landing_editor.custom_html.preview.note')}</p>
            {shown.trim() === '' ? (
                <p role="status" className="text-sm text-text-muted">
                    {t('landing_editor.custom_html.preview.empty')}
                </p>
            ) : (
                <LandingCustomHtmlBlock
                    block={{
                        id: block.id,
                        type: 'custom_html',
                        html: shown,
                        css: block.css,
                        scope: '',
                        anchor: null,
                        marginTop: '0',
                        marginBottom: '0',
                        hideMobile: 'off',
                        hideTablet: 'off',
                        hideDesktop: 'off',
                    }}
                    t={t}
                />
            )}
        </div>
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
            label={t('landing_editor.custom_html.tabs.label')}
            tabs={[
                { id: 'code', label: t('landing_editor.custom_html.tabs_code'), panel: code },
                { id: 'preview', label: t('landing_editor.custom_html.tabs_preview'), panel: preview },
                { id: 'advanced', label: t('landing_editor.html_text.tabs.advanced'), panel: advanced },
            ]}
        />
    );
}
