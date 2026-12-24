@include('partials.festive.symbols')
<svg class="bp-scene" viewBox="0 0 480 128" preserveAspectRatio="xMaxYMax meet" aria-hidden="true" focusable="false">
    @foreach([[27,45],[84,16],[124,39],[206,13],[266,49],[305,24],[375,34],[439,15],[463,66]] as [$x,$y])
        <use href="#bp-glint" x="{{ $x }}" y="{{ $y }}" opacity="{{ $loop->even ? .65 : 1 }}"/>
    @endforeach
    @if($slug === 'navidad')
        @include('partials.festive.winter')
    @else
        @if($slug !== 'dia-del-mar')
            <circle cx="195" cy="70" r="66" fill="url(#bp-halo)" opacity=".55"/>
            <circle cx="195" cy="70" r="32" fill="var(--bp-light)"/>
            <path d="M0 128 150 57 205 91 260 49 331 95 408 44 480 87V128Z" fill="var(--bp-primary)"/>
            <path d="M110 76 150 57 186 79 158 70 154 76 141 67ZM234 69 260 49 293 70 263 60 251 67 254 61Z" fill="#fff" opacity=".7"/>
            <path d="M0 128Q100 75 191 90T357 81T480 75V128Z" fill="var(--bp-deep)" opacity=".8"/>
            @foreach([[84,117,.52],[135,109,.71],[188,110,.56],[229,107,.73],[425,107,.76]] as [$x,$y,$size])
                <use href="#bp-house" transform="translate({{ $x }} {{ $y }}) scale({{ $size }})" color="{{ $loop->even ? '#db7849' : '#dfa347' }}"/>
            @endforeach
            <path d="M0 128Q94 99 183 110T354 108T480 103V128" fill="var(--bp-deep)"/>
        @endif
        @switch($slug)
            @case('anio-nuevo')
                <use href="#bp-burst" transform="translate(99 56) scale(1.2)" color="#ffc565"/>
                <use href="#bp-burst" transform="translate(233 37) scale(.87)" color="#c9b6ff"/>
                <use href="#bp-burst" transform="translate(427 50) scale(1.18)" color="#ff91b3"/>
                <g transform="translate(330 66)">
                    <circle r="61" fill="url(#bp-gold)"/><circle r="55" fill="#142450" stroke="#fff4cb" stroke-width="2"/>
                    @foreach(range(0, 330, 30) as $angle)
                        <path d="M0-49V-42" transform="rotate({{ $angle }})" stroke="#ffdc8b" stroke-width="3"/>
                    @endforeach
                    <path d="M-14-26 0 0V-39" fill="none" stroke="#fff1b4" stroke-width="4" stroke-linecap="round"/>
                    <circle r="5" fill="#ffce67"/><use href="#bp-star" y="25"/>
                </g>
                @break
            @case('estado-plurinacional')
            @case('aniversario-de-bolivia')
                <g transform="translate(274 12) rotate(-5)">
                    <path d="M0 105V0" stroke="url(#bp-gold)" stroke-width="5"/>
                    <circle r="5" fill="#ffe6a3"/>
                    @if($slug === 'estado-plurinacional')
                        @php($colors = ['#fff6d5','#4db553','#1956a5','#78368d','#e43b40','#ff9234','#ffd536'])
                        @for($row = 0; $row < 7; $row++)
                            @for($col = 0; $col < 7; $col++)
                                <rect x="{{ 2+13*$col }}" y="{{ 4+13*$row }}" width="13.2" height="13.2" fill="{{ $colors[($col-$row+7)%7] }}"/>
                            @endfor
                        @endfor
                    @else
                        @foreach(['#ed3846','#ffce33','#26a167'] as $color)
                            <path transform="translate(1 {{ 4+24*$loop->index }})" d="M0 0C55-19 91 35 160 7V32C91 60 55 6 0 25Z" fill="{{ $color }}"/>
                        @endforeach
                    @endif
                </g>
                <use href="#bp-star" x="220" y="39"/><use href="#bp-star" x="422" y="97"/>
                @break
            @case('carnaval')
            @case('carnaval-de-oruro')
            @case('chutillos')
            @case('gran-poder')
                @foreach(range(1, 27) as $n)
                    <rect x="{{ $n*61%470 }}" y="{{ $n*37%107 }}" width="5" height="10" rx="1" fill="{{ ['#ffca47','#f36f9e','#65edeb'][$n%3] }}" transform="rotate({{ $n%2 ? 24 : -19 }} {{ $n*61%470 }} {{ $n*37%107 }})"/>
                @endforeach
                @if($slug === 'gran-poder')
                    <g transform="translate(294 83) rotate(-18)" fill="url(#bp-gold)">
                        <path d="M-55-4H40Q93-5 114-40V41Q93 4 40 5H-55Z"/>
                        <rect x="-28" y="-1" width="89" height="30" rx="14" fill="none" stroke="#ffca60" stroke-width="8"/>
                        <ellipse cx="114" rx="12" ry="41" fill="#b56123" stroke="#ffda7c" stroke-width="4"/>
                        <path d="M-10 16V-17M7 16V-17M24 16V-17" stroke="#ffdf8e" stroke-width="9"/>
                        <path d="M-55-10V10" stroke="#fff4cb" stroke-width="6"/>
                    </g>
                    <path d="M253 44V18L288 10V35" fill="none" stroke="#ffda7c" stroke-width="5"/>
                    <ellipse cx="246" cy="43" rx="9" ry="6" fill="#ffda7c"/><ellipse cx="281" cy="35" rx="9" ry="6" fill="#ffda7c"/>
                @elseif($slug === 'chutillos')
                    <path d="M90 113 218 22 241 22 366 117Z" fill="#c76944"/>
                    <path d="M90 113 218 22 180 80 241 22 198 113Z" fill="#983e2b"/>
                    <g transform="translate(343 75) rotate(10)">
                        <path d="M-56-23V29A56 16 0 0 0 56 29V-23Z" fill="#c12e47" stroke="#ffc650" stroke-width="5"/>
                        <path d="M-52-15-36 37-18-7 0 41 18-7 36 37 52-15" fill="none" stroke="#ffca63" stroke-width="4"/>
                        <ellipse cy="-23" rx="56" ry="16" fill="#fff0c4" stroke="#ffc650" stroke-width="5"/>
                        <path d="M-19-28-77-63M19-24 61-69" stroke="#ffca78" stroke-width="6" stroke-linecap="round"/>
                    </g>
                @else
                    <g transform="translate(326 71)">
                        @foreach([-1,1] as $side)
                            <g transform="scale({{ $side }} 1)">
                                @if($slug === 'carnaval-de-oruro')
                                    <path d="M30-9Q87-8 74-66Q108-2 49 17Z" fill="url(#bp-gold)"/>
                                    <path d="M0-30Q23-85 56-50L41-43 54-24 0 7" fill="#eb4c36" stroke="#ffd26d" stroke-width="3"/>
                                @else
                                    <path d="M0 0Q-3-59 42-65Q46-26 0 0M28-5Q53-63 100-49Q87-11 28-5" fill="#3bdbc4"/>
                                    <path d="M12-3 34-51M42-14 87-44" stroke="#ffeba2" stroke-width="3"/>
                                @endif
                                <path d="M-1-12Q34-37 80-19Q71 28 31 26L0 43Z" fill="{{ $slug === 'carnaval' ? '#d42f83' : '#be2039' }}" stroke="#ffcc59" stroke-width="4"/>
                                <path d="M13 3Q27-12 59-8Q41 18 13 3Z" fill="#231936" stroke="#ffe8a3" stroke-width="3"/>
                                @if($slug === 'carnaval-de-oruro')
                                    <circle cx="34" cy="0" r="12" fill="#fff4c8"/><circle cx="34" r="7" fill="#1c1c2a"/>
                                    <path d="M0 30 31 22 23 42 15 30 7 45Z" fill="white"/>
                                @endif
                            </g>
                        @endforeach
                        <use href="#bp-star" y="-20"/>
                    </g>
                @endif
                @break
            @case('dia-del-mar')
                <circle cx="154" cy="64" r="38" fill="#ffda88"/>
                <path d="M0 93Q80 72 162 88T320 83T480 90V128H0" fill="#40b4cc"/>
                <path d="M90 77h132l-19 26h-90Z" fill="#122d4c"/>
                <path d="M105 77 119 63H171V53H192V77Z" fill="#fff7db"/>
                <path d="M123 71H164" stroke="#397195" stroke-width="6" stroke-dasharray="6 4"/>
                <path d="M0 108Q79 86 152 104T311 99T480 106V128H0" fill="#1e799b"/>
                <path d="M45 48Q55 45 62 53Q69 44 79 44M214 32Q224 30 233 38Q240 28 251 30" fill="none" stroke="#fff" stroke-width="3"/>
                <g transform="translate(342 65) rotate(12)" stroke="#ffe195" stroke-width="9" fill="none">
                    <circle cy="-41" r="12"/><path d="M0-29V49M-28-21H28M-48 5Q0 94 48 5"/>
                    <path d="M-55 19-51-6-31 8M55 19 51-6 31 8" fill="#ffe195" stroke-width="4"/>
                </g>
                @break
            @case('dia-del-padre')
                <use href="#bp-gift" transform="translate(291 116) scale(2.5)" color="#298ab1"/>
                <use href="#bp-letter" transform="translate(372 77) rotate(12) scale(1.7)"/>
                <path d="M369 52 344 32V61L369 53 394 61V32Z" fill="#cc364b"/><circle cx="369" cy="52" r="8" fill="#a61d37"/>
                @break
            @case('dia-del-nino')
                @foreach([[255,42,'#ffcd51'],[332,28,'#61d9df'],[392,53,'#ff6e91'],[298,60,'#af87fa']] as [$x,$y,$paint])
                    <path d="M{{ $x }} {{ $y }}Q{{ $x-20 }} 94 325 118" stroke="white" fill="none"/>
                    <g transform="translate({{ $x }} {{ $y }}) rotate({{ $x-325 > 0 ? 12 : -12 }})">
                        <ellipse rx="21" ry="26" fill="{{ $paint }}"/><path d="M0 23-4 31H4Z" fill="{{ $paint }}"/>
                        <ellipse cx="-9" cy="-11" rx="4" ry="8" fill="white" opacity=".6" transform="rotate(20)"/>
                    </g>
                @endforeach
                <use href="#bp-letter" transform="translate(326 108) rotate(-7) scale(.86)"/>
                @break
            @case('dia-del-trabajo')
                <g transform="translate(334 66) rotate(-9)">
                    <path d="M-60 13Q-60-45 0-45T60 13Z" fill="url(#bp-gold)"/>
                    <path d="M-15 4-9-52H9L15 4M-36 3-30-38M36 3 30-38" stroke="#ffec9f" stroke-width="6" fill="none"/>
                    <rect x="-77" y="10" width="150" height="16" rx="8" fill="#ffbb38"/>
                    <path d="M-70 27H63" stroke="#cd7324" stroke-width="4"/>
                </g>
                <use href="#bp-letter" transform="translate(240 88) rotate(9) scale(1.4)"/>
                @break
            @case('dia-de-la-madre')
            @case('primavera-y-estudiante')
            @case('todos-santos')
                @foreach([[108,100],[176,105],[254,72],[284,40],[334,29],[377,50],[415,82],[466,106]] as [$x,$y])
                    <path d="M331 128Q{{ $x }} 101 {{ $x }} {{ $y }}" stroke="#98ce99" stroke-width="5" fill="none"/>
                    <use href="#bp-flower" transform="translate({{ $x }} {{ $y }}) scale({{ $loop->even ? .92 : 1.18 }})" color="{{ $loop->even ? '#ffe0be' : ($slug === 'todos-santos' ? '#ffaa34' : '#ff819d') }}"/>
                @endforeach
                @if($slug === 'todos-santos')
                    @foreach([[304,70],[334,46],[363,77]] as [$x,$y])
                        <g transform="translate({{ $x }} {{ $y }})">
                            <rect width="23" height="{{ 117-$y }}" x="-12" fill="#ffe3a3"/>
                            <circle cy="-15" r="30" fill="url(#bp-halo)"/>
                            <path d="M0-4Q-15-10 1-30Q14-12 0-4Z" fill="#fff5c3"/>
                        </g>
                    @endforeach
                @elseif($slug === 'dia-de-la-madre')
                    <use href="#bp-letter" transform="translate(331 85) rotate(-7) scale(1.9)"/>
                @else
                    <path d="M333 119 268 101V54L333 71 400 54V101Z" fill="#fbc561"/>
                    <path d="M333 112Q308 93 275 94V46Q312 48 333 65Q355 48 393 46V94Q358 93 333 112" fill="#fff5db"/>
                    <path d="M333 65V112M281 59 321 71M281 72 321 84M345 71 385 59M345 84 385 72" stroke="#d59a69" stroke-width="3"/>
                @endif
                @break
            @case('willka-kuti')
                <use href="#bp-burst" transform="translate(324 60) scale(1.48)" color="#ffdc65"/>
                <circle cx="324" cy="60" r="37" fill="url(#bp-gold)"/>
                <path d="M229 121V56H248V37H268V22H380V37H400V56H419V121H366V66H282V121Z" fill="#bb6f39" stroke="#ffd798" stroke-width="3"/>
                <path d="M247 61V113M400 61V113M269 37H379M275 47H373" stroke="#804225" stroke-width="5" stroke-dasharray="9 3"/>
                <use href="#bp-star" x="324" y="44"/>
                @break
            @case('aniversario-de-la-paz')
                <path d="M112 96 264 20 286 30 321 7 360 31 378 22 475 98Z" fill="#80a5b5"/>
                <path d="M218 43 264 20 286 30 321 7 360 31 378 22 429 62 382 40 368 50 321 26 306 47 280 41 253 52 264 34Z" fill="#f6fffd"/>
                <path d="M50 0Q252 85 480 22" stroke="#172e40" stroke-width="3" fill="none"/>
                @foreach([[160,36,'#ffd045'],[263,48,'#d5314d'],[393,42,'#42a77d']] as [$x,$y,$paint])
                    <g transform="translate({{ $x }} {{ $y }})">
                        <path d="M0-2V16" stroke="#172e40" stroke-width="4"/>
                        <rect x="-21" y="11" width="42" height="35" rx="9" fill="{{ $paint }}"/>
                        <rect x="-18" y="16" width="36" height="18" rx="4" fill="#1d3848"/>
                        <path d="M0 16V35" stroke="#fff" stroke-width="2"/>
                    </g>
                @endforeach
                @break
            @case('aniversario-de-cochabamba')
                <path d="M159 128 318 88 480 126" fill="#69a45c"/>
                <g fill="#fff2d7">
                    <circle cx="326" cy="27" r="10"/>
                    <path d="M310 38 257 33 255 42 309 55 303 97H349L342 55 397 42 395 33 341 38Z"/>
                    <path d="M290 105H362L356 94H297Z"/>
                </g>
                <path d="M326 47 331 91H314Z" fill="#cbb799"/>
                <use href="#bp-flower" x="260" y="105" color="#ff95ac"/><use href="#bp-flower" x="395" y="100" color="#ffa3aa"/>
                @break
            @case('alasitas')
                <g transform="translate(319 66) rotate(-6)">
                    <rect x="-80" y="-43" width="160" height="86" rx="6" fill="#fde2a6"/>
                    <path d="M-71-33H71V33H-71Z" stroke="#ae633c" stroke-dasharray="4 4" stroke-width="2" fill="none"/>
                    <use href="#bp-house" transform="translate(-15 25) scale(1.08)" color="#df584c"/>
                    <circle cx="59" cy="-21" r="6" fill="#c04830"/>
                </g>
                <use href="#bp-gift" transform="translate(405 119) scale(1.36)" color="#e24645"/>
                @break
            @case('semana-santa')
                <path d="M186 128Q318 59 480 117V128Z" fill="#371d46"/>
                @foreach([[266,55,.68],[335,15,1],[410,59,.63]] as [$x,$y,$size])
                    <path transform="translate({{ $x }} {{ $y }}) scale({{ $size }})" d="M0 0V93M-28 26H28" stroke="#ffdf9b" stroke-width="10"/>
                @endforeach
                <path d="M308 36Q335 73 361 36L365 87" stroke="#fff6da" stroke-width="8" fill="none"/>
                @break
            @case('aniversario-de-santa-cruz')
            @case('virgen-de-cotoca')
            @case('virgen-de-urcupina')
                @if($slug !== 'virgen-de-urcupina')
                    <use href="#bp-palm" transform="translate(221 121) scale(1.1)" color="#74cd8a"/>
                    <use href="#bp-palm" transform="translate(449 119) scale(-.9 .9)" color="#5dbd82"/>
                @endif
                <g transform="translate(332 116)">
                    <path d="M-64 0V-56L0-90 64-56V0Z" fill="{{ $slug === 'aniversario-de-santa-cruz' ? '#df8e54' : '#fff1cb' }}"/>
                    <path d="M-60-58 0-90 60-58" stroke="#eab260" stroke-width="6" fill="none"/>
                    <path d="M-15 0V-29A15 15 0 0 1 15-29V0Z" fill="#693e36"/>
                    <circle cy="-61" r="9" fill="#789aaf" stroke="#c48348" stroke-width="3"/>
                    @foreach([-55,55] as $x)
                        <use href="#bp-tower" transform="translate({{ $x }} 0) scale(1 {{ $slug === 'virgen-de-cotoca' ? .82 : 1.2 }})" color="{{ $slug === 'virgen-de-urcupina' ? '#4689be' : '#b95634' }}"/>
                    @endforeach
                </g>
                @if($slug !== 'aniversario-de-santa-cruz')
                    <circle cx="332" cy="16" r="24" fill="url(#bp-halo)"/><use href="#bp-star" x="332" y="16"/>
                    @foreach([257,293,368,408] as $x)
                        <use href="#bp-flower" transform="translate({{ $x }} 113) scale(.68)" color="{{ $slug === 'virgen-de-cotoca' ? '#f6ffff' : '#ffadbf' }}"/>
                    @endforeach
                @endif
                @break
        @endswitch
    @endif
</svg>
