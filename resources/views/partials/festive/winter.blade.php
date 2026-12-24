<circle cx="169" cy="36" r="48" fill="url(#bp-halo)" opacity=".5"/>
<circle cx="169" cy="36" r="20" fill="#fff4cc"/>
<path d="M7 114 121 53 144 66 222 26 290 80 391 37 480 92V128H7Z" fill="#75a9ae" opacity=".55"/>
<path d="M166 55 222 26 266 61 235 48 238 56 216 39 203 46 205 40Z" fill="#d7f1ee"/>
<path d="M0 127Q99 65 198 85T480 62V128H0" fill="#568a8b"/>
@foreach([[93,103,.55],[117,100,.8],[186,98,.58],[264,90,.81],[302,98,.72],[444,101,1.2],[472,106,.89]] as [$x,$y,$size])
    <use href="#bp-pine" transform="translate({{ $x }} {{ $y }}) scale({{ $size }})" color="#155552"/>
@endforeach
<use href="#bp-house" transform="translate(145 103) scale(.74)" color="#9b3942"/>
<use href="#bp-house" transform="translate(217 101) scale(1.1)" color="#bb383e"/>
<path d="M222 46Q238 39 222 31T231 15" stroke="white" stroke-width="4" stroke-linecap="round" fill="none" opacity=".4"/>
<path d="M0 128Q89 89 171 98T332 94T480 97V128" fill="#c5e8ed"/>
<path d="M0 128Q119 105 176 115T333 105T480 107V128" fill="#f5fffb"/>
<use href="#bp-pine" transform="translate(84 118) scale(1.1)" color="#125649"/>
<use href="#bp-pine" transform="translate(54 124) scale(.66)" color="#22806a"/>
<g transform="translate(348 116)">
    <ellipse cy="-2" rx="64" ry="6" fill="#408398" opacity=".32"/>
    <path d="M-6 0v-19H6V0" fill="#70402b"/>
    @foreach([[0,-11,47],[0,-35,37],[0,-56,27]] as [$x,$y,$w])
        <g transform="translate(0 {{ $y }})">
            <path d="M0-44Q-12-16-{{ $w }} 0Q0 18 {{ $w }} 0Q12-16 0-44" fill="{{ ['#075039','#087252','#109768'][$loop->index] }}"/>
            <path d="M-{{ $w-5 }}-4Q0 12 {{ $w-5 }}-4" fill="none" stroke="#ffdc7c" stroke-width="1.8"/>
            @foreach([-1,-.5,0,.5,1] as $point)
                <circle cx="{{ ($w-6)*$point }}" cy="{{ 5-8*$point*$point }}" r="6" fill="url(#bp-halo)"/>
                <circle cx="{{ ($w-6)*$point }}" cy="{{ 5-8*$point*$point }}" r="2" fill="#fffbd5"/>
            @endforeach
            <circle cx="-10" cy="-10" r="4" fill="#fc4155"/><circle cx="8" cy="-16" r="3.6" fill="#ffda68"/>
            <circle cx="16" cy="-6" r="3" fill="#ff6f7d"/>
        </g>
    @endforeach
    <circle cy="-100" r="21" fill="url(#bp-halo)"/><use href="#bp-star" y="-100"/>
</g>
<use href="#bp-gift" transform="translate(302 119) scale(.82)" color="#d82f43"/>
<use href="#bp-gift" transform="translate(323 123) scale(.56)" color="#359b8b"/>
<use href="#bp-gift" transform="translate(379 122) scale(.72)" color="#c32743"/>
<g transform="translate(419 86)">
    <path d="M0 31V0" stroke="#593337" stroke-width="7"/>
    <path d="M-19 4V-17A13 13 0 0 1-6-30H12A13 13 0 0 1 25-17V4Z" fill="#a51b35"/>
    <path d="M-19 4V-17A13 13 0 0 1 7-17V4Z" fill="#e4444a"/>
    <path d="M-15-16H3" stroke="#511f30" stroke-width="4"/>
    <use href="#bp-letter" transform="translate(-6 -11) rotate(9) scale(.29)"/>
    <path d="M-17-25Q-15-33 8-31T24-25" stroke="#efffff" stroke-width="5" fill="none" stroke-linecap="round"/>
    <path d="M15-10V-41H27V-33H15" stroke="#ffcf6d" stroke-width="3" fill="#e93742"/>
</g>
@foreach([[38,19,7],[95,40,10],[266,24,7],[402,16,9],[458,37,12]] as [$x,$y,$r])
    <g transform="translate({{ $x }} {{ $y }})">
        <path d="M0 0V-45" stroke="#ffdc8b"/>
        <rect x="-3" y="-{{ $r+3 }}" width="6" height="6" fill="#ffd575"/>
        <circle r="{{ $r }}" fill="{{ $loop->odd ? '#ce2640' : 'url(#bp-gold)' }}"/>
        <path d="M-{{ $r }} 0Q0 5 {{ $r }} 0" fill="none" stroke="#fff2c1" stroke-width="2"/>
        <circle cx="-3" cy="-4" r="2" fill="white" opacity=".75"/>
    </g>
@endforeach
<g class="bp-snow">
    @for($i = 1; $i <= 68; $i++)
        <circle cx="{{ $i*83%480 }}" cy="{{ ($i*47)%152-24 }}" r="{{ .7+($i%4)*.33 }}" fill="white"/>
    @endfor
</g>
