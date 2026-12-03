import { ChoiceField } from '@/components/molecules/ChoiceField';
import { LocalizedField } from '@/components/molecules/LocalizedField';
import { BUTTON_SECONDARY, EDITOR_ITEM_FIELDSET, FORM_CONTROL } from '@/lib/classes';
import { emptySiteLink, LANDING_LIMITS, newClientId } from '@/lib/landing-blocks';
import { isSiteLink } from '@/lib/site-link';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { DraftSiteFooterBlock, DraftSiteHeaderBlock, DraftSiteLink, LocalizedText } from '@/types/landing';

interface SiteChromeFormProps<TBlock> {
    block: TBlock;
    onChange: (block: TBlock) => void;
    locales: string[];
    /** Idioma de la pestaña activa y el base. */
    locale: string;
    defaultLocale: string;
    /** Errores del servidor para un campo (ruta relativa al bloque); `localized` añade el idioma activo. */
    fieldErrors: (path: string, localized: boolean) => string[];
    /** Identificador único de un campo dentro del panel. */
    fieldId: (name: string) => string;
    t: Translate;
}

interface HeaderFormProps extends SiteChromeFormProps<DraftSiteHeaderBlock> {
    /** Convocatorias publicadas del evento: entre ellas se elige cuáles van al menú. */
    menuCalls: { slug: string; title: string }[];
}

/**
 * Ajustes del encabezado del sitio (plan 033, DA-10): nombre, subtítulo, enlace del nombre, logotipo, estilo, enlaces del
 * menú, botón y convocatorias del menú. El encabezado es fijo: va siempre arriba y no se quita. Usar en: `BlockSettingsPanel`.
 */
export function SiteHeaderForm({ block, onChange, locales, locale, defaultLocale, fieldErrors, fieldId, t, menuCalls }: HeaderFormProps) {
    const common = { locale, defaultLocale, t };
    const urlErrors = fieldErrors('url', false);
    const isUrlInvalid = block.url !== '' && !isSiteLink(block.url, false);

    return (
        <>
            <p className="text-base text-text-muted">{t('landing_editor.settings.site_header_note')}</p>
            <LocalizedField
                id={fieldId('brand')}
                label={t('landing_editor.field.brand')}
                hint={t('landing_editor.field.brand_hint')}
                value={block.brand}
                onChange={(brand) => onChange({ ...block, brand })}
                isRequired
                errors={fieldErrors('brand', true)}
                {...common}
            />
            <LocalizedField
                id={fieldId('tagline')}
                label={t('landing_editor.field.tagline')}
                value={block.tagline}
                onChange={(tagline) => onChange({ ...block, tagline })}
                errors={fieldErrors('tagline', true)}
                {...common}
            />
            <UrlField
                id={fieldId('header-url')}
                label={t('landing_editor.field.header_url')}
                hint={t('landing_editor.field.header_url_hint')}
                value={block.url}
                onChange={(url) => onChange({ ...block, url })}
                errors={urlErrors}
                isInvalid={isUrlInvalid}
                invalidText={t('landing_editor.field.url_invalid')}
            />
            <ChoiceField
                id={fieldId('logo')}
                label={t('landing_editor.field.header_logo')}
                value={block.logo}
                options={[
                    { value: 'show', label: t('landing_editor.option.logo_show') },
                    { value: 'hide', label: t('landing_editor.option.logo_hide') },
                ]}
                onChange={(logo) => onChange({ ...block, logo })}
            />
            <ChoiceField
                id={fieldId('style')}
                label={t('landing_editor.field.header_style')}
                value={block.style}
                options={[
                    { value: 'brand', label: t('landing_editor.option.style_brand') },
                    { value: 'light', label: t('landing_editor.option.style_light') },
                ]}
                onChange={(style) => onChange({ ...block, style })}
            />
            <LinkList
                title={t('landing_editor.field.header_links')}
                hint={t('landing_editor.field.header_links_hint')}
                links={block.links}
                max={LANDING_LIMITS.headerLinks}
                onChange={(links) => onChange({ ...block, links })}
                locales={locales}
                fieldErrors={fieldErrors}
                fieldId={fieldId}
                {...common}
            />
            <ButtonFields
                block={block}
                onChange={onChange}
                fieldErrors={fieldErrors}
                fieldId={fieldId}
                labelKey="landing_editor.field.header_cta"
                {...common}
            />
            <MenuCalls block={block} onChange={onChange} menuCalls={menuCalls} fieldId={fieldId} t={t} />
        </>
    );
}

/**
 * Ajustes del pie del sitio (plan 033, DA-10): título, texto, enlaces, botón y derechos. El pie es fijo: va siempre abajo y
 * no se quita. Usar en: `BlockSettingsPanel`.
 */
export function SiteFooterForm({
    block,
    onChange,
    locales,
    locale,
    defaultLocale,
    fieldErrors,
    fieldId,
    t,
}: SiteChromeFormProps<DraftSiteFooterBlock>) {
    const common = { locale, defaultLocale, t };

    return (
        <>
            <p className="text-base text-text-muted">{t('landing_editor.settings.site_footer_note')}</p>
            <LocalizedField
                id={fieldId('title')}
                label={t('landing_editor.field.footer_title')}
                hint={t('landing_editor.field.footer_title_hint')}
                value={block.title}
                onChange={(title) => onChange({ ...block, title })}
                errors={fieldErrors('title', true)}
                {...common}
            />
            <LocalizedField
                id={fieldId('text')}
                label={t('landing_editor.field.footer_text')}
                value={block.text}
                onChange={(text) => onChange({ ...block, text })}
                isMultiline
                errors={fieldErrors('text', true)}
                {...common}
            />
            <LinkList
                title={t('landing_editor.field.footer_links')}
                hint={t('landing_editor.field.footer_links_hint')}
                links={block.links}
                max={LANDING_LIMITS.footerLinks}
                onChange={(links) => onChange({ ...block, links })}
                locales={locales}
                fieldErrors={fieldErrors}
                fieldId={fieldId}
                {...common}
            />
            <ButtonFields
                block={block}
                onChange={onChange}
                fieldErrors={fieldErrors}
                fieldId={fieldId}
                labelKey="landing_editor.field.footer_cta"
                {...common}
            />
            <LocalizedField
                id={fieldId('copyright')}
                label={t('landing_editor.field.footer_copyright')}
                hint={t('landing_editor.field.footer_copyright_hint')}
                value={block.copyright}
                onChange={(copyright) => onChange({ ...block, copyright })}
                errors={fieldErrors('copyright', true)}
                {...common}
            />
        </>
    );
}

interface UrlFieldProps {
    id: string;
    label: string;
    hint: string;
    value: string;
    onChange: (value: string) => void;
    errors: string[];
    isInvalid: boolean;
    invalidText: string;
    isRequired?: boolean;
}

/** Campo de enlace con su ayuda y su error (el del servidor manda sobre el del cliente). */
function UrlField({ id, label, hint, value, onChange, errors, isInvalid, invalidText, isRequired = false }: UrlFieldProps) {
    const hasError = isInvalid || errors.length > 0;

    return (
        <div className="flex flex-col gap-1">
            <label htmlFor={id} className="text-sm font-medium text-text">
                {label}
                {isRequired && <span aria-hidden="true"> *</span>}
            </label>
            <input
                id={id}
                type="text"
                inputMode="url"
                placeholder="https://"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-describedby={`${id}-hint`}
                aria-invalid={hasError ? true : undefined}
                aria-required={isRequired ? true : undefined}
                className={FORM_CONTROL}
            />
            <p id={`${id}-hint`} className="text-sm text-text-muted">
                {hint}
            </p>
            {hasError && (
                <p role="alert" className="text-sm font-medium text-error">
                    {errors.length > 0 ? errors.join(' ') : invalidText}
                </p>
            )}
        </div>
    );
}

interface LinkListProps {
    title: string;
    hint: string;
    links: DraftSiteLink[];
    max: number;
    onChange: (links: DraftSiteLink[]) => void;
    locales: string[];
    locale: string;
    defaultLocale: string;
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    t: Translate;
}

/** Lista editable de enlaces (texto por idioma y dirección), con límite y botón para quitar cada uno. */
function LinkList({ title, hint, links, max, onChange, locales, locale, defaultLocale, fieldErrors, fieldId, t }: LinkListProps) {
    const update = (position: number, patch: Partial<DraftSiteLink>): void =>
        onChange(links.map((link, at) => (at === position ? { ...link, ...patch } : link)));
    const move = (position: number, direction: -1 | 1): void => {
        const target = position + direction;
        const next = [...links];
        const [item] = next.splice(position, 1);

        if (item !== undefined && target >= 0 && target <= next.length) {
            next.splice(target, 0, item);
            onChange(next);
        }
    };

    return (
        <fieldset className="flex flex-col gap-3">
            <legend className="text-sm font-semibold text-text">{title}</legend>
            <p className="text-sm text-text-muted">{hint}</p>
            {links.map((link, position) => (
                <fieldset key={link.key} className={EDITOR_ITEM_FIELDSET}>
                    <legend className="px-1 text-sm font-semibold text-text">
                        {t('landing_editor.field.link_item', {
                            number: String(position + 1),
                        })}
                    </legend>
                    <LocalizedField
                        id={fieldId(`${title}-label-${link.key}`)}
                        label={t('landing_editor.field.link_label')}
                        value={link.label}
                        onChange={(label: LocalizedText) => update(position, { label })}
                        isRequired
                        errors={fieldErrors(`links.${position}.label`, true)}
                        locale={locale}
                        defaultLocale={defaultLocale}
                        t={t}
                    />
                    <UrlField
                        id={fieldId(`${title}-url-${link.key}`)}
                        label={t('landing_editor.field.link_url')}
                        hint={t('landing_editor.field.link_url_hint')}
                        value={link.url}
                        onChange={(url) => update(position, { url })}
                        errors={fieldErrors(`links.${position}.url`, false)}
                        isInvalid={link.url !== '' && !isSiteLink(link.url, true)}
                        invalidText={t('landing_editor.field.link_url_invalid')}
                        isRequired
                    />
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            disabled={position === 0}
                            onClick={() => move(position, -1)}
                            className={cn(BUTTON_SECONDARY, 'px-3 text-sm')}
                        >
                            {t('landing_editor.action.move_up')}
                        </button>
                        <button
                            type="button"
                            disabled={position === links.length - 1}
                            onClick={() => move(position, 1)}
                            className={cn(BUTTON_SECONDARY, 'px-3 text-sm')}
                        >
                            {t('landing_editor.action.move_down')}
                        </button>
                        <button
                            type="button"
                            onClick={() => onChange(links.filter((_, at) => at !== position))}
                            className={cn(BUTTON_SECONDARY, 'px-3 text-sm')}
                        >
                            {t('landing_editor.field.remove_item', {
                                number: String(position + 1),
                            })}
                        </button>
                    </div>
                </fieldset>
            ))}
            <button
                type="button"
                disabled={links.length >= max}
                onClick={() => onChange([...links, emptySiteLink(locales)])}
                className={cn(BUTTON_SECONDARY, 'self-start')}
            >
                {t('landing_editor.field.add_link')}
            </button>
            {links.length >= max && <p className="text-sm text-text-muted">{t('landing_editor.field.links_full', { max: String(max) })}</p>}
        </fieldset>
    );
}

interface ButtonFieldsProps<TBlock extends { ctaLabel: LocalizedText; ctaUrl: string }> {
    block: TBlock;
    onChange: (block: TBlock) => void;
    labelKey: string;
    locale: string;
    defaultLocale: string;
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    t: Translate;
}

/** Botón destacado opcional: texto por idioma y dirección. Sin dirección no hay botón. */
function ButtonFields<TBlock extends { ctaLabel: LocalizedText; ctaUrl: string }>({
    block,
    onChange,
    labelKey,
    locale,
    defaultLocale,
    fieldErrors,
    fieldId,
    t,
}: ButtonFieldsProps<TBlock>) {
    return (
        <fieldset className={EDITOR_ITEM_FIELDSET}>
            <legend className="px-1 text-sm font-semibold text-text">{t(labelKey)}</legend>
            <UrlField
                id={fieldId('cta-url')}
                label={t('landing_editor.field.cta_url')}
                hint={t('landing_editor.field.cta_url_hint')}
                value={block.ctaUrl}
                onChange={(ctaUrl) => onChange({ ...block, ctaUrl })}
                errors={fieldErrors('ctaUrl', false)}
                isInvalid={block.ctaUrl !== '' && !isSiteLink(block.ctaUrl, true)}
                invalidText={t('landing_editor.field.link_url_invalid')}
            />
            {block.ctaUrl !== '' && (
                <LocalizedField
                    id={fieldId('cta-label')}
                    label={t('landing_editor.field.cta_label')}
                    value={block.ctaLabel}
                    onChange={(ctaLabel) => onChange({ ...block, ctaLabel })}
                    isRequired
                    errors={fieldErrors('ctaLabel', true)}
                    locale={locale}
                    defaultLocale={defaultLocale}
                    t={t}
                />
            )}
        </fieldset>
    );
}

interface MenuCallsProps {
    block: DraftSiteHeaderBlock;
    onChange: (block: DraftSiteHeaderBlock) => void;
    menuCalls: { slug: string; title: string }[];
    fieldId: (name: string) => string;
    t: Translate;
}

/**
 * Convocatorias del menú: por defecto todas las publicadas. Con «Elegir», se marcan las que salen y se ordenan con
 * subir y bajar; el menú de cada convocatoria suma además sus propias secciones.
 */
function MenuCalls({ block, onChange, menuCalls, fieldId, t }: MenuCallsProps) {
    const chosen = block.calls.map((item) => item.slug);
    const titleOf = (slug: string): string => menuCalls.find((call) => call.slug === slug)?.title ?? slug;
    const setCalls = (slugs: string[]): void =>
        onChange({
            ...block,
            calls: slugs.map(
                (slug) =>
                    block.calls.find((item) => item.slug === slug) ?? {
                        key: newClientId(),
                        slug,
                    },
            ),
        });
    const move = (position: number, direction: -1 | 1): void => {
        const target = position + direction;
        const next = [...chosen];
        const [item] = next.splice(position, 1);

        if (item !== undefined && target >= 0 && target <= next.length) {
            next.splice(target, 0, item);
            setCalls(next);
        }
    };
    const available = menuCalls.filter((call) => !chosen.includes(call.slug));

    return (
        <fieldset className={EDITOR_ITEM_FIELDSET}>
            <legend className="px-1 text-sm font-semibold text-text">{t('landing_editor.field.menu_calls')}</legend>
            <ChoiceField
                id={fieldId('calls-mode')}
                label={t('landing_editor.field.menu_calls_mode')}
                value={block.callsMode}
                options={[
                    { value: 'all', label: t('landing_editor.option.calls_all') },
                    { value: 'custom', label: t('landing_editor.option.calls_custom') },
                ]}
                onChange={(callsMode) =>
                    onChange({
                        ...block,
                        callsMode,
                        // Al elegir, se parte de todas las convocatorias para quitar las que sobren.
                        calls:
                            callsMode === 'custom' && block.calls.length === 0
                                ? menuCalls.map((call) => ({
                                      key: newClientId(),
                                      slug: call.slug,
                                  }))
                                : block.calls,
                    })
                }
            />
            {menuCalls.length === 0 && <p className="text-sm text-text-muted">{t('landing_editor.field.menu_calls_none')}</p>}
            {block.callsMode === 'custom' && (
                <>
                    <ul className="flex flex-col gap-2">
                        {chosen.map((slug, position) => (
                            <li key={slug} className="flex flex-wrap items-center gap-2 rounded-md border border-border p-2">
                                <span className="min-w-0 flex-1 text-sm font-medium text-text">{titleOf(slug)}</span>
                                <button
                                    type="button"
                                    disabled={position === 0}
                                    onClick={() => move(position, -1)}
                                    className={cn(BUTTON_SECONDARY, 'px-3 text-sm')}
                                >
                                    {t('landing_editor.action.move_up')}
                                </button>
                                <button
                                    type="button"
                                    disabled={position === chosen.length - 1}
                                    onClick={() => move(position, 1)}
                                    className={cn(BUTTON_SECONDARY, 'px-3 text-sm')}
                                >
                                    {t('landing_editor.action.move_down')}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setCalls(chosen.filter((item) => item !== slug))}
                                    className={cn(BUTTON_SECONDARY, 'px-3 text-sm')}
                                >
                                    {t('landing_editor.field.menu_call_remove')}
                                    <span className="sr-only"> {titleOf(slug)}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    {available.length > 0 && (
                        <div className="flex flex-col gap-2">
                            <p className="text-sm font-medium text-text">{t('landing_editor.field.menu_call_add')}</p>
                            <ul className="flex flex-wrap gap-2">
                                {available.map((call) => (
                                    <li key={call.slug}>
                                        <button
                                            type="button"
                                            disabled={chosen.length >= LANDING_LIMITS.menuCalls}
                                            onClick={() => setCalls([...chosen, call.slug])}
                                            className={cn(BUTTON_SECONDARY, 'px-3 text-sm')}
                                        >
                                            {call.title}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </>
            )}
        </fieldset>
    );
}
