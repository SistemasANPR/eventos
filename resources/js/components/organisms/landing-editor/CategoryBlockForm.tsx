import { ChoiceField } from '@/components/molecules/ChoiceField';
import { LocalizedField } from '@/components/molecules/LocalizedField';
import { RichTextField } from '@/components/molecules/RichTextField';
import type { Translate } from '@/lib/translate';
import type { DraftCategoryBlock, LandingAlign, LandingBlockDraft, LandingTone, PreviewCategory } from '@/types/landing';

interface CategoryBlockFormProps {
    block: DraftCategoryBlock;
    onChange: (block: LandingBlockDraft) => void;
    /** Categorías de propuesta del evento (plan 033, DA-11). */
    categories: PreviewCategory[];
    locale: string;
    defaultLocale: string;
    /** Errores del servidor por campo del bloque (`localized`: el texto del idioma activo). */
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    t: Translate;
}

/**
 * Ajustes de un bloque de categoría de propuesta: elige la categoría (por su id) y personaliza su título, su texto, el aspecto y
 * qué se muestra de sus convocatorias. Las archivadas no se ofrecen salvo que el bloque ya use una. Usar en: `BlockSettingsPanel`.
 */
export function CategoryBlockForm({ block, onChange, categories, locale, defaultLocale, fieldErrors, fieldId, t }: CategoryBlockFormProps) {
    const common = { locale, defaultLocale, t };
    const chosen = categories.find((category) => category.id === block.submissionTypeId);
    const choices = categories.filter((category) => !category.archived || category.id === block.submissionTypeId);
    // Un id que ya no está entre las categorías del evento se conserva visible para que se vea qué pasó, y se puede cambiar.
    const gone = block.submissionTypeId !== '' && chosen === undefined;
    const categoryErrors = fieldErrors('submissionTypeId', false);

    return (
        <>
            <div className="flex flex-col gap-1">
                <ChoiceField
                    id={fieldId('category')}
                    label={t('landing_editor.field.category')}
                    value={block.submissionTypeId}
                    options={[
                        { value: '', label: t('landing_editor.option.category_pick') },
                        ...(gone ? [{ value: block.submissionTypeId, label: t('landing_editor.option.category_gone') }] : []),
                        ...choices.map((category) => ({
                            value: category.id,
                            label: category.archived
                                ? t('landing_editor.option.category_archived', { name: category.name })
                                : category.name,
                        })),
                    ]}
                    onChange={(submissionTypeId) => onChange({ ...block, submissionTypeId })}
                />
                <p className="text-sm text-text-muted">{t('landing_editor.field.category_hint')}</p>
                {(block.submissionTypeId === '' || gone) && (
                    <p role="status" className="text-sm font-medium text-text">
                        {t(gone ? 'landing_editor.canvas.category_gone' : 'landing_editor.canvas.category_unset')}
                    </p>
                )}
                {categoryErrors.length > 0 && (
                    <p role="alert" className="text-sm font-medium text-error">
                        {categoryErrors.join(' ')}
                    </p>
                )}
                {categories.length === 0 && <p className="text-sm text-text-muted">{t('landing_editor.field.category_none')}</p>}
            </div>
            <LocalizedField
                id={fieldId('title')}
                label={t('landing_editor.field.section_title')}
                hint={t('landing_editor.field.category_title_hint')}
                value={block.title}
                onChange={(title) => onChange({ ...block, title })}
                errors={fieldErrors('title', true)}
                {...common}
            />
            <RichTextField
                id={fieldId('body')}
                label={t('landing_editor.field.category_body')}
                value={block.body}
                onChange={(body) => onChange({ ...block, body })}
                errors={fieldErrors('body', true)}
                {...common}
            />
            <ChoiceField
                id={fieldId('tone')}
                label={t('landing_editor.field.tone')}
                value={block.tone}
                options={
                    [
                        { value: 'light', label: t('landing_editor.option.tone_light') },
                        { value: 'accent', label: t('landing_editor.option.tone_accent') },
                    ] satisfies Array<{ value: LandingTone; label: string }>
                }
                onChange={(tone) => onChange({ ...block, tone })}
            />
            <ChoiceField
                id={fieldId('align')}
                label={t('landing_editor.field.align')}
                value={block.align}
                options={
                    [
                        { value: 'start', label: t('landing_editor.option.align_start') },
                        { value: 'center', label: t('landing_editor.option.align_center') },
                    ] satisfies Array<{ value: LandingAlign; label: string }>
                }
                onChange={(align) => onChange({ ...block, align })}
            />
            <ChoiceField
                id={fieldId('show-calls')}
                label={t('landing_editor.field.category_show_calls')}
                value={block.showCalls}
                options={[
                    { value: 'show', label: t('landing_editor.option.category_show_calls') },
                    { value: 'hide', label: t('landing_editor.option.category_hide_calls') },
                ]}
                onChange={(showCalls) => onChange({ ...block, showCalls })}
            />
            <ChoiceField
                id={fieldId('show-button')}
                label={t('landing_editor.field.category_show_button')}
                value={block.showButton}
                options={[
                    { value: 'show', label: t('landing_editor.option.category_show_button') },
                    { value: 'hide', label: t('landing_editor.option.category_hide_button') },
                ]}
                onChange={(showButton) => onChange({ ...block, showButton })}
            />
            <p className="text-base text-text-muted">{t('landing_editor.settings.category_note')}</p>
        </>
    );
}
