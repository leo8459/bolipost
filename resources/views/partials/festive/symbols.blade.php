@once
    <svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" aria-hidden="true" style="position:absolute;overflow:hidden">
        <defs>
            <radialGradient id="bp-halo">
                <stop stop-color="#fff6bf" stop-opacity=".85"/>
                <stop offset="1" stop-color="#ffd872" stop-opacity="0"/>
            </radialGradient>
            <linearGradient id="bp-gold" x2=".8" y2="1">
                <stop stop-color="#fff5c2"/><stop offset=".52" stop-color="#ffca59"/><stop offset="1" stop-color="#cf7825"/>
            </linearGradient>
            <g id="bp-glint">
                <path d="M0-7Q1-1 6 0Q1 1 0 7Q-1 1-6 0Q-1-1 0-7" fill="#ffedaa"/>
            </g>
            <g id="bp-star">
                <path d="M0-10 3-3 10-3 5 2 6 9 0 5-6 9-5 2-10-3-3-3Z" fill="url(#bp-gold)"/>
            </g>
            <g id="bp-letter">
                <rect x="-29" y="-19" width="58" height="38" rx="4" fill="#fff7de"/>
                <path d="M-28 17-6-2H6L28 17" fill="#f8e2b7"/>
                <path d="M-28-16 0 5 28-16" fill="#fffdf4" stroke="#e2ae65" stroke-width="2"/>
                <circle cy="4" r="7" fill="#b52039"/><path d="M0 8C-9 2-2-2 0 2 2-2 9 2 0 8" fill="#ffdda1"/>
            </g>
            <g id="bp-gift">
                <rect x="-16" y="-23" width="32" height="23" fill="currentColor" rx="2"/>
                <path d="M-16-16H16" stroke="#000" opacity=".19" stroke-width="4"/>
                <rect x="-18" y="-27" width="36" height="10" fill="currentColor" rx="2"/>
                <path d="M0-27V0" stroke="#ffe390" stroke-width="6"/>
                <path d="M0-27C-26-27-12-45 0-27 26-27 12-45 0-27Z" fill="none" stroke="#ffda75" stroke-width="3"/>
            </g>
            <g id="bp-house">
                <path d="M-21 0V-28L0-46 21-28V0" fill="currentColor"/>
                <path d="M21 0V-27L0-46H30L49-26V0" fill="#163441" opacity=".84"/>
                <path d="M-2-46H30L52-24H20Z" fill="#9dbfc0"/>
                <path d="M-25-24 0-47 22-25H52M0-47H31L52-25" fill="none" stroke="#fff4db" stroke-width="5" stroke-linejoin="round"/>
                <path d="M-5 0V-13Q0-20 5-13V0" fill="#301f2c"/>
                <circle cy="-28" r="5" fill="#ffda78"/>
                <path d="M-14-17v10M13-17v10M29-17v10M40-17v10" stroke="#ffdd89" stroke-width="6"/>
            </g>
            <g id="bp-pine">
                <path d="M-3 0V-18H3V0" fill="#643d34"/>
                <path d="M0-69-15-39-9-41-22-21-14-23-28-6Q0 1 28-6L14-23 22-21 9-41 15-39Z" fill="currentColor"/>
                <path d="M0-68 0-3Q13-2 28-6L14-23 22-21 9-41 15-39Z" fill="#052938" opacity=".3"/>
                <path d="M-14-40Q-3-35 12-42M-20-22Q0-15 19-23M-25-7Q2 0 25-7" fill="none" stroke="#ddf9f6" stroke-width="3.3" stroke-linecap="round"/>
            </g>
            <g id="bp-flower">
                @foreach(range(0, 315, 45) as $angle)
                    <ellipse cy="-9" rx="5.5" ry="9" transform="rotate({{ $angle }})" fill="currentColor"/>
                @endforeach
                <circle r="7" fill="url(#bp-gold)"/><circle r="3" fill="#b75626"/>
            </g>
            <g id="bp-palm">
                <path d="M-4 0Q7-44-8-73Q12-52 5 0" fill="#a86536"/>
                <path d="M-6-69Q-28-87-43-59Q-28-69-6-69Q-33-67-27-43Q-18-61-6-69Q-15-48-1-39L-6-69Q13-43 23-53Q16-63-6-69Q15-66 30-72Q16-88-6-69Q-6-92 14-95Q-7-99-6-69Q-20-93-31-82Z" fill="currentColor"/>
            </g>
            <g id="bp-burst">
                @foreach(range(0, 345, 15) as $angle)
                    <path d="M0-7V-{{ $loop->odd ? 35 : 26 }}m0-6v-2" transform="rotate({{ $angle }})" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                @endforeach
                <circle r="18" fill="url(#bp-halo)"/><use href="#bp-glint"/>
            </g>
            <g id="bp-tower">
                <path d="M-15 0V-62H15V0" fill="#ffe1a9"/>
                <path d="M-17-61Q-15-75 0-78Q15-75 17-61Z" fill="currentColor"/>
                <path d="M0-78V-90M-5-85H5" stroke="#ffe495" stroke-width="2.5"/>
                <path d="M-6-40V-50A6 6 0 0 1 6-50V-40Z" fill="#563045"/>
                <path d="M-18-36H18M-17-61H17" stroke="#cf864c" stroke-width="4"/>
                <circle cy="-23" r="6" fill="#fff9dc"/>
            </g>
        </defs>
    </svg>
@endonce
