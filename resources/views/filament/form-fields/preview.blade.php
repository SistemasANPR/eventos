{{-- «Así se ve» del editor del formulario de hospedajes y de patrocinadores: los campos visibles, en su orden, con su etiqueta, su ayuda y su obligatoriedad. Solo se ve; no guarda nada. --}}
@php
    /** @var list<array{label: string, help: ?string, type: string, required: bool, options: list<string>}> $fields */
    $box = 'width: 100%; border: 1px solid rgb(0 0 0 / 0.2); border-radius: 0.5rem; padding: 0.5rem 0.75rem; background: rgb(255 255 255 / 0.6); min-height: 2.25rem;';
@endphp

<div style="display: flex; flex-direction: column; gap: 1rem; max-width: 40rem;" role="group" aria-label="{{ __('form_questions.editor.preview') }}">
    @forelse ($fields as $field)
        <div>
            <div class="fi-fo-field-label-content">
                {{ $field['label'] }}
                @if ($field['required'])
                    <span aria-hidden="true" style="color: rgb(220 38 38);">*</span>
                    <span class="sr-only">({{ __('form_questions.required') }})</span>
                @endif
            </div>

            @switch ($field['type'])
                @case('long_text')
                    <div style="{{ $box }} min-height: 4.5rem;" aria-hidden="true"></div>
                    @break
                @case('checkbox')
                    <div style="display: flex; align-items: center; gap: 0.5rem;" aria-hidden="true">
                        <span style="display: inline-block; width: 1rem; height: 1rem; border: 1px solid rgb(0 0 0 / 0.3); border-radius: 0.25rem;"></span>
                        <span style="opacity: 0.6;">{{ __('form_questions.editor.yes_no') }}</span>
                    </div>
                    @break
                @case('single_choice')
                @case('multiple_choice')
                    @if ($field['options'] !== [])
                        <ul style="margin: 0; padding-left: 1.25rem; list-style: {{ $field['type'] === 'single_choice' ? 'circle' : 'square' }};">
                            @foreach ($field['options'] as $option)
                                <li>{{ $option }}</li>
                            @endforeach
                        </ul>
                    @else
                        <div style="{{ $box }} opacity: 0.6;" aria-hidden="true">{{ __('form_questions.editor.pick') }}</div>
                    @endif
                    @break
                @case('photo')
                @case('file')
                    <div style="{{ $box }} border-style: dashed; text-align: center; opacity: 0.6;" aria-hidden="true">{{ __($field['type'] === 'photo' ? 'form_questions.editor.upload_photo' : 'form_questions.editor.upload_file') }}</div>
                    @break
                @case('rating')
                    <div style="{{ $box }} opacity: 0.6; letter-spacing: 0.15em;" aria-hidden="true">☆☆☆☆☆</div>
                    @break
                @default
                    <div style="{{ $box }}" aria-hidden="true"></div>
            @endswitch

            @if ($field['help'] !== null)
                <p style="margin: 0.25rem 0 0; font-size: 0.875rem; opacity: 0.7;">{{ $field['help'] }}</p>
            @endif
        </div>
    @empty
        <p style="margin: 0; opacity: 0.7;">{{ __('form_questions.editor.preview_empty') }}</p>
    @endforelse
</div>
