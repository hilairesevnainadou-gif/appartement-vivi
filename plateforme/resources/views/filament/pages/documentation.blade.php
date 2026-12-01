{{--
    Documentation technique : un onglet par document, puis un chapitre à la fois (titres « ## » du Markdown).
    Gauche : sommaire avec recherche (titres et contenu des chapitres). Droite : le chapitre, « Précédent / Suivant ».
    Téléphone : le sommaire devient une liste déroulante au-dessus du chapitre.
--}}
@php use App\Filament\Pages\Documentation; @endphp
<x-filament-panels::page>
    <style>
        .dv{display:grid;grid-template-columns:290px minmax(0,1fr);gap:20px;align-items:start}
        .dv-onglets{display:flex;gap:6px;padding:6px;overflow-x:auto;scrollbar-width:none;background:#fff;border:1px solid var(--vivi-line);border-radius:16px;box-shadow:var(--vivi-shadow-sm)}
        .dv-onglet{display:inline-flex;align-items:center;gap:8px;flex:none;padding:10px 16px;border-radius:12px;font-weight:600;font-size:.9rem;color:var(--vivi-body);text-decoration:none}
        .dv-onglet .fi-icon{color:var(--vivi-teal-600)}
        .dv-onglet:hover{background:var(--vivi-teal-50)}
        .dv-onglet.is-actif{background:var(--vivi-teal-700);color:#fff}
        .dv-onglet.is-actif .fi-icon{color:#fff}

        /* Sommaire : collé, avec son propre défilement */
        .dv-sommaire{position:sticky;top:80px;display:flex;flex-direction:column;max-height:calc(100vh - 110px);background:#fff;border:1px solid var(--vivi-line);border-radius:16px;box-shadow:var(--vivi-shadow-sm);overflow:hidden}
        .dv-sommaire__tete{padding:12px;border-bottom:1px solid var(--vivi-line)}
        .dv-sommaire__tete input{width:100%;border:1px solid var(--vivi-line-strong);border-radius:999px;padding:8px 14px;font:inherit;font-size:.86rem;background:var(--vivi-sand);outline:none;color:var(--vivi-ink)}
        .dv-sommaire__tete input:focus{border-color:var(--vivi-teal-600);background:#fff}
        .dv-sommaire ol{list-style:none;margin:0;padding:6px;overflow-y:auto;flex:1;min-height:0}
        .dv-lien{display:flex;gap:10px;align-items:baseline;padding:8px 10px;border-radius:10px;font-size:.86rem;line-height:1.35;color:var(--vivi-body);text-decoration:none}
        .dv-lien:hover{background:var(--vivi-teal-50)}
        .dv-lien.is-actif{background:var(--vivi-teal-700);color:#fff;font-weight:600}
        .dv-lien__num{flex:none;min-width:20px;font-size:.75rem;font-weight:700;color:var(--vivi-teal-600)}
        .dv-lien.is-actif .dv-lien__num{color:#cfe9e7}
        .dv-sous{list-style:none;margin:2px 0 6px 30px;padding:0;border-left:2px solid var(--vivi-teal-100)}
        .dv-sous a{display:block;padding:4px 10px;font-size:.8rem;color:var(--vivi-muted);text-decoration:none}
        .dv-sous a:hover{color:var(--vivi-teal-700)}
        .dv-aucun{padding:14px;font-size:.85rem;color:var(--vivi-muted)}
        .dv-pied{padding:10px 14px;border-top:1px solid var(--vivi-line);font-size:.75rem;color:var(--vivi-muted)}

        /* Chapitre */
        .dv-chapitre{background:#fff;border:1px solid var(--vivi-line);border-radius:16px;box-shadow:var(--vivi-shadow-sm);min-width:0}
        .dv-chapitre__tete{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 22px;border-bottom:1px solid var(--vivi-line);font-size:.8rem;color:var(--vivi-muted)}
        .dv-chapitre__corps{padding:4px 26px 8px}
        .dv-nav{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:14px 22px;border-top:1px solid var(--vivi-line)}
        .dv-bouton{display:inline-flex;align-items:center;gap:6px;max-width:48%;height:44px;padding:0 18px;border-radius:12px;font-size:.88rem;font-weight:600;text-decoration:none;transition:background-color .15s,border-color .15s,color .15s}
        .dv-bouton small{flex:none;font-size:.88rem;font-weight:500;opacity:.8}
        .dv-bouton strong{font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .dv-bouton:focus-visible{outline:3px solid var(--vivi-orange-400);outline-offset:2px}
        .dv-bouton--precedent{background:#fff;border:1.5px solid var(--vivi-teal-700);color:var(--vivi-teal-700)}
        .dv-bouton--precedent:hover{background:var(--vivi-teal-50)}
        .dv-bouton--suivant{margin-left:auto;background:var(--vivi-teal-700);border:1.5px solid var(--vivi-teal-700);color:#fff}
        .dv-bouton--suivant:hover{background:var(--vivi-teal-800);border-color:var(--vivi-teal-800)}
        .dv-select{display:none}

        .doc-vivi{line-height:1.65;font-size:.95rem;max-width:900px;overflow-wrap:anywhere;color:var(--vivi-body)}
        .doc-vivi h2{font-family:var(--vivi-font-title);font-size:1.4rem;font-weight:700;color:var(--vivi-ink);margin:1.1rem 0 1rem}
        .doc-vivi h3{font-size:1.05rem;font-weight:700;color:var(--vivi-ink);margin:1.6rem 0 .5rem;scroll-margin-top:90px}
        .doc-vivi p,.doc-vivi ul,.doc-vivi ol,.doc-vivi pre,.doc-vivi table{margin:0 0 1rem}
        .doc-vivi ul{list-style:disc;padding-left:1.4rem}
        .doc-vivi ol{list-style:decimal;padding-left:1.4rem}
        .doc-vivi li{margin:.25rem 0}
        .doc-vivi a{color:var(--vivi-teal-700);text-decoration:underline}
        .doc-vivi strong{font-weight:700;color:var(--vivi-ink)}
        .doc-vivi code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:.85em;background:var(--vivi-teal-50);color:var(--vivi-teal-800);padding:.1em .35em;border-radius:4px}
        .doc-vivi pre{background:#0a3d3e;color:#e8f3f2;padding:1rem;border-radius:10px;overflow-x:auto;max-height:420px}
        .doc-vivi pre code{background:none;padding:0;color:inherit}
        .doc-vivi table{display:block;overflow-x:auto;border-collapse:collapse;width:100%;font-size:.88rem}
        .doc-vivi th,.doc-vivi td{border:1px solid var(--vivi-line);padding:.45rem .6rem;text-align:left;vertical-align:top}
        .doc-vivi td:first-child,.doc-vivi th:first-child{white-space:nowrap}
        .doc-vivi th{background:var(--vivi-teal-50);color:var(--vivi-ink);font-weight:700}

        @media (max-width:1024px){
            .dv{grid-template-columns:1fr}
            .dv-sommaire{display:none}
            .dv-select{display:block;width:100%;padding:10px 14px;border:1px solid var(--vivi-line-strong);border-radius:12px;background:#fff;font:inherit;font-weight:600;color:var(--vivi-ink)}
            .dv-chapitre__corps{padding:4px 16px 8px}
            .dv-chapitre__tete,.dv-nav{padding-inline:16px}
            .dv-bouton{height:42px;padding:0 14px}
            .dv-bouton small{display:none}
        }
    </style>

    {{-- Documents --}}
    <nav class="dv-onglets" aria-label="Documents">
        @foreach ($documents as $cle => [$libelle])
            <a href="{{ Documentation::getUrl(['doc' => $cle]) }}" @class(['dv-onglet', 'is-actif' => $onglet === $cle]) @if ($onglet === $cle) aria-current="page" @endif>
                <x-filament::icon :icon="$cle === 'api' ? 'heroicon-o-device-phone-mobile' : 'heroicon-o-server-stack'" style="width:18px;height:18px" />
                {{ $libelle }}
            </a>
        @endforeach
    </nav>

    {{-- Téléphone : choix du chapitre --}}
    <select class="dv-select" aria-label="Chapitre" onchange="location.href = this.value">
        @foreach ($chapitres as $i => $c)
            <option value="{{ Documentation::lienChapitre($onglet, $c['cle']) }}" @selected($i === $index)>{{ $i + 1 }}. {{ $c['court'] }}</option>
        @endforeach
    </select>

    <div class="dv">
        {{-- Sommaire --}}
        <aside class="dv-sommaire" aria-label="Sommaire" x-data="{ q: '', textes: @js(array_column($chapitres, 'recherche')), get vide() { return this.q !== '' && ! this.textes.some(t => t.includes(this.q.toLowerCase())) } }">
            <div class="dv-sommaire__tete">
                <input type="search" x-model="q" placeholder="Rechercher…" aria-label="Rechercher dans la documentation">
            </div>
            <ol x-init="const a = $el.querySelector('.is-actif'); if (a) { $el.scrollTop = a.offsetTop - $el.clientHeight / 3 }">
                @foreach ($chapitres as $i => $c)
                    <li x-show="! q || @js($c['recherche']).includes(q.toLowerCase())">
                        <a href="{{ Documentation::lienChapitre($onglet, $c['cle']) }}" @class(['dv-lien', 'is-actif' => $i === $index]) @if ($i === $index) aria-current="page" @endif>
                            <span class="dv-lien__num">{{ $i + 1 }}</span><span>{{ $c['court'] }}</span>
                        </a>
                        @if ($i === $index && count($sousTitres))
                            <ul class="dv-sous">
                                @foreach ($sousTitres as $ancre => $st)
                                    <li><a href="#{{ $ancre }}">{{ $st }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
                <li class="dv-aucun" x-show="vide" x-cloak>Aucun chapitre ne correspond.</li>
            </ol>
            @if ($misAJour)
                <p class="dv-pied">Fichier mis à jour le {{ $misAJour->translatedFormat('j F Y à H:i') }}</p>
            @endif
        </aside>

        {{-- Chapitre ouvert --}}
        <section class="dv-chapitre" aria-label="{{ $chapitre['titre'] }}">
            <div class="dv-chapitre__tete">
                <span>{{ $titre }}</span>
                <span>Chapitre {{ $index + 1 }} sur {{ count($chapitres) }}</span>
            </div>
            <article class="dv-chapitre__corps doc-vivi">{!! $html !!}</article>
            @if ($precedent || $suivant)
                {{-- Boutons compacts : Précédent (contour) à gauche, Suivant (plein) à droite --}}
                <nav class="dv-nav" aria-label="Chapitres voisins">
                    @if ($precedent)
                        <a class="dv-bouton dv-bouton--precedent" href="{{ Documentation::lienChapitre($onglet, $precedent['cle']) }}" rel="prev" title="Chapitre précédent : {{ $precedent['titre'] }}">
                            <small>Précédent ·</small>
                            <strong>{{ $precedent['court'] }}</strong>
                        </a>
                    @endif
                    @if ($suivant)
                        <a class="dv-bouton dv-bouton--suivant" href="{{ Documentation::lienChapitre($onglet, $suivant['cle']) }}" rel="next" title="Chapitre suivant : {{ $suivant['titre'] }}">
                            <small>Suivant ·</small>
                            <strong>{{ $suivant['court'] }}</strong>
                        </a>
                    @endif
                </nav>
            @endif
        </section>
    </div>
</x-filament-panels::page>
