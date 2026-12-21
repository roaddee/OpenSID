{{-- Satima: setengah candi bentar (sisi dalam tegak, bertingkat mengecil ke atas). $sisi = 'kiri' | 'kanan' (dicerminkan lewat CSS). --}}
<svg class="sg-{{ $sisi }}" viewBox="0 0 300 820" preserveAspectRatio="xMaxYMax meet" aria-hidden="true" focusable="false">
    <defs>
        <pattern id="sg-bata-{{ $sisi }}" width="28" height="14" patternUnits="userSpaceOnUse">
            <rect width="28" height="14" fill="#a8482c"/>
            <path d="M0 13.5H28M14 0V7M0 7H28M0 7V14M28 7V14" stroke="#8c3a22" stroke-width="1"/>
        </pattern>
    </defs>
    <path d="M20 820V700H300V820Z" fill="url(#sg-bata-{{ $sisi }})"/>
    <rect x="10" y="688" width="290" height="16" fill="#3a2b24"/>
    <path d="M50 688V470H300V688Z" fill="url(#sg-bata-{{ $sisi }})"/>
    <rect x="70" y="510" width="80" height="140" rx="2" fill="#3a2b24" opacity=".9"/>
    <path d="M80 520h60v120h-60z" fill="none" stroke="#c9a27a" stroke-width="2" opacity=".6"/>
    <rect x="40" y="456" width="260" height="16" fill="#3a2b24"/>
    <path d="M80 456V370H300V456Z" fill="url(#sg-bata-{{ $sisi }})"/>
    <rect x="70" y="358" width="230" height="14" fill="#3a2b24"/>
    <path d="M110 358V282H300V358Z" fill="url(#sg-bata-{{ $sisi }})"/>
    <rect x="100" y="270" width="200" height="14" fill="#3a2b24"/>
    <path d="M140 270V202H300V270Z" fill="url(#sg-bata-{{ $sisi }})"/>
    <rect x="130" y="190" width="170" height="13" fill="#3a2b24"/>
    <path d="M170 190V132H300V190Z" fill="url(#sg-bata-{{ $sisi }})"/>
    <rect x="160" y="121" width="140" height="12" fill="#3a2b24"/>
    <path d="M200 121V74H300V121Z" fill="url(#sg-bata-{{ $sisi }})"/>
    <rect x="192" y="64" width="108" height="11" fill="#3a2b24"/>
    <path d="M228 64V30H300V64Z" fill="url(#sg-bata-{{ $sisi }})"/>
    <path d="M244 30L262 0H300V30Z" fill="#3a2b24"/>
    <g fill="#e6c9a3" opacity=".85">
        <path d="M50 470c-10-6-14-16-10-28 8 4 13 14 10 28z"/>
        <path d="M80 372c-9-6-12-15-8-26 7 4 11 13 8 26z"/>
        <path d="M110 284c-8-5-11-14-7-24 6 4 10 12 7 24z"/>
        <path d="M140 204c-7-5-10-12-6-21 6 4 9 11 6 21z"/>
        <path d="M170 134c-6-4-8-11-5-18 5 3 7 9 5 18z"/>
        <path d="M200 76c-5-4-7-9-4-15 4 3 6 8 4 15z"/>
    </g>
</svg>
