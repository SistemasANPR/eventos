{{--
    Panel de actividades sin programar (plan 031, DA-8). Se arrastran a la cuadrícula o se programan con «Mover…» (F5).
--}}
<aside class="agenda-pending" aria-labelledby="agenda-pending-title-{{ $this->getId() }}">
    <h3 id="agenda-pending-title-{{ $this->getId() }}" class="agenda-pending__title">{{ __('program.agenda.pending_title') }}</h3>
    <p class="agenda-pending__help">{{ __('program.agenda.pending_help') }}</p>

    @if ($pending === [])
        <p class="agenda-pending__empty">{{ __('program.agenda.pending_empty') }}</p>
    @else
        <ul class="agenda-pending__list">
            @foreach ($pending as $item)
                <li class="agenda-pending__item" data-agenda-pending="{{ $item->activityId }}" draggable="true" data-drag-id="{{ $item->activityId }}" data-drag-kind="pending">
                    <span class="agenda-pending__name">{{ $item->title }}</span>
                    @unless ($item->isPublished)
                        <span class="agenda-badge">{{ __('program.agenda.unpublished') }}</span>
                    @endunless
                    @if ($item->speakers !== [])
                        <span class="agenda-pending__speakers">{{ implode(', ', $item->speakers) }}</span>
                    @endif
                    <button type="button" class="agenda-move" wire:click="openMove('{{ $item->activityId }}')" aria-label="{{ __('program.agenda.move_aria', ['title' => $item->title]) }}">{{ __('program.agenda.move') }}</button>
                </li>
            @endforeach
        </ul>
    @endif
</aside>
