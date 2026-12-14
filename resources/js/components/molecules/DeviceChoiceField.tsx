import { ChoiceField } from '@/components/molecules/ChoiceField';
import type { Viewport } from '@/components/molecules/ViewportFrame';
import type { Translate } from '@/lib/translate';
import type { Inheritable } from '@/types/landing';

interface DeviceChoiceFieldProps<Value extends string> {
    id: string;
    label: string;
    /** El dispositivo que muestra el lienzo: es el que se edita. */
    viewport: Viewport;
    desktop: Value;
    tablet: Inheritable<Value>;
    mobile: Inheritable<Value>;
    options: ReadonlyArray<{ value: Value; label: string }>;
    /** Llega el dispositivo editado y el valor elegido (`inherit` solo en tableta y móvil). */
    onChange: (viewport: Viewport, value: Inheritable<Value>) => void;
    t: Translate;
}

/**
 * Un ajuste con valor por dispositivo (plan 038, F4): edita el de escritorio, tableta o móvil según el dispositivo que muestra el
 * lienzo. En tableta y móvil se ofrece «Igual que escritorio», que deja el valor de escritorio. Cambiar un dispositivo no mueve los
 * otros. Usar en: los formularios de ajustes con tamaño o alineación (`HtmlTextBlockForm`, `ButtonBlockForm`).
 */
export function DeviceChoiceField<Value extends string>({
    id,
    label,
    viewport,
    desktop,
    tablet,
    mobile,
    options,
    onChange,
    t,
}: DeviceChoiceFieldProps<Value>) {
    const current: Inheritable<Value> = viewport === 'tablet' ? tablet : viewport === 'mobile' ? mobile : desktop;
    const choices: ReadonlyArray<{ value: Inheritable<Value>; label: string }> =
        viewport === 'desktop' ? options : [{ value: 'inherit', label: t('landing_editor.responsive.inherit') }, ...options];

    return (
        <ChoiceField<Inheritable<Value>>
            id={id}
            label={`${label} (${t(`landing_editor.responsive.device_${viewport}`)})`}
            value={current}
            options={choices}
            onChange={(value) => onChange(viewport, value)}
        />
    );
}
