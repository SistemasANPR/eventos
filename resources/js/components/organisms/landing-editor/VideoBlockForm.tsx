import { ChoiceField } from '@/components/molecules/ChoiceField';
import { LocalizedField } from '@/components/molecules/LocalizedField';
import { SettingsTabs } from '@/components/molecules/SettingsTabs';
import { WidgetAdvancedFields } from '@/components/molecules/WidgetAdvancedFields';
import { FORM_CONTROL } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { parseVideoUrl } from '@/lib/video-embed';
import type { DraftVideoBlock, VideoRatio, VideoWidth } from '@/types/landing';

interface VideoBlockFormProps {
    block: DraftVideoBlock;
    onChange: (block: DraftVideoBlock) => void;
    /** Idioma de la pestaña activa y el base del evento. */
    locale: string;
    defaultLocale: string;
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    t: Translate;
}

const RATIOS: readonly VideoRatio[] = ['16-9', '4-3', '1-1'];
const WIDTHS: readonly VideoWidth[] = ['full', 'wide', 'narrow'];

/**
 * Ajustes del widget «Video» (plan 038, F5) en tres pestañas: **Contenido** (la dirección de YouTube o Vimeo y el título accesible por
 * idioma), **Estilo** (proporción y ancho) y **Avanzado** (margen y ocultar por dispositivo). La dirección se comprueba aquí solo
 * para avisar; el servidor decide al guardar. Usar en: `BlockSettingsPanel`.
 */
export function VideoBlockForm({ block, onChange, locale, defaultLocale, fieldErrors, fieldId, t }: VideoBlockFormProps) {
    const urlErrors = fieldErrors('url', false);
    const isUrlInvalid = block.url.trim() !== '' && parseVideoUrl(block.url) === null;
    const hasUrlError = isUrlInvalid || urlErrors.length > 0;

    const content = (
        <>
            <div className="flex flex-col gap-1">
                <label htmlFor={fieldId('url')} className="text-sm font-medium text-text">
                    {t('landing_editor.video.field.url')} <span aria-hidden="true">*</span>
                </label>
                <input
                    id={fieldId('url')}
                    type="text"
                    inputMode="url"
                    placeholder="https://www.youtube.com/watch?v=…"
                    value={block.url}
                    onChange={(event) => onChange({ ...block, url: event.target.value })}
                    aria-describedby={`${fieldId('url')}-hint`}
                    aria-invalid={hasUrlError ? true : undefined}
                    aria-required="true"
                    className={FORM_CONTROL}
                />
                <p id={`${fieldId('url')}-hint`} className="text-sm text-text-muted">
                    {t('landing_editor.video.field.url_hint')}
                </p>
                {hasUrlError && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {urlErrors.length > 0 ? urlErrors.join(' ') : t('landing_editor.video.field.url_invalid')}
                    </p>
                )}
            </div>
            <LocalizedField
                id={fieldId('title')}
                label={t('landing_editor.video.field.title')}
                hint={t('landing_editor.video.field.title_hint')}
                value={block.title}
                onChange={(title) => onChange({ ...block, title })}
                errors={fieldErrors('title', true)}
                locale={locale}
                defaultLocale={defaultLocale}
                t={t}
            />
        </>
    );

    const style = (
        <>
            <ChoiceField
                id={fieldId('ratio')}
                label={t('landing_editor.video.style.ratio')}
                value={block.ratio}
                options={RATIOS.map((value) => ({
                    value,
                    label: t(`landing_editor.video.option.ratio_${value}`),
                }))}
                onChange={(ratio) => onChange({ ...block, ratio })}
            />
            <ChoiceField
                id={fieldId('width')}
                label={t('landing_editor.video.style.width')}
                value={block.width}
                options={WIDTHS.map((value) => ({
                    value,
                    label: t(`landing_editor.video.option.width_${value}`),
                }))}
                onChange={(width) => onChange({ ...block, width })}
            />
        </>
    );

    const advanced = (
        <WidgetAdvancedFields values={block} onChange={(values) => onChange({ ...block, ...values })} fieldId={fieldId} t={t} />
    );

    return (
        <SettingsTabs
            id={fieldId('tabs')}
            label={t('landing_editor.video.tabs.label')}
            tabs={[
                {
                    id: 'content',
                    label: t('landing_editor.html_text.tabs.content'),
                    panel: content,
                },
                {
                    id: 'style',
                    label: t('landing_editor.html_text.tabs.style'),
                    panel: style,
                },
                {
                    id: 'advanced',
                    label: t('landing_editor.html_text.tabs.advanced'),
                    panel: advanced,
                },
            ]}
        />
    );
}
