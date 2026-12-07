    <style>
        .national-report {
            --pb-navy: #092d55;
            --pb-blue: #154a7d;
            --pb-gold: #ffcf41;
            color: var(--pb-navy);
        }
        .pb-hero {
            display: flex;
            align-items: center;
            gap: clamp(1rem, 3vw, 2.5rem);
            padding: clamp(1rem, 3vw, 2rem);
            border-radius: .85rem;
            background: linear-gradient(115deg, #071f3d, #123e6d);
            color: #fff;
        }
        .pb-brand {
            flex: 0 0 auto;
            padding: .7rem .45rem;
            border-radius: .55rem;
            background: #fff;
        }
        .pb-brand img { display: block; max-width: 100%; height: auto; }
        .pb-hero-copy { flex: 1; }
        .pb-hero h1 { margin: 0; font-size: clamp(1.6rem, 3vw, 2.65rem); font-weight: 800; line-height: 1.05; }
        .pb-hero p { margin: .55rem 0 0; color: #e1edf9; }
        .pb-national {
            min-width: 10rem;
            padding: .6rem 1.1rem;
            border-radius: .55rem;
            background: var(--pb-gold);
            color: #071f3d;
            text-align: center;
            font-size: .82rem;
            font-weight: 700;
        }
        .pb-national strong { display: block; font-size: 2.35rem; line-height: 1.08; font-variant-numeric: tabular-nums; }
        .pb-cutoff {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: .35rem 1rem;
            padding: .6rem .9rem;
            border-radius: .4rem;
            background: #e9f1fa;
            color: #304b65;
            font-size: .87rem;
        }
        .pb-panel { border: 1px solid #d9e4ef; border-radius: .6rem; overflow: hidden; }
        .pb-panel .card-header { padding: 1rem; gap: .5rem; }
        .pb-panel .card-header::after { display: none; }
        .pb-panel h2 { margin: 0; color: var(--pb-navy); font-size: 1.2rem; font-weight: 750; }
        .pb-panel .card-header p { margin: .2rem 0 0; color: #506780; font-size: .9rem; }
        .pb-panel .table th, .pb-panel .table td { vertical-align: middle; padding: .65rem .85rem; }
        .pb-summary thead { background: var(--pb-navy); color: #fff; }
        .pb-panel .table thead th { border: 0; font-size: .82rem; }
        .pb-summary tbody th { width: 42%; }
        .pb-summary tbody td:last-child { overflow-wrap: anywhere; font-size: .9rem; }
        .pb-summary tbody a { display: inline-block; color: var(--pb-blue); }
        .pb-summary tbody a:hover { text-decoration: underline; }
        .pb-summary tbody .fas { color: #8a5800; }
        .pb-summary tbody .pb-selected > * { background: #edf5ff; }
        .pb-summary tbody .pb-selected th { box-shadow: inset .22rem 0 var(--pb-blue); }
        .pb-count {
            display: inline-block;
            min-width: 2.2rem;
            padding: .18rem .55rem;
            border-radius: .35rem;
            background: #fff0c4;
            color: #684000;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .pb-clear { background: #e9f4ee; color: #285e41; }
        .pb-details { max-height: 17rem; overflow: auto; }
        .pb-details thead th { position: sticky; top: 0; background: #edf3f9; }
        .pb-details tbody th { overflow-wrap: anywhere; }
        .pb-recipient {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: .45rem .65rem;
            padding: .55rem 0;
            border-bottom: 1px solid #e1e9f1;
        }
        .pb-recipient-address { min-width: 0; overflow-wrap: anywhere; }
        .pb-add { margin-top: .85rem; }
        .pb-primary { background: var(--pb-blue); color: #fff; }
        .pb-primary:hover:not(:disabled) { background: var(--pb-navy); color: #fff; }
        @media (max-width: 767px) {
            .pb-hero { flex-wrap: wrap; gap: .75rem; }
            .pb-hero-copy { flex-basis: calc(100% - 8rem); }
            .pb-brand img { width: 6rem; }
            .pb-national { display: flex; width: 100%; justify-content: center; align-items: center; flex-wrap: wrap; gap: .55rem; }
            .pb-national strong { font-size: 1.6rem; }
            .pb-panel .table th, .pb-panel .table td { padding: .55rem .45rem; }
            .pb-summary tbody th, .pb-summary tbody td:last-child { font-size: .83rem; }
            .pb-summary tbody .fa-map-marker-alt { display: none; }
            .pb-details tbody th { min-width: 6.7rem; font-size: .83rem; }
        }
    </style>
