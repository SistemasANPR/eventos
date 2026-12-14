import { ChoiceField } from '@/components/molecules/ChoiceField';
import { LocalizedField } from '@/components/molecules/LocalizedField';
import { SettingsTabs } from '@/components/molecules/SettingsTabs';
import { WidgetAdvancedFields } from '@/components/molecules/WidgetAdvancedFields';
import { FORM_CONTROL } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import type { DraftMapBlock, MapHeight, MapZoom } from '@/types/landing';

interface MapBlockFormProps {
    block: DraftMapBlock;
    onChange: (block: DraftMapBlock) => void;
    /** Idioma de la pestaña activa y el base del evento. */
    locale: string;
    defaultLocale: string;
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    /** `false` si el servidor no tiene `GOOGLE_MAPS_EMBED_KEY`: la página mostrará solo el enlace. */
    isMapConfigured: boolean;
    t: Translate;
}

const ZOOMS: readonly MapZoom[] = ['10', '12', '14', '16', '18'];
const HEIGHTS: readonly MapHeight[] = ['sm', 'md', 'lg'];
const MAX_QUERY_LENGTH = 200;

/**
 * Ajustes del widget «Google Maps» (plan 038, F5, DA-3) en tres pestañas: **Contenido** (la dirección o el lugar, el título accesible y
 * el aviso de si el servidor tiene la clave de la Embed API), **Estilo** (zoom y alto) y **Avanzado** (margen y ocultar por dispositivo).
 * Usar en: `BlockSettingsPanel`.
 */
export function MapBlockForm({ block, onChange, locale, defaultLocale, fieldErrors, fieldId, isMapConfigured, t }: MapBlockFormProps) {
    const queryErrors = fieldErrors('query', false);

    const content = (
        <>
            <div className="flex flex-col gap-1">
                <label htmlFor={fieldId('query')} className="text-sm font-medium text-text">
                    {t('landing_editor.map.field.query')} <span aria-hidden="true">*</span>
                </label>
                <input
                    id={fieldId('query')}
                    type="text"
                    maxLength={MAX_QUERY_LENGTH}
                    value={block.query}
                    onChange={(event) => onChange({ ...block, query: event.target.value })}
                    aria-describedby={`${fieldId('query')}-hint`}
                    aria-invalid={queryErrors.length > 0 ? true : undefined}
                    aria-required="true"
                    className={FORM_CONTROL}
                />
                <p id={`${fieldId('query')}-hint`} className="text-sm text-text-muted">
                    {t('landing_editor.map.field.query_hint')}
                </p>
                {queryErrors.length > 0 && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {queryErrors.join(' ')}
                    </p>
                )}
            </div>
            <LocalizedField
                id={fieldId('title')}
                label={t('landing_editor.map.field.title')}
                hint={t('landing_editor.map.field.title_hint')}
                value={block.title}
                onChange={(title) => onChange({ ...block, title })}
                errors={fieldErrors('title', true)}
                locale={locale}
                defaultLocale={defaultLocale}
                t={t}
            />
            <p role="status" className={isMapConfigured ? 'text-sm text-text-muted' : 'text-sm font-medium text-warning'}>
                {isMapConfigured ? t('landing_editor.map.key_ready') : t('landing_editor.map.key_missing')}
            </p>
        </>
    );

    const style = (
        <>
            <ChoiceField
                id={fieldId('zoom')}
                label={t('landing_editor.map.style.zoom')}
                value={block.zoom}
                options={ZOOMS.map((value) => ({ value, label: t(`landing_editor.map.option.zoom_${value}`) }))}
                onChange={(zoom) => onChange({ ...block, zoom })}
            />
            <ChoiceField
                id={fieldId('height')}
                label={t('landing_editor.map.style.height')}
                value={block.height}
                options={HEIGHTS.map((value) => ({ value, label: t(`landing_editor.map.option.height_${value}`) }))}
                onChange={(height) => onChange({ ...block, height })}
            />
        </>
    );

    const advanced = (
        <WidgetAdvancedFields values={block} onChange={(values) => onChange({ ...block, ...values })} fieldId={fieldId} t={t} />
    );

    return (
        <SettingsTabs
            id={fieldId('tabs')}
            label={t('landing_editor.map.tabs.label')}
            tabs={[
                { id: 'content', label: t('landing_editor.html_text.tabs.content'), panel: content },
                { id: 'style', label: t('landing_editor.html_text.tabs.style'), panel: style },
                { id: 'advanced', label: t('landing_editor.html_text.tabs.advanced'), panel: advanced },
            ]}
        />
    );
}
