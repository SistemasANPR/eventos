import { ChoiceField } from '@/components/molecules/ChoiceField';
import { LocalizedField } from '@/components/molecules/LocalizedField';
import { BULLET_LIST, EDITOR_ITEM_FIELDSET } from '@/lib/classes';
import { newClientId } from '@/lib/landing-blocks';
import type { Translate } from '@/lib/translate';
import type {
    DraftSponsorsBlock,
    LandingAlign,
    LandingBlockDraft,
    LandingTone,
    PreviewSponsorGroup,
    SponsorLogoSize,
} from '@/types/landing';

interface SponsorsBlockFormProps {
    block: DraftSponsorsBlock;
    onChange: (block: LandingBlockDraft) => void;
    /** Categorías de patrocinador del evento con sus patrocinadores (también las vacías) y, al final, «Sin categoría» (plan 033, DA-13). */
    groups: PreviewSponsorGroup[];
    locale: string;
    defaultLocale: string;
    /** Errores del servidor por campo del bloque (`localized`: el texto del idioma activo). */
    fieldErrors: (path: string, localized: boolean) => string[];
    fieldId: (name: string) => string;
    t: Translate;
}

/**
 * Ajustes de un bloque de patrocinadores: título, qué categorías se muestran (todas, o solo las elegidas por su id), si se ven los
 * nombres de categoría y «Sin categoría», el aspecto y el tamaño de los logotipos. Lista, solo lectura, las categorías del evento con
 * cuántos patrocinadores tiene cada una: los patrocinadores y las categorías se leen del evento y se actualizan solos.
 * Usar en: `BlockSettingsPanel`.
 */
export function SponsorsBlockForm({ block, onChange, groups, locale, defaultLocale, fieldErrors, fieldId, t }: SponsorsBlockFormProps) {
    const common = { locale, defaultLocale, t };
    const categories = groups.filter((group): group is PreviewSponsorGroup & { id: string } => group.id !== null);
    const uncategorized = groups.find((group) => group.id === null);
    const chosen = block.categories.map((category) => category.categoryId);
    // Un id elegido que ya no existe en el evento se conserva visible para poder quitarlo (el servidor no lo acepta al guardar).
    const gone = chosen.filter((id) => !categories.some((category) => category.id === id));
    const categoryErrors = fieldErrors('categories', false);

    const setChosen = (ids: string[]): void =>
        onChange({
            ...block,
            categories: ids.map(
                (id) => block.categories.find((category) => category.categoryId === id) ?? { key: newClientId(), categoryId: id },
            ),
        });
    const toggle = (id: string, checked: boolean): void => setChosen(checked ? [...chosen, id] : chosen.filter((item) => item !== id));

    return (
        <>
            <LocalizedField
                id={fieldId('title')}
                label={t('landing_editor.field.section_title')}
                hint={t('landing_editor.field.sponsors_title_hint')}
                value={block.title}
                onChange={(title) => onChange({ ...block, title })}
                errors={fieldErrors('title', true)}
                {...common}
            />
            <ChoiceField
                id={fieldId('mode')}
                label={t('landing_editor.field.sponsors_mode')}
                value={block.mode}
                options={[
                    { value: 'all', label: t('landing_editor.option.sponsors_mode_all') },
                    { value: 'custom', label: t('landing_editor.option.sponsors_mode_custom') },
                ]}
                onChange={(mode) => onChange({ ...block, mode })}
            />
            {block.mode === 'custom' && (
                <fieldset className={EDITOR_ITEM_FIELDSET} aria-describedby={fieldId('categories-hint')}>
                    <legend className="px-1 text-sm font-semibold text-text">{t('landing_editor.field.sponsors_categories')}</legend>
                    {categories.map((category) => (
                        <div key={category.id} className="flex min-h-11 items-center gap-3">
                            <input
                                id={fieldId(`category-${category.id}`)}
                                type="checkbox"
                                checked={chosen.includes(category.id)}
                                onChange={(event) => toggle(category.id, event.target.checked)}
                                className="size-5 accent-primary"
                            />
                            <label htmlFor={fieldId(`category-${category.id}`)} className="text-base text-text">
                                {t('landing_editor.settings.sponsors_group', {
                                    name: category.name,
                                    count: String(category.sponsors.length),
                                })}
                            </label>
                        </div>
                    ))}
                    {gone.map((id) => (
                        <div key={id} className="flex min-h-11 items-center gap-3">
                            <input
                                id={fieldId(`category-${id}`)}
                                type="checkbox"
                                checked
                                onChange={() => toggle(id, false)}
                                className="size-5 accent-primary"
                            />
                            <label htmlFor={fieldId(`category-${id}`)} className="text-base text-text">
                                {t('landing_editor.option.category_gone')}
                            </label>
                        </div>
                    ))}
                    <p id={fieldId('categories-hint')} className="text-sm text-text-muted">
                        {t('landing_editor.field.sponsors_categories_hint')} {t('landing_editor.settings.sponsors_custom_hint')}
                    </p>
                    {categoryErrors.length > 0 && (
                        <p role="alert" className="text-sm font-medium text-error">
                            {categoryErrors.join(' ')}
                        </p>
                    )}
                </fieldset>
            )}
            <ChoiceField
                id={fieldId('show-names')}
                label={t('landing_editor.field.sponsors_show_names')}
                value={block.showCategoryNames}
                options={[
                    { value: 'show', label: t('landing_editor.option.sponsors_show') },
                    { value: 'hide', label: t('landing_editor.option.sponsors_hide') },
                ]}
                onChange={(showCategoryNames) => onChange({ ...block, showCategoryNames })}
            />
            {block.mode === 'all' && (
                <ChoiceField
                    id={fieldId('show-uncategorized')}
                    label={t('landing_editor.field.sponsors_show_uncategorized')}
                    value={block.showUncategorized}
                    options={[
                        { value: 'show', label: t('landing_editor.option.sponsors_show') },
                        { value: 'hide', label: t('landing_editor.option.sponsors_hide') },
                    ]}
                    onChange={(showUncategorized) => onChange({ ...block, showUncategorized })}
                />
            )}
            <ChoiceField
                id={fieldId('logo-size')}
                label={t('landing_editor.field.sponsors_logo_size')}
                value={block.logoSize}
                options={
                    [
                        { value: 'sm', label: t('landing_editor.option.sponsors_logo_sm') },
                        { value: 'md', label: t('landing_editor.option.sponsors_logo_md') },
                        { value: 'lg', label: t('landing_editor.option.sponsors_logo_lg') },
                    ] satisfies Array<{ value: SponsorLogoSize; label: string }>
                }
                onChange={(logoSize) => onChange({ ...block, logoSize })}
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
            <div className="flex flex-col gap-2">
                <p className="text-sm font-medium text-text">{t('landing_editor.settings.sponsors_list')}</p>
                {categories.length === 0 && uncategorized === undefined ? (
                    <p className="text-base text-text-muted">{t('landing_editor.settings.sponsors_none')}</p>
                ) : (
                    <ul className={BULLET_LIST}>
                        {groups.map((group) => (
                            <li key={group.id ?? 'uncategorized'}>
                                {t('landing_editor.settings.sponsors_group', { name: group.name, count: String(group.sponsors.length) })}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <p className="text-base text-text-muted">{t('landing_editor.settings.sponsors_note')}</p>
        </>
    );
}
