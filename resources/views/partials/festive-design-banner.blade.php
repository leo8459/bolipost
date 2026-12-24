@if($activeDesignTheme !== 'off')
@php($theme = \App\Support\FestiveDesign::details($activeDesignTheme))
<div class="bp-postcard {{ $bannerClass ?? '' }}">
    @include('partials.festive.scene', ['slug' => $activeDesignTheme])
    <div class="bp-postcard__stamp" aria-hidden="true">
        <svg viewBox="0 0 80 80">
            <use href="#bp-letter" transform="translate(40 40) rotate(-8)"/>
            <use href="#bp-glint" x="20" y="12"/><use href="#bp-glint" x="67" y="63"/>
            @if($activeDesignTheme === 'navidad')
                <path d="M57 21Q54 6 71 4L68 10 73 14Z M57 21Q70 15 78 28L69 27 65 33Z" fill="#75cf91"/>
                <circle cx="53" cy="20" r="5" fill="#ce1b36"/><circle cx="61" cy="22" r="5" fill="#f34747"/>
            @endif
        </svg>
    </div>
    <div class="bp-postcard__copy">
        <strong>{{ $theme['greeting'] }}</strong>
        <span>{{ $theme['message'] }}</span>
    </div>
</div>
@endif
