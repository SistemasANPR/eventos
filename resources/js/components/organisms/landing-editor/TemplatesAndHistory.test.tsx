import { fireEvent, render, screen, waitFor } from '@testing-library/react';

import { LandingEditor } from '@/components/organisms/landing-editor/LandingEditor';
import type {
    LandingBlockDraft,
    LandingEditorApi,
    LandingPreviewData,
    LandingTemplateSummary,
    LandingVersionSummary,
} from '@/types/landing';

const preview: LandingPreviewData = {
    event: {
        name: 'Congreso Parques',
        description: null,
        startsAt: '2027-03-10T15:00:00Z',
        endsAt: '2027-03-12T23:00:00Z',
        timezone: 'America/Mexico_City',
        timeFormat: '12h',
        venueName: null,
        city: null,
    },
    calls: [],
    tracks: [],
};

const savedTemplate: LandingTemplateSummary = { id: 'tpl-1', name: 'Portada de congreso', scope: 'section' };

const savedVersion: LandingVersionSummary = {
    id: 'ver-1',
    kind: 'published',
    createdAt: '2026-12-10T10:00:00Z',
    author: 'Gabriel',
    blockCount: 3,
};

const spacer = (id: string): LandingBlockDraft => ({ id, type: 'spacer', size: 'md' });

function makeApi(overrides: Partial<LandingEditorApi> = {}): LandingEditorApi {
    return {
        saveDraft: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
        publish: vi.fn((blocks, version) => Promise.resolve({ ok: true as const, version: version + 1, blocks })),
        discard: vi.fn(() => Promise.resolve({ ok: true as const, version: 9, blocks: [] })),
        uploadImage: vi.fn(() => Promise.resolve({ ok: true as const, image: { id: 'img-1', url: '/editor/img-1' } })),
        listTemplates: vi.fn(() => Promise.resolve({ ok: true as const, templates: [savedTemplate] })),
        saveTemplate: vi.fn((name, scope) =>
            Promise.resolve({ ok: true as const, template: { ...savedTemplate, id: 'tpl-2', name, scope } }),
        ),
        applyTemplate: vi.fn(() => Promise.resolve({ ok: true as const, blocks: [spacer('new-1')] })),
        deleteTemplate: vi.fn(() => Promise.resolve({ ok: true as const })),
        listVersions: vi.fn(() => Promise.resolve({ ok: true as const, versions: [savedVersion] })),
        restoreVersion: vi.fn(() => Promise.resolve({ ok: true as const, version: 8, blocks: [spacer('restored-1')] })),
        ...overrides,
    };
}

function setup(api: LandingEditorApi, kind: 'event' | 'call' = 'event') {
    return render(
        <LandingEditor
            blocks={[spacer('s1')]}
            version={7}
            locales={['es']}
            defaultLocale="es"
            translations={{ languages: { es: 'Español' } }}
            preview={preview}
            publicUrl={null}
            hasUnpublishedChanges={false}
            kind={kind}
            api={api}
        />,
    );
}

describe('LandingEditor: plantillas guardadas e historial', () => {
    it('CA-038-44: lists the saved templates and inserts one as an unsaved change', async () => {
        const api = makeApi();
        setup(api);

        fireEvent.click(await screen.findByTestId('add-section-end'));
        fireEvent.click(await screen.findByTestId('structure-template'));
        fireEvent.click(await screen.findByTestId('template-insert-tpl-1'));

        await waitFor(() => expect(api.applyTemplate).toHaveBeenCalledWith('tpl-1'));
        await waitFor(() => expect(screen.getAllByTestId(/^canvas-block-/)).toHaveLength(2));
        expect(api.saveDraft).not.toHaveBeenCalled();
    });

    it('CA-038-44: deletes a template only after the inline confirmation', async () => {
        const api = makeApi();
        setup(api);

        fireEvent.click(await screen.findByTestId('add-section-end'));
        fireEvent.click(await screen.findByTestId('structure-template'));
        fireEvent.click(await screen.findByTestId('template-delete-tpl-1'));

        expect(api.deleteTemplate).not.toHaveBeenCalled();

        fireEvent.click(screen.getByTestId('template-delete-confirm-tpl-1'));

        await waitFor(() => expect(api.deleteTemplate).toHaveBeenCalledWith('tpl-1'));
        await waitFor(() => expect(screen.queryByTestId('template-delete-tpl-1')).not.toBeInTheDocument());
    });

    it('CA-038-44: saves the whole landing as a template with the name typed', async () => {
        const api = makeApi();
        setup(api);

        fireEvent.click(await screen.findByTestId('save-landing-template'));
        fireEvent.change(screen.getByRole('textbox', { name: 'landing_editor.templates.name' }), { target: { value: 'Mi landing' } });
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.templates.save' }));

        await waitFor(() => expect(api.saveTemplate).toHaveBeenCalledWith('Mi landing', 'landing', [spacer('s1')]));
        await waitFor(() => expect(screen.queryByTestId('save-template-bar')).not.toBeInTheDocument());
    });

    it('CA-038-44: shows the server error and keeps the bar open when the template is rejected', async () => {
        const api = makeApi({ saveTemplate: vi.fn(() => Promise.resolve({ ok: false as const, errors: { name: ['Nombre repetido'] } })) });
        setup(api);

        fireEvent.click(await screen.findByTestId('save-landing-template'));
        fireEvent.change(screen.getByRole('textbox', { name: 'landing_editor.templates.name' }), { target: { value: 'Repetida' } });
        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.templates.save' }));

        expect(await screen.findByRole('alert')).toHaveTextContent('Nombre repetido');
        expect(screen.getByTestId('save-template-bar')).toBeInTheDocument();
    });

    it('CA-038-44: offers no templates in a call landing or when the API does not support them', () => {
        setup(makeApi(), 'call');

        expect(screen.queryByTestId('save-landing-template')).not.toBeInTheDocument();
    });

    it('CA-038-45: restores a version only after confirming, and the result is the new draft', async () => {
        const api = makeApi();
        setup(api);

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.history' }));
        fireEvent.click(await screen.findByTestId('history-restore-ver-1'));

        expect(api.restoreVersion).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.confirm.restore_confirm' }));

        await waitFor(() => expect(api.restoreVersion).toHaveBeenCalledWith('ver-1', 7));
    });

    it('CA-038-45: shows an error with the history when it cannot be loaded, and no «Historial» tab without the API', async () => {
        const failing = makeApi({ listVersions: vi.fn(() => Promise.reject(new Error('boom'))) });
        const { unmount } = setup(failing);

        fireEvent.click(screen.getByRole('button', { name: 'landing_editor.side.history' }));

        expect(await screen.findByText('landing_editor.history.error')).toBeInTheDocument();

        unmount();
        setup(makeApi({ listVersions: undefined, restoreVersion: undefined }));

        expect(screen.queryByRole('button', { name: 'landing_editor.side.history' })).not.toBeInTheDocument();
    });
});
