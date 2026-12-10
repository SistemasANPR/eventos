import { ChoiceField } from '@/components/molecules/ChoiceField';
import { CHECKBOX_ROW, FOCUS_RING } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';
import type { HtmlTextSpace, WidgetBasicOptions } from '@/types/landing';

interface WidgetAdvancedFieldsProps {
    values: WidgetBasicOptions;
    onChange: (values: WidgetBasicOptions) => void;
    fieldId: (name: string) => string;
    t: Translate;
}

const SPACES: readonly HtmlTextSpace[] = ['0', '1', '2', '3', '4', '6', '8'];
const HIDE_KEYS = ['hideMobile', 'hideTablet', 'hideDesktop'] as const;

/**
 * La pestaña «Avanzado» de los widgets sencillos (plan 038, F5): margen superior e inferior de la escala cerrada y ocultar por
 * dispositivo. Usar en: los formularios de Video, Mapa, Encabezado, Imagen, Separador e Icono.
 */
export function WidgetAdvancedFields({ values, onChange, fieldId, t }: WidgetAdvancedFieldsProps) {
    const spaceOptions = SPACES.map((space) => ({
        value: space,
        label: space === '0' ? '0' : `${Number(space) * 4} px`,
    }));
    const hideLabel: Record<(typeof HIDE_KEYS)[number], string> = {
        hideMobile: t('landing_editor.html_text.advanced.hide_mobile'),
        hideTablet: t('landing_editor.html_text.advanced.hide_tablet'),
        hideDesktop: t('landing_editor.html_text.advanced.hide_desktop'),
    };

    return (
        <>
            <ChoiceField
                id={fieldId('margin-top')}
                label={t('landing_editor.html_text.advanced.side_top')}
                value={values.marginTop}
                options={spaceOptions}
                onChange={(marginTop) => onChange({ ...values, marginTop })}
            />
            <ChoiceField
                id={fieldId('margin-bottom')}
                label={t('landing_editor.html_text.advanced.side_bottom')}
                value={values.marginBottom}
                options={spaceOptions}
                onChange={(marginBottom) => onChange({ ...values, marginBottom })}
            />
            <fieldset className="flex flex-col gap-1">
                <legend className="text-sm font-medium text-text">{t('landing_editor.html_text.advanced.hide')}</legend>
                {HIDE_KEYS.map((key) => (
                    <label key={key} className={CHECKBOX_ROW}>
                        <input
                            type="checkbox"
                            checked={values[key] === 'on'}
                            onChange={(event) =>
                                onChange({
                                    ...values,
                                    [key]: event.target.checked ? 'on' : 'off',
                                })
                            }
                            className={cn('size-5 accent-primary', FOCUS_RING)}
                        />
                        {hideLabel[key]}
                    </label>
                ))}
            </fieldset>
        </>
    );
}
