{{-- Espace propriétaire : largeur des écrans et menu réductible (styles en ligne, sans recompiler les CSS). --}}
<style>
    /* Grand écran : le contenu occupe la largeur disponible au lieu d'une colonne de 1 120 px centrée */
    @media (min-width:992px){
        .pro-main{padding:28px 32px 48px}
        .pro-wrap{max-width:1680px}
        .pro-shell{transition:grid-template-columns .2s}

        /* Bouton « Réduire le menu » */
        .pro-side__reduire{display:flex;align-items:center;gap:.75rem;min-height:40px;margin:0 0 4px;padding:0 .85rem;border:0;border-radius:12px;
            background:none;color:#8fb5b2;font-size:.85rem;font-weight:500;text-align:left}
        .pro-side__reduire:hover{background:rgba(255,255,255,.08);color:#fff}
        .pro-side__reduire:focus-visible{outline:3px solid var(--vivi-orange-400);outline-offset:2px}
        .pro-side__reduire .bi{font-size:1.1rem}

        /* Menu réduit aux icônes (infobulle : attribut title des liens) */
        .pro-reduit .pro-shell{grid-template-columns:76px minmax(0,1fr)}
        .pro-reduit .pro-side{padding:20px 10px;align-items:stretch}
        .pro-reduit .pro-libelle,
        .pro-reduit .pro-side__label,
        .pro-reduit .pro-side__brand .vivi-brand__text,
        .pro-reduit .pro-nav .soon{display:none}
        .pro-reduit .pro-side__brand{justify-content:center;padding:4px 0 18px}
        .pro-reduit .pro-nav a,.pro-reduit .pro-side__reduire,.pro-reduit .pro-side__foot .retour{justify-content:center;padding:0;gap:0}
        .pro-reduit .pro-nav a .bi,.pro-reduit .pro-side__foot .retour .bi{font-size:1.15rem}
        .pro-reduit .pro-side__reduire .bi{transform:scaleX(-1)}
        .pro-reduit .pro-user{justify-content:center;padding:4px 0}
        .pro-reduit .pro-side__foot .retour{position:relative;width:100%}
        .pro-reduit .pro-side__badge{position:absolute;top:2px;right:8px;margin:0}
    }
    @media (max-width:991.98px){ .pro-side__reduire{display:none} }

    /* Liste des logements : deux colonnes sur les très grands écrans */
    @media (min-width:1600px){
        .pro-listings{grid-template-columns:repeat(2,minmax(0,1fr));align-items:start}
    }

    /* Cartes de formules : la commission + trois abonnements sur une seule rangée */
    @media (min-width:992px) and (max-width:1599.98px){ .plans.plans--4{grid-template-columns:repeat(2,minmax(0,1fr))} }
    @media (min-width:1600px){ .plans.plans--4{grid-template-columns:repeat(4,minmax(0,1fr))} }
    .plan__type{font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--vivi-teal-700);margin:0 0 .35rem}

    /* Fiche d'un logement */
    .pro-fiche{max-width:880px}
    .pro-fiche__cote{margin-top:16px}
    @media (min-width:1400px){
        .pro-fiche{max-width:1400px}
        /* Informations : Présentation (avec la carte) à gauche, accueil des clients et équipements à droite */
        #p-infos.active{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:16px;align-items:start}
        #p-infos.active > .pro-fiche__cote{margin:0}
    }
</style>
