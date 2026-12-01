{{--
    Modal «Mover…» (plan 031, F5; CA-031-26): día, hora y lugar con teclado, sin arrastrar. Llama a la misma `MoveActivity`
    que el arrastre, con las mismas reglas y mensajes. El foco queda atrapado dentro y Escape lo cierra.
--}}
<div class="agenda-modal" role="dialog" aria-modal="true" aria-labelledby="agenda-move-title-{{ $this->getId() }}"
     x-data x-trap.noscroll="true" @keydown.escape.window="$wire.closeMove()">
    <form class="agenda-modal__panel" wire:submit="confirmMove">
        <h3 id="agenda-move-title-{{ $this->getId() }}" class="agenda-modal__title">{{ __('program.agenda.move_title') }}</h3>

        @if ($noticeMessage !== null)
            @include('livewire.program.agenda.notice')
        @endif

        <label class="agenda-field">
            <span>{{ __('program.agenda.move_day') }}</span>
            <input type="date" wire:model="moveDate" required>
        </label>

        <label class="agenda-field">
            <span>{{ __('program.agenda.move_time') }}</span>
            <input type="time" wire:model="moveTime" step="{{ $agenda->stepMinutes * 60 }}" required>
        </label>

        <label class="agenda-field">
            <span>{{ __('program.agenda.move_place') }}</span>
            <select wire:model="moveRoom">
                <option value="">{{ __('program.agenda.column_none') }}</option>
                @foreach ($agenda->places as $place)
                    <option value="{{ $place->id }}">{{ $place->name }}@if ($place->external) · {{ __('program.agenda.column_external') }}@endif</option>
                @endforeach
            </select>
        </label>

        <p class="agenda-modal__hint">{{ __('program.agenda.move_hint') }}</p>

        <div class="agenda-modal__actions">
            <button type="button" class="agenda-button" wire:click="closeMove">{{ __('program.agenda.move_cancel') }}</button>
            <button type="submit" class="agenda-button agenda-button--primary" wire:loading.attr="disabled" wire:target="confirmMove">{{ __('program.agenda.move_confirm') }}</button>
        </div>
    </form>
</div>
