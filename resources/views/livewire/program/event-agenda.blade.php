{{--
    Agenda del programa (plan 031, F4 y F5): la cuadrícula día × lugar, el selector de día, el panel de pendientes, los estados
    (error, sin lugares, sin actividades, cargando) y cómo se mueve una actividad: arrastrándola con el ratón o con «Mover…»,
    que es la vía para teclado y pantallas táctiles. El arrastre solo propone día, hora y columna; el servidor decide. Los estilos están en resources/css/filament/admin/agenda.css.
    $failed: la lectura falló; $agenda: AgendaDay (nulo si falló); $event: el evento (zona horaria y formato de hora).
--}}
<section class="agenda" aria-labelledby="agenda-title-{{ $this->getId() }}"
         x-data="{
             dragId: null,
             grab: 0,
             over: null,
             start(event) {
                 const item = event.target.closest('[data-drag-id]');
                 if (! item) { return; }
                 this.dragId = item.dataset.dragId;
                 this.grab = item.dataset.dragKind === 'cell' ? event.clientY - item.getBoundingClientRect().top : 0;
                 event.dataTransfer.setData('text/plain', this.dragId);
                 event.dataTransfer.effectAllowed = 'move';
             },
             hover(event) {
                 const body = event.target.closest('[data-agenda-body]');
                 if (! body || this.dragId === null) { return; }
                 event.preventDefault();
                 event.dataTransfer.dropEffect = 'move';
                 this.over = body.dataset.agendaBody;
             },
             drop(event) {
                 const body = event.target.closest('[data-agenda-body]');
                 if (! body || this.dragId === null) { return; }
                 event.preventDefault();
                 const grid = body.closest('[data-agenda-grid]');
                 const rect = body.getBoundingClientRect();
                 const rows = Number(grid.dataset.rows);
                 const row = Math.max(0, Math.min(rows - 1, Math.round((event.clientY - rect.top - this.grab) / (rect.height / rows))));
                 const minute = Math.min(1439, Number(grid.dataset.start) + row * Number(grid.dataset.step));
                 const time = String(Math.floor(minute / 60)).padStart(2, '0') + ':' + String(minute % 60).padStart(2, '0');
                 const id = this.dragId;
                 this.clear();
                 $wire.drop(id, grid.dataset.date, time, body.dataset.agendaBody);
             },
             clear() { this.dragId = null; this.over = null; }
         }"
         @dragstart="start($event)"
         @dragover="hover($event)"
         @drop="drop($event)"
         @dragend="clear()">
    <h2 id="agenda-title-{{ $this->getId() }}" class="agenda-title">{{ __('program.agenda.title') }}</h2>

    @if ($noticeMessage !== null && $moveActivityId === '')
        @include('livewire.program.agenda.notice')
    @endif

    @if ($failed)
        <div class="agenda-state agenda-state--error" role="alert">
            <p class="agenda-state__title">{{ __('program.agenda.error_title') }}</p>
            <p class="agenda-state__body">{{ __('program.agenda.error_body') }}</p>
        </div>
    @else
        @php
            $columns = $agenda->columns;
            $hasCells = collect($columns)->contains(fn ($column): bool => $column->cells !== []);
            $hasPlaces = collect($columns)->contains(fn ($column): bool => $column->kind !== \App\Support\Program\Agenda\AgendaColumnKind::None);
            $hasPending = $agenda->pending !== [];
            $rows = max(1, intdiv($agenda->endMinute - $agenda->startMinute, max(1, $agenda->stepMinutes)));
        @endphp

        <div class="agenda-toolbar">
            @if ($agenda->days !== [])
                <nav class="agenda-days" aria-label="{{ __('program.agenda.days_label') }}">
                    @foreach ($agenda->days as $day)
                        <button type="button"
                                wire:click="selectDay('{{ $day }}')"
                                class="agenda-day-button"
                                @if ($day === $agenda->date) aria-current="date" @endif
                                aria-label="{{ $this->dayName($day) }}">{{ $this->dayLabel($day) }}</button>
                    @endforeach
                </nav>
            @endif

            <p class="agenda-timezone">{{ __('program.agenda.timezone', ['timezone' => $event->timezone]) }}</p>
        </div>

        <div wire:loading wire:target="selectDay" class="agenda-loading" role="status">{{ __('program.agenda.loading') }}</div>

        @unless ($hasPlaces)
            <div class="agenda-state agenda-state--notice">
                <p class="agenda-state__title">{{ __('program.agenda.no_places_title') }}</p>
                <p class="agenda-state__body">{{ __('program.agenda.no_places_body') }}</p>
                <a class="agenda-link" href="{{ \App\Filament\Resources\Events\EventResource::getUrl('rooms', ['record' => $event]) }}">{{ __('program.agenda.no_places_link') }}</a>
            </div>
        @endunless

        <div class="agenda-layout" wire:loading.class="agenda-busy" wire:target="selectDay">
            <div class="agenda-main">
                @if (! $hasCells && ! $hasPending)
                    <div class="agenda-state agenda-state--empty">
                        <p class="agenda-state__title">{{ __('program.agenda.empty_general_title') }}</p>
                        <p class="agenda-state__body">{{ __('program.agenda.empty_general_body') }}</p>
                    </div>
                @endif

                {{-- Las columnas de los lugares se dibujan también con el día vacío (DT-69). --}}
                @if (! $hasCells && $hasPending)
                    <div class="agenda-state agenda-state--empty">
                        <p class="agenda-state__body">{{ __('program.agenda.empty_day') }}</p>
                    </div>
                @endif

                    <div class="agenda-scroll" tabindex="0" role="region" aria-label="{{ __('program.agenda.grid_label') }}">
                        @php
                            // Una columna con tarjetas que se cruzan crece en proporción a sus carriles, para que cada tarjeta conserve un ancho legible.
                            $laneCounts = array_map(static fn ($column): int => max([1, ...array_map(static fn ($cell): int => $cell->lanes, $column->cells)]), $columns);
                            $template = collect($laneCounts)->map(static fn (int $lanes): string => "minmax(calc(var(--agenda-col) * {$lanes}), {$lanes}fr)")->implode(' ');
                        @endphp
                        <div class="agenda-grid" style="--agenda-cols: {{ count($columns) }}; --agenda-rows: {{ $rows }}; grid-template-columns: var(--agenda-axis) {{ $template }}; min-width: calc(var(--agenda-axis) + var(--agenda-col) * {{ array_sum($laneCounts) }});"
                             data-agenda-grid data-date="{{ $agenda->date }}" data-start="{{ $agenda->startMinute }}" data-step="{{ $agenda->stepMinutes }}" data-rows="{{ $rows }}">
                            <div class="agenda-corner" aria-hidden="true">{{ __('program.agenda.hours') }}</div>

                            @foreach ($columns as $column)
                                <div class="agenda-head" data-agenda-column="{{ $column->key }}">
                                    <span class="agenda-head__name">{{ $this->columnLabel($column) }}</span>
                                    @if ($column->capacity !== null)
                                        <span class="agenda-head__meta">{{ __('program.agenda.capacity', ['count' => $column->capacity]) }}</span>
                                    @endif
                                </div>
                            @endforeach

                            <div class="agenda-axis" aria-hidden="true">
                                @for ($minute = (int) (ceil($agenda->startMinute / 60) * 60); $minute < $agenda->endMinute; $minute += 60)
                                    <span class="agenda-axis__hour" style="--agenda-start: {{ $this->rows($agenda, $minute - $agenda->startMinute) }};">{{ $this->timeLabel($minute) }}</span>
                                @endfor
                            </div>

                            @foreach ($columns as $column)
                                <div class="agenda-body" data-agenda-body="{{ $column->key }}" :class="over === '{{ $column->key }}' ? 'agenda-body--over' : ''">
                                    @foreach ($column->cells as $cell)
                                        @include('livewire.program.agenda.cell', ['cell' => $cell, 'agenda' => $agenda])
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </div>
            </div>

            @include('livewire.program.agenda.pending', ['pending' => $agenda->pending])
        </div>

        @if ($moveActivityId !== '')
            @include('livewire.program.agenda.move', ['agenda' => $agenda])
        @endif
    @endif
</section>
