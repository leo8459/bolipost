{{-- Coordinates match the original 1024 × 1536 portrait. --}}
@php
    $style = match ($themeSlug) {
        'estado-plurinacional', 'willka-kuti', 'aniversario-de-la-paz' => 'tejido',
        'carnaval', 'carnaval-de-oruro', 'gran-poder', 'chutillos' => 'entrada',
        'alasitas', 'dia-del-padre', 'aniversario-de-santa-cruz', 'aniversario-de-cochabamba' => 'ala',
        'dia-del-mar' => 'marinero',
        'dia-del-trabajo' => 'casco',
        'dia-del-nino' => 'fiesta',
        default => 'gorra',
    };
    $floral = in_array($themeSlug, ['dia-de-la-madre', 'primavera-y-estudiante', 'todos-santos', 'virgen-de-urcupina', 'virgen-de-cotoca'], true);
@endphp
<svg viewBox="0 0 1024 380" aria-hidden="true" focusable="false">
    <defs>
        <radialGradient id="jm-fabric" cx=".42" cy=".23" r=".78">
            <stop stop-color="var(--bp-primary)"/>
            <stop offset=".62" stop-color="var(--bp-primary)"/>
            <stop offset="1" stop-color="var(--bp-deep)"/>
        </radialGradient>
        <linearGradient id="jm-sheen" x2=".98" y2=".17">
            <stop stop-color="#06112b" stop-opacity=".62"/>
            <stop offset=".1" stop-color="#fff" stop-opacity=".04"/>
            <stop offset=".36" stop-color="#fff" stop-opacity=".27"/>
            <stop offset=".62" stop-color="#fff" stop-opacity=".04"/>
            <stop offset=".88" stop-color="#000" stop-opacity=".17"/>
            <stop offset="1" stop-color="#000" stop-opacity=".46"/>
        </linearGradient>
        <linearGradient id="jm-gold" x2=".18" y2="1">
            <stop stop-color="#fff4b0"/><stop offset=".46" stop-color="#ffc63c"/><stop offset="1" stop-color="#b8620d"/>
        </linearGradient>
        <linearGradient id="jm-ivory" x2=".3" y2="1">
            <stop stop-color="white"/><stop offset=".65" stop-color="#fffaf2"/><stop offset="1" stop-color="#b2b6c4"/>
        </linearGradient>
        <pattern id="jm-knit" width="12" height="12" patternUnits="userSpaceOnUse">
            <path d="M0 0 6 10 12 0" fill="none" stroke="#fff" stroke-opacity=".24" stroke-width="2.5"/>
        </pattern>
        <path id="jm-crown" d="M383 313C360 142 430 44 587 44S867 113 831 341L806 333C707 207 501 192 403 316Z"/>
        <path id="jm-band" d="M379 247C463 132 733 147 834 268Q843 317 817 350C791 327 755 340 718 311C625 241 534 237 438 304Q389 337 382 318Z"/>
        <path id="jm-wide" d="M354 343C281 305 343 233 436 206C551 170 760 214 849 263Q941 319 839 362L815 350Q802 323 788 321Q770 342 718 315C624 247 543 233 437 308L413 323Z"/>
        <g id="jm-feather">
            <path d="M0 0Q-93-61-24-139Q19-123 21-76L8-64 24-68Q28-30 0 0" fill="currentColor"/>
            <path d="M0 0Q-28-51-20-120" fill="none" stroke="#fff" stroke-opacity=".6" stroke-width="4"/>
            <path d="M-24-139Q19-123 21-76L8-64 24-68Q28-30 0 0Q-34-58-24-139" fill="#000" opacity=".13"/>
        </g>
    </defs>
    <g style="filter:drop-shadow(0 5px 4px #2b12084a)">
        @if($style === 'ala')
            <path d="M380 273 416 76Q424 28 486 38Q590 58 714 41Q775 39 785 100L831 285Z"
                  fill="{{ $themeSlug === 'aniversario-de-santa-cruz' ? 'url(#jm-ivory)' : 'url(#jm-fabric)' }}"/>
            <path d="M411 96Q481 60 574 90T782 102Q701 117 566 101T411 96" fill="#111633" opacity=".25"/>
            <path d="M386 206Q546 125 812 208L827 274Q565 178 380 269Z" fill="var(--bp-accent)"/>
            <path d="M388 211Q547 132 812 212" fill="none" stroke="var(--bp-light)" stroke-width="9"/>
            <use href="#jm-wide" fill="var(--bp-deep)" stroke="var(--bp-deep)" stroke-width="10"/>
            <use href="#jm-wide" fill="{{ $themeSlug === 'aniversario-de-santa-cruz' ? 'url(#jm-ivory)' : 'url(#jm-fabric)' }}"/>
            <use href="#jm-wide" fill="url(#jm-sheen)"/>
            @switch($themeSlug)
                @case('dia-del-padre')
                    <path d="M555 186 490 145Q470 179 485 220L555 187 616 217Q627 190 611 149Z" fill="url(#jm-gold)"/>
                    <rect x="532" y="164" width="38" height="44" rx="12" fill="#f0ad4b"/>
                    @break
                @case('aniversario-de-cochabamba')
                    <use href="#bp-flower" transform="translate(719 197) scale(2.6)" color="#8edaff"/>
                    @break
                @case('aniversario-de-santa-cruz')
                    <path d="M692 161 741 205 811 160 786 239 731 221 687 234Z" fill="#11844c"/>
                    <path d="M697 189 741 213 797 188" stroke="#fff" stroke-width="12" fill="none"/>
                    @break
                @default
                    <use href="#bp-house" transform="translate(560 211) scale(1.35)" color="#db5c37"/>
            @endswitch
        @elseif($style === 'marinero')
            <path d="M380 272 319 121C297 34 469 14 601 27S917 60 884 150L829 288Z" fill="url(#jm-ivory)"/>
            <path d="M332 147Q433 64 865 167" stroke="#abb1c0" stroke-width="5" fill="none"/>
            <use href="#jm-band" fill="#112f56"/>
            <path d="M383 255C478 149 737 156 830 276" stroke="url(#jm-gold)" stroke-width="10" fill="none"/>
            <g transform="translate(593 113) rotate(4)" fill="none" stroke="#123f69" stroke-width="10">
                <circle cy="-41" r="12"/><path d="M0-29V49M-28-21H28M-48 5Q0 94 48 5M-55 19-51-6-31 8M55 19 51-6 31 8"/>
            </g>
        @elseif($style === 'casco')
            <use href="#jm-crown" fill="url(#jm-gold)"/>
            <path d="M466 204Q456 103 508 70M688 79Q748 113 743 217" fill="none" stroke="#ffe592" stroke-width="20" stroke-linecap="round"/>
            <path d="M530 200Q526 87 563 32L648 38Q676 95 655 211" fill="url(#jm-gold)" stroke="#c27617" stroke-width="6"/>
            <use href="#jm-wide" fill="url(#jm-gold)" stroke="#ac6015" stroke-width="6"/>
            <use href="#jm-wide" fill="url(#jm-sheen)"/>
            <rect x="553" y="85" width="87" height="80" rx="16" fill="#fff"/>
            <path d="M596 96V154M566 125H626" stroke="#09815a" stroke-width="17"/>
        @else
            <use href="#jm-crown" fill="url(#jm-fabric)"/>
            @if($style === 'tejido')
                <path d="M410 177Q414 19 616 26Q795 39 805 192Z" fill="var(--bp-primary)"/>
                <circle cx="601" cy="36" r="42" fill="var(--bp-accent)"/>
                <circle cx="591" cy="27" r="26" fill="#fff" opacity=".16"/>
                <path d="M402 174Q569 33 809 175" stroke="var(--bp-light)" stroke-width="40" fill="none"/>
                <path d="M399 176Q569 35 812 177" stroke="var(--bp-accent)" stroke-width="25" stroke-dasharray="16 12" fill="none"/>
                <use href="#jm-crown" fill="url(#jm-knit)"/>
            @elseif($style === 'entrada')
                <g transform="translate(599 183)">
                    @foreach([-64,-43,-21,0,21,43,64] as $angle)
                        <use href="#jm-feather" transform="rotate({{ $angle }}) scale(1.12 {{ $loop->even ? 1.34 : 1.1 }})"
                             color="{{ $loop->even ? 'var(--bp-light)' : 'var(--bp-accent)' }}"/>
                    @endforeach
                </g>
            @elseif($style === 'fiesta')
                <path d="M389 255 548 5 829 278Z" fill="#117fb0"/>
                <path d="M466 136 505 73 721 175 789 243Z" fill="#ffcf55"/>
                <circle cx="549" cy="24" r="37" fill="#ff5977"/>
                <circle cx="536" cy="10" r="12" fill="#ffb5c7"/>
            @else
                <ellipse cx="597" cy="48" rx="27" ry="13" fill="var(--bp-accent)"/>
                <path d="M405 232Q393 68 584 49Q791 73 809 247" fill="none" stroke="#ffffff69" stroke-dasharray="6 4" stroke-width="4"/>
            @endif
            <use href="#jm-crown" fill="url(#jm-sheen)"/>
            <use href="#jm-band" fill="var(--bp-accent)"/>
            <use href="#jm-band" fill="url(#jm-sheen)"/>
            <path d="M388 253C485 147 723 161 824 274" stroke="var(--bp-light)" stroke-width="8" fill="none"/>
            @if($floral)
                @foreach([[463,161,.92],[524,126,1.14],[595,112,1.38],[672,133,1.12],[730,171,.92]] as [$x,$y,$size])
                    <use href="#bp-flower" transform="translate({{ $x }} {{ $y }}) scale({{ 2.32*$size }})"
                         color="{{ $loop->even ? 'var(--bp-light)' : match($themeSlug) {
                             'todos-santos' => '#ff942a', 'virgen-de-cotoca' => '#fffbee',
                             'virgen-de-urcupina' => '#88caff', 'dia-de-la-madre' => '#ff789b', default => '#ffe255',
                         } }}"/>
                @endforeach
            @elseif($style === 'entrada')
                <path d="M440 204Q584 108 762 209" stroke="url(#jm-gold)" fill="none" stroke-width="20" stroke-dasharray="6 9"/>
                <g transform="translate(592 154)">
                    <circle r="61" fill="url(#jm-gold)"/>
                    <circle r="50" fill="var(--bp-deep)"/>
                    @if($themeSlug === 'carnaval-de-oruro')
                        <path d="M-37-13Q-5-19 0-4Q6-19 37-13Q35 23 0 33Q-35 23-37-13" fill="#ef4753" stroke="#ffd568" stroke-width="6"/>
                        <path d="M-29-4-8 6M29-4 8 6" stroke="#fffad1" stroke-width="9"/>
                    @elseif($themeSlug === 'gran-poder')
                        <path d="M-17 16V-18L23-27V10" stroke="#ffde8b" stroke-width="9" fill="none"/>
                        <ellipse cx="-26" cy="18" rx="14" ry="11" fill="url(#jm-gold)"/>
                        <ellipse cx="14" cy="12" rx="14" ry="11" fill="url(#jm-gold)"/>
                    @elseif($themeSlug === 'chutillos')
                        <path d="M-42 19-8-26H7L40 19Z" fill="#de6637" stroke="#ffd987" stroke-width="5"/>
                    @else
                        <use href="#bp-star" transform="scale(4.2)"/>
                    @endif
                </g>
            @elseif($themeSlug === 'aniversario-de-bolivia')
                @foreach(['#ed2b42','#ffcf2c','#169456'] as $color)
                    <path d="M405 179Q575 42 811 186" transform="translate(0 {{ 23*$loop->index-27 }})" stroke="{{ $color }}" stroke-width="24" fill="none"/>
                @endforeach
                <use href="#bp-star" transform="translate(591 104) scale(3.6)"/>
            @elseif($themeSlug === 'estado-plurinacional')
                <g transform="translate(552 74) rotate(4)">
                    @foreach(range(0,6) as $row)
                        @foreach(range(0,6) as $col)
                            <rect x="{{ $col*14 }}" y="{{ $row*14 }}" width="14.5" height="14.5" fill="{{ ['#fff6d5','#4db553','#1956a5','#78368d','#e43b40','#ff9234','#ffd536'][($col-$row+7)%7] }}"/>
                        @endforeach
                    @endforeach
                </g>
            @elseif($themeSlug === 'willka-kuti')
                <use href="#bp-burst" transform="translate(592 131) scale(1.88)" color="#fff2af"/>
                <circle cx="592" cy="131" r="44" fill="url(#jm-gold)"/>
            @elseif($themeSlug === 'aniversario-de-la-paz')
                <path d="M490 167 560 90 578 112 611 77 696 168Z" fill="#f2ffff" stroke="#285155" stroke-width="6"/>
                <path d="M487 170 559 121 573 135 613 104 696 170Z" fill="#498592"/>
            @elseif($themeSlug === 'semana-santa')
                <path d="M593 76V174M553 111H633" stroke="url(#jm-gold)" stroke-width="25" stroke-linecap="round"/>
            @elseif($style === 'fiesta')
                <use href="#bp-star" transform="translate(596 126) scale(4.3)"/>
            @endif
        @endif
    </g>
</svg>
