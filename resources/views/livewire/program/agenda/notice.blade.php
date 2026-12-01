{{--
    Resultado del último movimiento (plan 031, F5): éxito, aviso (ponente repetido o cupo mayor que la capacidad) o error
    (lugar ocupado, dato inválido). Lleva texto además del color y se anuncia a los lectores de pantalla.
--}}
<div class="agenda-state agenda-notice agenda-notice--{{ $noticeType }}" role="{{ $noticeType === 'error' ? 'alert' : 'status' }}" data-agenda-notice="{{ $noticeType }}">
    <p class="agenda-state__title">{{ $noticeMessage }}</p>
    @foreach ($noticeLines as $line)
        <p class="agenda-state__body">{{ $line }}</p>
    @endforeach
</div>
