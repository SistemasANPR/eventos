import { useEffect, useId, useRef, useState, type FormEvent } from 'react';

import { BUTTON_PRIMARY, BUTTON_SECONDARY, FOCUS_RING, FORM_CONTROL } from '@/lib/classes';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';

interface SaveTemplateBarProps {
    /** Qué se guarda: una sección o la landing completa (cambia el título y la ayuda). */
    scope: 'section' | 'landing';
    /** Nombre propuesto. */
    initialName: string;
    isBusy: boolean;
    /** Errores del servidor (nombre, contenido, tope de plantillas). */
    errors: string[];
    onSave: (name: string) => void;
    onCancel: () => void;
    t: Translate;
}

const NAME_MAX_LENGTH = 80;

/**
 * Pide el nombre de una plantilla nueva (plan 038, F5, DA-12): una sección o la landing completa. El foco entra en el nombre y Escape
 * cancela. Avisa de que las imágenes no viajan en la plantilla. Usar en: `LandingEditor`.
 */
export function SaveTemplateBar({ scope, initialName, isBusy, errors, onSave, onCancel, t }: SaveTemplateBarProps) {
    const titleId = useId();
    const inputId = useId();
    const hintId = useId();
    const input = useRef<HTMLInputElement>(null);
    const [name, setName] = useState(initialName);

    useEffect(() => {
        input.current?.focus();
    }, []);

    const handleSubmit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        onSave(name);
    };

    return (
        <form
            role="dialog"
            aria-labelledby={titleId}
            onSubmit={handleSubmit}
            data-testid="save-template-bar"
            className="flex flex-col gap-3 rounded-lg border border-border bg-surface p-4"
        >
            <h2 id={titleId} className="text-base font-bold text-text">
                {t(`landing_editor.templates.save_title_${scope}`)}
            </h2>
            <div className="flex flex-col gap-1">
                <label htmlFor={inputId} className="text-sm font-medium text-text">
                    {t('landing_editor.templates.name')}
                </label>
                <input
                    ref={input}
                    id={inputId}
                    type="text"
                    maxLength={NAME_MAX_LENGTH}
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            onCancel();
                        }
                    }}
                    aria-describedby={hintId}
                    aria-invalid={errors.length > 0 ? true : undefined}
                    required
                    className={FORM_CONTROL}
                />
                <p id={hintId} className="text-sm text-text-muted">
                    {t('landing_editor.templates.save_hint')}
                </p>
            </div>
            {errors.length > 0 && (
                <p role="alert" className="text-sm font-medium text-error">
                    {errors.join(' ')}
                </p>
            )}
            <div className="flex flex-col gap-2 sm:flex-row">
                <button
                    type="submit"
                    disabled={isBusy || name.trim() === ''}
                    className={cn(BUTTON_PRIMARY, FOCUS_RING, 'px-6 sm:min-h-10')}
                >
                    {isBusy ? t('landing_editor.templates.saving') : t('landing_editor.templates.save')}
                </button>
                <button type="button" onClick={onCancel} className={cn(BUTTON_SECONDARY, FOCUS_RING, 'px-6 sm:min-h-10')}>
                    {t('landing_editor.confirm.cancel')}
                </button>
            </div>
        </form>
    );
}
