import { useId, useState } from 'react';

import { LocaleTabs } from '@/components/molecules/LocaleTabs';
import { LocalizedField } from '@/components/molecules/LocalizedField';
import { BUTTON_PRIMARY, BUTTON_SECONDARY, EDITOR_ITEM_FIELDSET, FOCUS_RING, FORM_CONTROL, HEADING_LG } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { CallSettings, CallSettingsPayload, CallSettingsResult, LandingFieldErrors } from '@/types/landing';

interface CallSettingsFormProps {
    settings: CallSettings;
    defaultLocale: string;
    /** Idioma de la pestaña activa del editor. */
    activeLocale: string;
    onLocaleChange: (locale: string) => void;
    /** Guarda los ajustes en el servidor; la respuesta trae los datos guardados o los errores por campo. */
    onSave: (data: CallSettingsPayload) => Promise<CallSettingsResult>;
    t: Translate;
}

type SaveState = 'idle' | 'saving' | 'saved' | 'failed';

/**
 * Ajustes generales de la convocatoria (categoría, idiomas, título, descripción, fechas y enlaces del pie). Es lo que
 * la pestaña «Ajustes» del editor muestra cuando no hay un bloque seleccionado; se guardan aparte del diseño.
 * Usar en: `BlockSettingsPanel`.
 */
export function CallSettingsForm({ settings, defaultLocale, activeLocale, onLocaleChange, onSave, t }: CallSettingsFormProps) {
    const panelId = useId();
    const [draft, setDraft] = useState(settings);
    const [errors, setErrors] = useState<LandingFieldErrors>({});
    const [state, setState] = useState<SaveState>('idle');
    const id = (name: string): string => `${panelId}-${name}`;
    const errorsOf = (field: string): string[] => errors[field] ?? [];
    const update = (patch: Partial<CallSettings>): void => {
        setDraft((current) => ({ ...current, ...patch }));
        setState('idle');
    };
    const textLocales = draft.eventLocales.filter((code) => draft.locales.includes(code));
    const tabLocales = textLocales.length > 0 ? textLocales : [defaultLocale];
    const active = tabLocales.includes(activeLocale) ? activeLocale : (tabLocales[0] ?? defaultLocale);

    const toggleLocale = (code: string, isChecked: boolean): void =>
        update({
            locales: draft.eventLocales.filter((item) => (item === code ? isChecked : draft.locales.includes(item))),
        });

    const updateLink = (position: number, patch: Partial<CallSettings['extraLinks'][number]>): void =>
        update({
            extraLinks: draft.extraLinks.map((link, at) => (at === position ? { ...link, ...patch } : link)),
        });

    const handleSubmit = async (event: React.FormEvent): Promise<void> => {
        event.preventDefault();
        setState('saving');
        setErrors({});

        try {
            const result = await onSave({
                submission_type_id: draft.submissionTypeId,
                locales: draft.locales,
                title: draft.title,
                description: draft.description,
                opens_at: draft.opensAt.replace('T', ' '),
                closes_at: draft.closesAt.replace('T', ' '),
                results_at: draft.resultsAt === null || draft.resultsAt === '' ? null : draft.resultsAt.replace('T', ' '),
                show_back_link: draft.showBackLink,
                extra_links: draft.extraLinks,
            });

            if (result.ok) {
                setDraft(result.settings);
                setState('saved');
            } else {
                setErrors(result.errors);
                setState('failed');
            }
        } catch {
            setState('failed');
        }
    };

    return (
        <form onSubmit={(event) => void handleSubmit(event)} aria-labelledby={id('heading')} className="flex flex-col gap-4" noValidate>
            <h2 id={id('heading')} className={HEADING_LG}>
                {t('landing_editor.call_settings.title')}
            </h2>
            <p className="text-sm text-text-muted">{t('landing_editor.call_settings.intro')}</p>

            <div className="flex flex-col gap-1">
                <label htmlFor={id('type')} className="text-sm font-medium text-text">
                    {t('landing_editor.call_settings.category')}
                </label>
                <select
                    id={id('type')}
                    value={draft.submissionTypeId}
                    onChange={(event) => update({ submissionTypeId: event.target.value })}
                    aria-invalid={errorsOf('submission_type_id').length > 0 ? true : undefined}
                    className={FORM_CONTROL}
                >
                    {draft.typeOptions.map((option) => (
                        <option key={option.id} value={option.id}>
                            {option.label}
                        </option>
                    ))}
                </select>
                <FieldErrors messages={errorsOf('submission_type_id')} />
            </div>

            <fieldset className="flex flex-col gap-2">
                <legend className="text-sm font-medium text-text">{t('landing_editor.call_settings.locales')}</legend>
                {draft.eventLocales.map((code) => (
                    <label key={code} className="flex items-center gap-2 text-base text-text">
                        <input
                            type="checkbox"
                            checked={draft.locales.includes(code)}
                            onChange={(event) => toggleLocale(code, event.target.checked)}
                        />
                        {t(`languages.${code}`)}
                    </label>
                ))}
                <FieldErrors messages={[...errorsOf('locales'), ...errorsOf('locales.0')]} />
            </fieldset>

            {tabLocales.length > 1 && (
                <LocaleTabs locales={tabLocales} active={active} onChange={onLocaleChange} missing={[]} panelId={id('texts')} t={t} />
            )}
            <div id={id('texts')} role={tabLocales.length > 1 ? 'tabpanel' : undefined} className="flex flex-col gap-4">
                <LocalizedField
                    id={id('title')}
                    label={t('landing_editor.call_settings.call_title')}
                    value={draft.title}
                    onChange={(title) => update({ title })}
                    locale={active}
                    defaultLocale={defaultLocale}
                    isRequired
                    errors={errorsOf('title')}
                    t={t}
                />
                <LocalizedField
                    id={id('description')}
                    label={t('landing_editor.call_settings.description')}
                    value={draft.description}
                    onChange={(description) => update({ description })}
                    locale={active}
                    defaultLocale={defaultLocale}
                    isMultiline
                    errors={errorsOf(`description.${active}`)}
                    t={t}
                />
            </div>

            <DateField
                id={id('opens')}
                label={t('landing_editor.call_settings.opens_at')}
                value={draft.opensAt}
                onChange={(opensAt) => update({ opensAt })}
                isRequired
                errors={errorsOf('opens_at')}
            />
            <DateField
                id={id('closes')}
                label={t('landing_editor.call_settings.closes_at')}
                value={draft.closesAt}
                onChange={(closesAt) => update({ closesAt })}
                isRequired
                errors={errorsOf('closes_at')}
            />
            <DateField
                id={id('results')}
                label={t('landing_editor.call_settings.results_at')}
                value={draft.resultsAt ?? ''}
                onChange={(resultsAt) => update({ resultsAt: resultsAt === '' ? null : resultsAt })}
                errors={errorsOf('results_at')}
            />
            <p className="text-sm text-text-muted">
                {t('landing_editor.call_settings.timezone', {
                    timezone: draft.timezone,
                })}
            </p>

            <label className="flex items-start gap-2 text-base text-text">
                <input
                    type="checkbox"
                    className="mt-1"
                    checked={draft.showBackLink}
                    onChange={(event) => update({ showBackLink: event.target.checked })}
                />
                <span>
                    {t('landing_editor.call_settings.show_back_link')}
                    <span className="block text-sm text-text-muted">{t('landing_editor.call_settings.show_back_link_hint')}</span>
                </span>
            </label>

            <fieldset className="flex flex-col gap-3">
                <legend className="text-sm font-medium text-text">{t('landing_editor.call_settings.links')}</legend>
                <p className="text-sm text-text-muted">
                    {t('landing_editor.call_settings.links_hint', {
                        max: String(draft.maxExtraLinks),
                    })}
                </p>
                {draft.extraLinks.map((link, position) => (
                    <fieldset key={position} className={EDITOR_ITEM_FIELDSET}>
                        <legend className="px-1 text-sm font-semibold text-text">
                            {t('landing_editor.call_settings.link_number', {
                                number: String(position + 1),
                            })}
                        </legend>
                        <div className="flex flex-col gap-1">
                            <label htmlFor={id(`link-label-${position}`)} className="text-sm font-medium text-text">
                                {t('landing_editor.call_settings.link_label')}
                            </label>
                            <input
                                id={id(`link-label-${position}`)}
                                type="text"
                                maxLength={100}
                                value={link.label}
                                onChange={(event) => updateLink(position, { label: event.target.value })}
                                className={FORM_CONTROL}
                            />
                            <FieldErrors messages={errorsOf(`extra_links.${position}.label`)} />
                        </div>
                        <div className="flex flex-col gap-1">
                            <label htmlFor={id(`link-url-${position}`)} className="text-sm font-medium text-text">
                                {t('landing_editor.call_settings.link_url')}
                            </label>
                            <input
                                id={id(`link-url-${position}`)}
                                type="url"
                                inputMode="url"
                                placeholder="https://"
                                value={link.url}
                                onChange={(event) => updateLink(position, { url: event.target.value })}
                                className={FORM_CONTROL}
                            />
                            <FieldErrors messages={errorsOf(`extra_links.${position}.url`)} />
                        </div>
                        <button
                            type="button"
                            onClick={() =>
                                update({
                                    extraLinks: draft.extraLinks.filter((_, at) => at !== position),
                                })
                            }
                            className={cn(BUTTON_SECONDARY, FOCUS_RING, 'self-start')}
                        >
                            {t('landing_editor.call_settings.link_remove', {
                                number: String(position + 1),
                            })}
                        </button>
                    </fieldset>
                ))}
                <button
                    type="button"
                    disabled={draft.extraLinks.length >= draft.maxExtraLinks}
                    onClick={() =>
                        update({
                            extraLinks: [...draft.extraLinks, { label: '', url: '' }],
                        })
                    }
                    className={cn(BUTTON_SECONDARY, FOCUS_RING, 'self-start')}
                >
                    {t('landing_editor.call_settings.link_add')}
                </button>
            </fieldset>

            <div className="flex flex-col gap-2">
                <button type="submit" disabled={state === 'saving'} className={cn(BUTTON_PRIMARY, FOCUS_RING)}>
                    {t('landing_editor.call_settings.save')}
                </button>
                <p
                    role={state === 'failed' ? 'alert' : 'status'}
                    className={cn('text-sm', state === 'failed' ? 'font-semibold text-error' : 'text-text-muted')}
                >
                    {state === 'saving' ? t('landing_editor.call_settings.saving') : null}
                    {state === 'saved' ? t('landing_editor.call_settings.saved') : null}
                    {state === 'failed' ? t('landing_editor.call_settings.failed') : null}
                </p>
            </div>
        </form>
    );
}

interface DateFieldProps {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    isRequired?: boolean;
    errors: string[];
}

function DateField({ id, label, value, onChange, isRequired = false, errors }: DateFieldProps) {
    return (
        <div className="flex flex-col gap-1">
            <label htmlFor={id} className="text-sm font-medium text-text">
                {label}
            </label>
            <input
                id={id}
                type="datetime-local"
                value={value}
                required={isRequired}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={errors.length > 0 ? true : undefined}
                className={FORM_CONTROL}
            />
            <FieldErrors messages={errors} />
        </div>
    );
}

function FieldErrors({ messages }: { messages: string[] }) {
    return messages.length > 0 ? (
        <p role="alert" className="text-sm font-medium text-error">
            {messages.join(' ')}
        </p>
    ) : null;
}
