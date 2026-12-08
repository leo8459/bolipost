<dialog id="{{ $id }}" class="contrato-dialog contrato-buscando" aria-labelledby="{{ $id }}-titulo" aria-describedby="{{ $id }}-detalle">
    <div class="contrato-buscando-ilustracion" aria-hidden="true">
        <span class="contrato-buscando-sombra"></span>
        @php($carteroUrl = asset('images/eventos/cartero-buscando.webp') . '?v=' . filemtime(public_path('images/eventos/cartero-buscando.webp')))
        <img class="contrato-buscando-cartero" src="{{ $carteroUrl }}" width="208" height="208" alt="" draggable="false">
        <img class="contrato-buscando-paquete" src="{{ $carteroUrl }}" width="208" height="208" alt="" draggable="false">
        <span class="contrato-buscando-destello"></span>
    </div>
    <div class="contrato-buscando-contenido">
        <h2 id="{{ $id }}-titulo" tabindex="-1" autofocus>{{ $title }}</h2>
        <p id="{{ $id }}-detalle">{{ $message }}</p>
        <div class="contrato-buscando-progreso" aria-hidden="true"></div>
    </div>
</dialog>
