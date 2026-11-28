{{--
    Page Paramètres : présentation aux couleurs VIVI (variables de admin.css). Styles en ligne, propres à cette page
    (accroche CONTENT_START limitée à App\Filament\Pages\Parametres), sans recompiler les assets.
--}}
<style>
    /* Onglets : barre blanche collée sous l'en-tête, onglet actif turquoise plein */
    .vivi-parametres > .fi-tabs{position:sticky;top:76px;z-index:6;display:flex;gap:6px;padding:6px;margin-bottom:4px;overflow-x:auto;scrollbar-width:none;
        background:#fff;border:1px solid var(--vivi-line);border-radius:16px;box-shadow:var(--vivi-shadow-sm)}
    .vivi-parametres > .fi-tabs::-webkit-scrollbar{display:none}
    .vivi-parametres .fi-tabs-item{flex:none;gap:8px;padding:10px 16px;border-radius:12px;transition:background-color .15s,color .15s}
    .vivi-parametres .fi-tabs-item .fi-icon{color:var(--vivi-teal-600)}
    .vivi-parametres .fi-tabs-item-label{color:var(--vivi-body);font-weight:600}
    .vivi-parametres .fi-tabs-item:not(.fi-active):hover{background:var(--vivi-teal-50)}
    .vivi-parametres .fi-tabs-item.fi-active{background:var(--vivi-teal-700)}
    .vivi-parametres .fi-tabs-item.fi-active .fi-tabs-item-label,
    .vivi-parametres .fi-tabs-item.fi-active .fi-icon{color:#fff}
    .vivi-parametres .fi-tabs-item:focus-visible{outline:3px solid var(--vivi-orange-400);outline-offset:2px}

    /* Le conteneur des onglets ne fait pas de seconde carte : les sections sont les cartes */
    .vivi-parametres.fi-sc-tabs.fi-contained{background:transparent;box-shadow:none;border:0;--tw-ring-color:transparent}
    .vivi-parametres .fi-sc-tabs-tab{padding:16px 0 0}

    /* Sections : en-tête avec icône dans une pastille turquoise, filet sous l'en-tête */
    .vivi-parametres .fi-section{border-radius:16px}
    .vivi-parametres .fi-section-header{gap:14px;border-bottom:1px solid var(--vivi-line)}
    .vivi-parametres .fi-section-header > .fi-icon{width:40px;height:40px;padding:9px;flex:none;border-radius:12px;background:var(--vivi-teal-50);color:var(--vivi-teal-700)}
    .vivi-parametres .fi-section-header-heading{color:var(--vivi-ink)}
    .vivi-parametres .fi-section-header-description{font-size:.85rem;margin-top:2px}

    /* Libellés et icônes d'aide */
    .vivi-parametres .fi-fo-field-label-content{color:var(--vivi-ink)}
    .vivi-parametres .fi-fo-field-label-ctn ~ * .fi-icon,
    .vivi-parametres .fi-fo-field-label-col .fi-icon{color:var(--vivi-teal-600)}

    /* Groupe « Maximum par propriétaire » : cadre sable, titre discret */
    .vivi-parametres .fi-fieldset{border:1px solid var(--vivi-line);border-radius:14px;background:var(--vivi-sand)}
    .vivi-parametres .fi-fieldset > legend{padding:0 8px;font-size:.8rem;font-weight:600;color:var(--vivi-muted);text-transform:uppercase;letter-spacing:.04em}

    @media (max-width:640px){
        .vivi-parametres > .fi-tabs{top:64px}
        .vivi-parametres .fi-tabs-item{padding:9px 12px}
    }
</style>
