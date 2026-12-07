import { useEffect, useId, useRef, useState } from 'react';

import { SettingsTabs } from '@/components/molecules/SettingsTabs';
import { BUTTON_SECONDARY, FOCUS_RING, FORM_CONTROL, TOOLBAR_PANEL } from '@/lib/classes';
import { cleanHtml, safeLinkHref } from '@/lib/html-allowlist';
import { closeOpenTags, insertAtCursor, wrapSelection } from '@/lib/html-edit';
import type { Translate } from '@/lib/translate';
import { cn } from '@/lib/utils';

interface HtmlTextEditorProps {
    id: string;
    label: string;
    /** El HTML del idioma de la pestaña activa. */
    value: string;
    locale: string;
    defaultLocale: string;
    /** El HTML del idioma base, para avisar de qué se mostrará si este idioma queda vacío. */
    fallback: string;
    onChange: (html: string) => void;
    t: Translate;
    errors?: string[];
}

const TOOLBAR_BUTTON = 'min-h-11 px-3 text-sm sm:min-h-9';

/** Tipos de bloque de texto que ofrece la lista de la barra: `formatBlock` recibe la etiqueta. */
const BLOCKS = [
    { value: 'p', key: 'paragraph' },
    { value: 'h2', key: 'h2' },
    { value: 'h3', key: 'h3' },
    { value: 'h4', key: 'h4' },
    { value: 'blockquote', key: 'quote' },
] as const;

/**
 * Editor del HTML de un «Editor de texto» (plan 038, F0): dos pestañas sincronizadas sobre el mismo contenido. **Visual**, una
 * barra de formato (párrafo y títulos, negrita, cursiva, subrayado, tachado, listas, cita, enlace, quitar formato) sobre un área
 * editable; **Código**, el HTML en un área monoespaciada con botones rápidos (b, i, enlace, tachado, imagen y «cerrar las etiquetas»).
 * Lo que sale del editor visual se reduce a la lista blanca del cliente (`cleanHtml`); el servidor vuelve a sanear al guardar.
 * Usar en: `HtmlTextBlockForm`. Para texto con formato simple, `RichTextField`.
 */
export function HtmlTextEditor({ id, label, value, locale, defaultLocale, fallback, onChange, t, errors = [] }: HtmlTextEditorProps) {
    const isMissing = value.trim() === '';
    const describedBy = [`${id}-hint`, errors.length > 0 ? `${id}-error` : null].filter(Boolean).join(' ');

    return (
        <div className="flex flex-col gap-2">
            <SettingsTabs
                id={`${id}-mode`}
                label={t('landing_editor.html_text.mode.label')}
                tabs={[
                    {
                        id: 'visual',
                        label: t('landing_editor.html_text.mode.visual'),
                        panel: (
                            <VisualPanel
                                id={id}
                                label={label}
                                value={value}
                                locale={locale}
                                describedBy={describedBy}
                                invalid={errors.length > 0}
                                onChange={onChange}
                                t={t}
                            />
                        ),
                    },
                    {
                        id: 'code',
                        label: t('landing_editor.html_text.mode.code'),
                        panel: (
                            <CodePanel
                                id={id}
                                label={label}
                                value={value}
                                locale={locale}
                                describedBy={describedBy}
                                invalid={errors.length > 0}
                                onChange={onChange}
                                t={t}
                            />
                        ),
                    },
                ]}
            />
            {isMissing && locale !== defaultLocale && fallback.trim() !== '' && (
                <p data-testid="missing-text" className="text-sm text-warning">
                    {t('landing_editor.missing_text', { language: t(`languages.${locale}`) })}
                </p>
            )}
            {errors.length > 0 && (
                <p id={`${id}-error`} role="alert" className="text-sm font-medium text-error">
                    {errors.join(' ')}
                </p>
            )}
        </div>
    );
}

interface PanelProps {
    id: string;
    label: string;
    value: string;
    locale: string;
    describedBy: string;
    invalid: boolean;
    onChange: (html: string) => void;
    t: Translate;
}

/** Ejecuta un comando de edición del navegador si existe (`execCommand` no está en todos los entornos, p. ej. las pruebas). */
function execute(command: string, argument?: string): void {
    if (typeof document.execCommand === 'function') {
        document.execCommand(command, false, argument);
    }
}

function VisualPanel({ id, label, value, locale, describedBy, invalid, onChange, t }: PanelProps) {
    const areaRef = useRef<HTMLDivElement>(null);
    const savedRange = useRef<Range | null>(null);
    const [isLinkOpen, setIsLinkOpen] = useState(false);
    const [linkUrl, setLinkUrl] = useState('');
    const linkId = useId();
    const isLinkValid = safeLinkHref(linkUrl) !== null;

    // Al abrir la pestaña Visual el contenido pasa a la lista blanca: si el código traía algo más, se normaliza una vez.
    useEffect(() => {
        const cleaned = cleanHtml(value);

        if (cleaned !== value) {
            onChange(cleaned);
        }
        // Solo al montar: después, cada cambio del editor ya sale limpio.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // Pasa el contenido del borrador al área editable cuando cambia desde fuera (otro idioma, la pestaña Código): sin tocar el cursor
    // mientras se escribe, porque lo que sale del área ya está limpio y coincide.
    useEffect(() => {
        const area = areaRef.current;

        if (area !== null && cleanHtml(area.innerHTML) !== cleanHtml(value)) {
            area.innerHTML = cleanHtml(value);
        }
    }, [value]);

    const emit = (): void => {
        const area = areaRef.current;

        if (area !== null) {
            onChange(cleanHtml(area.innerHTML));
        }
    };

    const restoreSelection = (): void => {
        const selection = window.getSelection();

        areaRef.current?.focus();

        if (savedRange.current !== null && selection !== null) {
            selection.removeAllRanges();
            selection.addRange(savedRange.current);
        }
    };

    const run = (command: string, argument?: string, restore = false): void => {
        if (restore) {
            restoreSelection();
        } else {
            areaRef.current?.focus();
        }

        execute(command, argument);
        emit();
    };

    const rememberSelection = (): void => {
        const selection = window.getSelection();
        const area = areaRef.current;

        savedRange.current =
            selection !== null && selection.rangeCount > 0 && area?.contains(selection.anchorNode ?? null) === true
                ? selection.getRangeAt(0).cloneRange()
                : null;
    };

    const insertLink = (): void => {
        const href = safeLinkHref(linkUrl);

        if (href === null) {
            return;
        }

        restoreSelection();
        execute('createLink', href);
        emit();
        setIsLinkOpen(false);
        setLinkUrl('');
    };

    // Los botones no le quitan el foco (ni la selección) al área editable.
    const keepSelection = (event: { preventDefault: () => void }): void => event.preventDefault();

    const button = (key: string, onClick: () => void, extra?: string) => (
        <button
            key={key}
            type="button"
            onMouseDown={keepSelection}
            onClick={onClick}
            className={cn(BUTTON_SECONDARY, TOOLBAR_BUTTON, FOCUS_RING, extra)}
        >
            {t(`landing_editor.html_text.toolbar.${key}`)}
        </button>
    );

    return (
        <div className="flex flex-col gap-2">
            <div role="toolbar" aria-label={t('landing_editor.html_text.toolbar.label')} className="flex flex-wrap items-center gap-2">
                <label htmlFor={`${id}-block`} className="sr-only">
                    {t('landing_editor.html_text.toolbar.block')}
                </label>
                <select
                    id={`${id}-block`}
                    defaultValue="p"
                    onMouseDown={rememberSelection}
                    onKeyDown={rememberSelection}
                    onChange={(event) => run('formatBlock', `<${event.target.value}>`, true)}
                    className={cn(FORM_CONTROL, 'min-h-11 w-auto py-1 text-sm sm:min-h-9')}
                >
                    {BLOCKS.map((block) => (
                        <option key={block.value} value={block.value}>
                            {t(`landing_editor.html_text.block.${block.key}`)}
                        </option>
                    ))}
                </select>
                {button('bold', () => run('bold'), 'font-bold')}
                {button('italic', () => run('italic'), 'italic')}
                {button('underline', () => run('underline'), 'underline')}
                {button('strike', () => run('strikeThrough'), 'line-through')}
                {button('ul', () => run('insertUnorderedList'))}
                {button('ol', () => run('insertOrderedList'))}
                <button
                    type="button"
                    aria-expanded={isLinkOpen}
                    onMouseDown={keepSelection}
                    onClick={() => {
                        rememberSelection();
                        setIsLinkOpen((open) => !open);
                    }}
                    className={cn(BUTTON_SECONDARY, TOOLBAR_BUTTON, FOCUS_RING)}
                >
                    {t('landing_editor.html_text.toolbar.link')}
                </button>
                {button('unlink', () => run('unlink'))}
                {button('clear', () => run('removeFormat'))}
            </div>
            {isLinkOpen && (
                <div className={TOOLBAR_PANEL}>
                    <div className="flex flex-1 flex-col gap-1">
                        <label htmlFor={linkId} className="text-sm font-medium text-text">
                            {t('landing_editor.html_text.link.url')}
                        </label>
                        <input
                            id={linkId}
                            type="text"
                            inputMode="url"
                            placeholder="https://"
                            value={linkUrl}
                            onChange={(event) => setLinkUrl(event.target.value)}
                            aria-describedby={`${linkId}-hint`}
                            className={FORM_CONTROL}
                        />
                        <p id={`${linkId}-hint`} className="text-sm text-text-muted">
                            {t('landing_editor.html_text.link.hint')}
                        </p>
                    </div>
                    <button type="button" disabled={!isLinkValid} onClick={insertLink} className={cn(BUTTON_SECONDARY, FOCUS_RING)}>
                        {t('landing_editor.html_text.link.insert')}
                    </button>
                </div>
            )}
            <div
                ref={areaRef}
                id={id}
                role="textbox"
                aria-multiline="true"
                aria-label={label}
                aria-describedby={describedBy}
                aria-invalid={invalid ? true : undefined}
                lang={locale}
                contentEditable
                suppressContentEditableWarning
                spellCheck
                onInput={emit}
                onBlur={emit}
                className={cn(EDITABLE_HTML, FOCUS_RING)}
            />
            <p id={`${id}-hint`} className="text-sm text-text-muted">
                {t('landing_editor.html_text.visual.hint')}
            </p>
        </div>
    );
}

/** Área editable del editor visual: caja con borde y los títulos, listas y citas con su aspecto. */
const EDITABLE_HTML =
    'min-h-40 w-full rounded-xl border border-border-input bg-surface px-3 py-2 text-base leading-relaxed text-text [&>*+*]:mt-3 [&_h2]:font-display [&_h2]:text-2xl [&_h2]:font-bold [&_h3]:font-display [&_h3]:text-xl [&_h3]:font-bold [&_h4]:font-display [&_h4]:text-lg [&_h4]:font-bold [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:list-decimal [&_ol]:pl-6 [&_blockquote]:border-s-4 [&_blockquote]:border-border-input [&_blockquote]:ps-4 [&_blockquote]:italic [&_a]:text-primary [&_a]:underline [&_img]:h-auto [&_img]:max-w-full';

function CodePanel({ id, label, value, locale, describedBy, invalid, onChange, t }: PanelProps) {
    const areaRef = useRef<HTMLTextAreaElement>(null);

    const apply = (result: { value: string; selectionStart: number; selectionEnd: number }): void => {
        const area = areaRef.current;

        onChange(result.value);
        requestAnimationFrame(() => {
            area?.focus();
            area?.setSelectionRange(result.selectionStart, result.selectionEnd);
        });
    };

    const selection = (): [number, number] => [
        areaRef.current?.selectionStart ?? value.length,
        areaRef.current?.selectionEnd ?? value.length,
    ];

    const wrap = (open: string, close: string): void => {
        const [start, end] = selection();

        apply(wrapSelection(value, start, end, open, close));
    };

    const insert = (snippet: string): void => {
        const [start, end] = selection();

        apply(insertAtCursor(value, start, end, snippet));
    };

    return (
        <div className="flex flex-col gap-2">
            <div role="toolbar" aria-label={t('landing_editor.html_text.code.tools')} className="flex flex-wrap gap-2">
                <button
                    type="button"
                    onClick={() => wrap('<strong>', '</strong>')}
                    className={cn(BUTTON_SECONDARY, TOOLBAR_BUTTON, FOCUS_RING, 'font-mono', 'font-bold')}
                >
                    {t('landing_editor.html_text.code.b')}
                </button>
                <button
                    type="button"
                    onClick={() => wrap('<em>', '</em>')}
                    className={cn(BUTTON_SECONDARY, TOOLBAR_BUTTON, FOCUS_RING, 'font-mono', 'italic')}
                >
                    {t('landing_editor.html_text.code.i')}
                </button>
                <button
                    type="button"
                    onClick={() => wrap('<a href="https://">', '</a>')}
                    className={cn(BUTTON_SECONDARY, TOOLBAR_BUTTON, FOCUS_RING, 'font-mono')}
                >
                    {t('landing_editor.html_text.code.link')}
                </button>
                <button
                    type="button"
                    onClick={() => wrap('<del>', '</del>')}
                    className={cn(BUTTON_SECONDARY, TOOLBAR_BUTTON, FOCUS_RING, 'font-mono', 'line-through')}
                >
                    {t('landing_editor.html_text.code.del')}
                </button>
                <button
                    type="button"
                    onClick={() => insert('<img src="https://" alt="">')}
                    className={cn(BUTTON_SECONDARY, TOOLBAR_BUTTON, FOCUS_RING, 'font-mono')}
                >
                    {t('landing_editor.html_text.code.img')}
                </button>
                <button
                    type="button"
                    onClick={() => apply({ value: closeOpenTags(value), selectionStart: value.length, selectionEnd: value.length })}
                    className={cn(BUTTON_SECONDARY, TOOLBAR_BUTTON, FOCUS_RING, 'font-mono')}
                >
                    {t('landing_editor.html_text.code.close')}
                </button>
            </div>
            <label htmlFor={`${id}-code`} className="text-sm font-medium text-text">
                {t('landing_editor.html_text.code.label', { field: label })}
            </label>
            <textarea
                ref={areaRef}
                id={`${id}-code`}
                lang={locale}
                rows={12}
                spellCheck={false}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-describedby={describedBy}
                aria-invalid={invalid ? true : undefined}
                className={cn(FORM_CONTROL, 'font-mono text-sm')}
            />
            <p id={`${id}-hint`} className="text-sm text-text-muted">
                {t('landing_editor.html_text.code.hint')}
            </p>
        </div>
    );
}
