{{--
    Assistance VIVI : conversation avec l'assistant automatique, puis l'équipe (à la place de WhatsApp).
    Sans JavaScript : formulaire classique. Avec JavaScript : envoi sans recharger et nouveaux messages toutes les 8 s.
--}}
@php
    use App\Models\ConversationAssistance;
    use App\Services\AssistantVivi;
    $avecEquipe = $conversation->statut === ConversationAssistance::EQUIPE;
    $dernier = $messages->last();
    // « Parler à un conseiller » a déjà son bouton dans l'en-tête : pas de doublon dans les suggestions
    $suggestions = $dernier && $dernier->auteur !== 'utilisateur'
        ? array_values(array_filter($dernier->suggestions ?? [], fn ($s) => $s !== AssistantVivi::CONSEILLER || $avecEquipe))
        : [];
@endphp
<x-layouts.espace titre="Assistance" page="assistance">
    @push('head')
        <style>
            .assist{display:flex;flex-direction:column;background:#fff;border:1px solid var(--vivi-line);border-radius:var(--vivi-radius-lg, 20px);overflow:hidden;
                height:min(74vh, 740px);min-height:480px;box-shadow:var(--vivi-shadow-sm, 0 1px 3px rgba(20,40,42,.06))}

            /* En-tête */
            .assist__tete{display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid var(--vivi-line);background:#fff}
            .assist__logo{position:relative;width:44px;height:44px;border-radius:50%;background:var(--vivi-teal-700);color:#fff;display:grid;place-items:center;font-size:1.2rem;flex:none}
            .assist__logo::after{content:"";position:absolute;right:0;bottom:0;width:12px;height:12px;border-radius:50%;background:#1f9d55;border:2px solid #fff}
            .assist[data-equipe="1"] .assist__logo::after{background:var(--vivi-orange-400)}
            .assist__titre{flex:1;min-width:0}
            .assist__titre strong{display:block;color:var(--vivi-ink);font-size:1rem;line-height:1.2;white-space:nowrap}
            .assist__etat{display:block;font-size:.82rem;color:var(--vivi-muted);line-height:1.3;margin-top:2px}

            /* Fil de discussion */
            .assist__fil{flex:1;overflow-y:auto;padding:18px 16px 8px;display:flex;flex-direction:column;gap:4px;background:var(--vivi-sand, #faf7f2);overscroll-behavior:contain}
            .msg{display:flex;align-items:flex-end;gap:8px;max-width:min(86%, 600px);margin-top:10px}
            .msg--utilisateur{align-self:flex-end;flex-direction:row-reverse}
            .msg__avatar{margin-bottom:21px;width:30px;height:30px;border-radius:50%;flex:none;display:grid;place-items:center;font-size:.9rem;background:var(--vivi-teal-50);color:var(--vivi-teal-700);border:1px solid var(--vivi-teal-100)}
            .msg--equipe .msg__avatar{background:var(--vivi-orange-50, #fff5e6);color:var(--vivi-orange-ink, #7a4500);border-color:var(--vivi-orange-100, #fde7c4)}
            .msg__corps{display:flex;flex-direction:column;min-width:0}
            .msg--utilisateur .msg__corps{align-items:flex-end}
            .msg__nom{font-size:.75rem;font-weight:600;color:var(--vivi-teal-700);margin:0 0 3px 4px}
            .msg--equipe .msg__nom{color:var(--vivi-orange-ink, #7a4500)}
            .bulle{padding:10px 14px;border-radius:18px;line-height:1.5;white-space:pre-line;overflow-wrap:anywhere;font-size:.95rem}
            .msg--assistant .bulle,.msg--equipe .bulle{background:#fff;color:var(--vivi-body);border:1px solid var(--vivi-line);border-bottom-left-radius:6px}
            .msg--equipe .bulle{border-color:var(--vivi-orange-100, #fde7c4);background:#fffdf9}
            .msg--utilisateur .bulle{background:var(--vivi-teal-700);color:#fff;border-bottom-right-radius:6px}
            .bulle a{color:var(--vivi-teal-700);font-weight:600;text-decoration:underline;text-underline-offset:2px}
            .msg--utilisateur .bulle a{color:#fff}
            .assist__ecrit .msg__avatar{margin-bottom:0}
            .msg__heure{font-size:.72rem;color:var(--vivi-muted);margin:4px 6px 0}

            /* L'assistant écrit… */
            .assist__ecrit{display:none}
            .assist.est-occupe .assist__ecrit{display:flex}
            .points{display:inline-flex;gap:4px;padding:14px 16px}
            .points span{width:7px;height:7px;border-radius:50%;background:var(--vivi-teal-400, #64b8b8);animation:points 1.2s infinite ease-in-out}
            .points span:nth-child(2){animation-delay:.15s}.points span:nth-child(3){animation-delay:.3s}
            @keyframes points{0%,80%,100%{opacity:.35;transform:translateY(0)}40%{opacity:1;transform:translateY(-3px)}}
            @media (prefers-reduced-motion:reduce){.points span{animation:none;opacity:.7}}

            /* Suggestions : une seule ligne qui défile */
            .assist__suggestions{display:flex;gap:8px;padding:10px 16px;overflow-x:auto;scrollbar-width:none;background:var(--vivi-sand, #faf7f2)}
            .assist__suggestions::-webkit-scrollbar{display:none}
            .assist__suggestions:empty{display:none}
            .assist__suggestions form{display:contents}
            .sugg{flex:none;white-space:nowrap;border:1.5px solid var(--vivi-teal-700);background:#fff;color:var(--vivi-teal-700);font-weight:600;font-size:.875rem;
                border-radius:999px;padding:.45rem .95rem;min-height:38px;line-height:1.2;transition:background-color .15s,color .15s}
            .sugg:hover{background:var(--vivi-teal-700);color:#fff}
            .sugg:focus-visible{outline:3px solid var(--vivi-orange-400);outline-offset:2px}

            /* Saisie */
            .assist__saisie{display:flex;gap:10px;align-items:flex-end;padding:10px 12px;border-top:1px solid var(--vivi-line);background:#fff}
            .assist__saisie textarea{flex:1;resize:none;min-height:46px;max-height:140px;border-radius:24px;padding:.7rem 1.1rem;background:var(--vivi-sand, #faf7f2);border-color:var(--vivi-line)}
            .assist__saisie textarea:focus{background:#fff}
            .assist__joindre{width:46px;height:46px;flex:none;border-radius:50%;display:grid;place-items:center;border:1.5px solid var(--vivi-teal-700);color:var(--vivi-teal-700);background:#fff;cursor:pointer;font-size:1.15rem;margin:0;transition:background-color .15s,color .15s}
            .assist__joindre:hover{background:var(--vivi-teal-700);color:#fff}
            .assist__joindre:focus-within{outline:3px solid var(--vivi-orange-400);outline-offset:2px}
            .assist__joindre input{position:absolute;width:1px;height:1px;opacity:0;overflow:hidden}
            .assist__fichier{display:flex;align-items:center;gap:8px;padding:8px 12px 0;background:#fff;border-top:1px solid var(--vivi-line)}
            .assist__fichier[hidden]{display:none}
            .assist__fichier + .assist__saisie{border-top:0}
            .assist__puce{display:inline-flex;align-items:center;gap:6px;max-width:100%;padding:5px 6px 5px 12px;border-radius:999px;background:var(--vivi-teal-50, #e8f4f3);color:var(--vivi-teal-800, #0b4645);font-size:.82rem;font-weight:600}
            .assist__puce span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
            .assist__puce button{width:24px;height:24px;flex:none;border:0;border-radius:50%;background:#fff;color:inherit;display:grid;place-items:center;font-size:.7rem}
            .msg__corps .pj{margin-top:4px}
            .msg--utilisateur .msg__corps .pj{align-self:flex-end}
            .assist__envoyer{width:46px;height:46px;min-height:46px;padding:0;border-radius:50%;flex:none;font-size:1.1rem}

            @media (max-width:575.98px){
                .assist-intro{display:none}
                .assist{height:calc(100vh - 200px);height:calc(100dvh - 200px);min-height:400px;border-radius:16px}
                .assist__tete{padding:10px 12px}
                .assist__logo{width:40px;height:40px;font-size:1.05rem}
                .assist__fil{padding:14px 10px 6px}
                .msg{max-width:92%}
                .msg__avatar{width:26px;height:26px;font-size:.8rem}
                .assist__suggestions{padding:8px 10px}
            }
        </style>
    @endpush

    <div class="container py-3 py-lg-4" style="max-width:820px">
        <div class="mb-3">
            <h1 class="page-title mb-1">Assistance</h1>
            <p class="text-soft mb-0 assist-intro">Posez votre question ici : l’assistant répond tout de suite, et un conseiller VIVI prend le relais si besoin.</p>
        </div>

        <section class="assist" id="assist" aria-label="Conversation avec l’assistance VIVI" data-equipe="{{ $avecEquipe ? 1 : 0 }}"
                 data-url-messages="{{ route('assistance.messages') }}" data-url-envoyer="{{ route('assistance.envoyer') }}"
                 data-url-conseiller="{{ route('assistance.conseiller') }}" data-dernier="{{ $dernier?->id ?? 0 }}"
                 data-conseiller="{{ AssistantVivi::CONSEILLER }}">
            <div class="assist__tete">
                <span class="assist__logo" aria-hidden="true"><i class="bi bi-headset"></i></span>
                <div class="assist__titre">
                    <strong>Assistance VIVI</strong>
                    <span class="assist__etat" id="assist-etat">{{ $avecEquipe ? 'Un conseiller vous répond ici' : 'Réponse immédiate' }}</span>
                </div>
                <form method="POST" action="{{ route('assistance.conseiller') }}" id="assist-conseiller-form" @if ($avecEquipe) hidden @endif>
                    @csrf
                    <button class="btn btn-outline-primary btn-sm" type="submit"><i class="bi bi-person" aria-hidden="true"></i><span class="d-none d-sm-inline">Parler à un conseiller</span><span class="d-sm-none">Conseiller</span></button>
                </form>
            </div>

            <div class="assist__fil" id="assist-fil" role="log" aria-live="polite">
                @foreach ($messages as $m)
                    @php $d = $m->enTableau(); $lui = $d['auteur'] !== 'utilisateur'; @endphp
                    <div class="msg msg--{{ $d['auteur'] }}">
                        @if ($lui)<span class="msg__avatar" aria-hidden="true"><i class="bi {{ $d['auteur'] === 'equipe' ? 'bi-person-fill' : 'bi-headset' }}"></i></span>@endif
                        <div class="msg__corps">
                            @if ($lui)<span class="msg__nom">{{ $d['nom'] }}</span>@endif
                            {{-- Sur une seule ligne : la bulle garde les retours à la ligne du message (pre-line) --}}
                            @if ($d['texte'] !== '')<div class="bulle">{!! \App\Support\TexteAssistance::html($d['texte']) !!}</div>@endif
                            @include('partials.piece-jointe', ['f' => $d['fichier']])
                            <span class="msg__heure">{{ $d['heure'] }}</span>
                        </div>
                    </div>
                @endforeach
                <div class="msg msg--assistant assist__ecrit" id="fin">
                    <span class="msg__avatar" aria-hidden="true"><i class="bi bi-headset"></i></span>
                    <div class="bulle points" role="status" aria-label="L’assistance écrit"><span></span><span></span><span></span></div>
                </div>
            </div>

            <div class="assist__suggestions" id="assist-suggestions" aria-label="Questions suggérées">
                @foreach ($suggestions as $s)
                    <form method="POST" action="{{ route('assistance.envoyer') }}">
                        @csrf
                        <input type="hidden" name="texte" value="{{ $s }}">
                        <button class="sugg" type="submit" data-suggestion="{{ $s }}">{{ $s }}</button>
                    </form>
                @endforeach
            </div>

            <div class="assist__fichier" id="assist-fichier" hidden>
                <span class="assist__puce"><i class="bi bi-paperclip" aria-hidden="true"></i><span id="assist-fichier-nom"></span>
                    <button type="button" id="assist-fichier-retirer" aria-label="Retirer le fichier"><i class="bi bi-x-lg" aria-hidden="true"></i></button></span>
            </div>
            <form class="assist__saisie" method="POST" action="{{ route('assistance.envoyer') }}" id="assist-form" enctype="multipart/form-data">
                @csrf
                <label class="assist__joindre" title="Joindre un fichier ({{ \App\Support\PieceJointe::AIDE }})">
                    <i class="bi bi-paperclip" aria-hidden="true"></i><span class="visually-hidden">Joindre un fichier</span>
                    <input type="file" name="fichier" id="assist-joindre" accept="{{ \App\Support\PieceJointe::accept() }}">
                </label>
                <label class="visually-hidden" for="assist-texte">Votre message</label>
                <textarea class="form-control" id="assist-texte" name="texte" rows="1" maxlength="{{ \App\Services\Assistance::LONGUEUR_MAX }}" placeholder="Écrivez votre message…"></textarea>
                <button class="btn btn-primary assist__envoyer" type="submit" aria-label="Envoyer"><i class="bi bi-send-fill" aria-hidden="true"></i></button>
            </form>
        </section>
        @error('texte')<p class="text-danger small mt-2">{{ $message }}</p>@enderror
        @error('fichier')<p class="text-danger small mt-2">{{ $message }}</p>@enderror
        <p class="text-soft small mt-2 mb-0"><i class="bi bi-paperclip" aria-hidden="true"></i> Vous pouvez joindre une photo ou un document : {{ \App\Support\PieceJointe::AIDE }}</p>
    </div>

    @push('scripts')
        <script>
            (function () {
                var boite = document.getElementById('assist');
                if (!boite || !window.fetch) { return; }
                var fil = document.getElementById('assist-fil'), ecrit = document.getElementById('fin'),
                    form = document.getElementById('assist-form'), champ = document.getElementById('assist-texte'),
                    sugg = document.getElementById('assist-suggestions'), etat = document.getElementById('assist-etat'),
                    formConseiller = document.getElementById('assist-conseiller-form'),
                    jeton = document.querySelector('meta[name="csrf-token"]').content,
                    conseiller = boite.dataset.conseiller,
                    joindre = document.getElementById('assist-joindre'), zoneFichier = document.getElementById('assist-fichier'),
                    TAILLE_MAX = {{ \App\Support\PieceJointe::TAILLE_MAX_KO }} * 1024,
                    dernier = +boite.dataset.dernier || 0, vus = {};

                function echapper(t) { return String(t).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
                // Adresse web → lien court : « voir la page » pour le site, sinon le nom de domaine
                function html(t) {
                    return echapper(t).replace(/https?:\/\/[^\s<]+/g, function (u) {
                        var fin = (u.match(/[.,;:!?)]+$/) || [''])[0], url = u.slice(0, u.length - fin.length), hote = '';
                        try { hote = new URL(url.replace(/&amp;/g, '&')).hostname; } catch (e) {}
                        return '<a href="' + url + '" target="_blank" rel="noopener">' + (hote === location.hostname ? 'voir la page' : echapper(hote.replace(/^www\./, '')) || url) + '</a>' + fin;
                    });
                }
                // Fichier joint : vignette pour une image, carte pour un document (même rendu que partials.piece-jointe)
                function fichier(f) {
                    if (!f) { return ''; }
                    if (f.image) { return '<a class="pj pj--image" href="' + echapper(f.url) + '" target="_blank" rel="noopener"><img src="' + echapper(f.url) + '" alt="' + echapper(f.nom) + '" loading="lazy"></a>'; }
                    return '<a class="pj" href="' + echapper(f.url) + '" target="_blank" rel="noopener"><span class="pj__icone" aria-hidden="true"><i class="bi bi-file-earmark-text" style="font-size:1.2rem"></i></span>'
                        + '<span class="pj__texte"><span class="pj__nom">' + echapper(f.nom) + '</span><span class="pj__taille">' + echapper(f.taille_libelle) + ' · télécharger</span></span></a>';
                }
                function majFichier() {
                    var f = joindre.files[0];
                    if (f && f.size > TAILLE_MAX) { alert('Ce fichier dépasse 10 Mo. Choisissez un fichier plus léger.'); joindre.value = ''; f = null; }
                    zoneFichier.hidden = !f;
                    document.getElementById('assist-fichier-nom').textContent = f ? f.name : '';
                }
                function enBas() { fil.scrollTop = fil.scrollHeight; }
                function ajouter(m) {
                    if (vus[m.id]) { return; }
                    vus[m.id] = true; dernier = Math.max(dernier, m.id);
                    var lui = m.auteur !== 'utilisateur', ligne = document.createElement('div');
                    ligne.className = 'msg msg--' + m.auteur;
                    ligne.innerHTML = (lui ? '<span class="msg__avatar" aria-hidden="true"><i class="bi ' + (m.auteur === 'equipe' ? 'bi-person-fill' : 'bi-headset') + '"></i></span>' : '')
                        + '<div class="msg__corps">' + (lui ? '<span class="msg__nom">' + echapper(m.nom) + '</span>' : '')
                        + (m.texte ? '<div class="bulle">' + html(m.texte) + '</div>' : '') + fichier(m.fichier) + '<span class="msg__heure">' + echapper(m.heure || '') + '</span></div>';
                    fil.insertBefore(ligne, ecrit);
                    if (lui) { suggestions(m.suggestions || []); }
                }
                function suggestions(liste) {
                    sugg.innerHTML = '';
                    var equipe = boite.dataset.equipe === '1';
                    liste.forEach(function (s) {
                        if (s === conseiller && !equipe) { return; }
                        var b = document.createElement('button');
                        b.type = 'button'; b.className = 'sugg'; b.textContent = s; b.dataset.suggestion = s;
                        sugg.appendChild(b);
                    });
                    sugg.scrollLeft = 0;
                }
                function majEtat(statut) {
                    var equipe = statut === 'equipe';
                    boite.dataset.equipe = equipe ? '1' : '0';
                    etat.textContent = equipe ? 'Un conseiller vous répond ici' : 'Réponse immédiate';
                    formConseiller.hidden = equipe;
                }
                function requete(url, corps) {
                    var multipart = corps instanceof FormData, entetes = {'Accept': 'application/json', 'X-CSRF-TOKEN': jeton, 'X-Requested-With': 'XMLHttpRequest'};
                    if (corps && !multipart) { entetes['Content-Type'] = 'application/json'; }
                    return fetch(url, {
                        method: corps ? 'POST' : 'GET', credentials: 'same-origin', headers: entetes,
                        body: corps ? (multipart ? corps : JSON.stringify(corps)) : undefined,
                    }).then(function (r) { if (!r.ok) { throw r; } return r.json(); });
                }
                function recevoir(d) { if (d.statut) { majEtat(d.statut); } (d.messages || []).forEach(ajouter); enBas(); }
                function occupe(oui) { boite.classList.toggle('est-occupe', oui); if (oui) { enBas(); } }
                function envoyer(texte, avecFichier) {
                    texte = (texte || '').trim();
                    var f = avecFichier ? joindre.files[0] : null, corps = {texte: texte};
                    if ((!texte && !f) || boite.classList.contains('est-occupe')) { return; }
                    if (f) { corps = new FormData(); corps.append('texte', texte); corps.append('fichier', f); }
                    sugg.innerHTML = ''; occupe(true);
                    requete(boite.dataset.urlEnvoyer, corps).then(function (d) { if (f) { joindre.value = ''; majFichier(); } recevoir(d); })
                        .catch(function (r) {
                            if (r && r.status === 422) { r.json().then(function (e) { alert(Object.values(e.errors || {}).flat()[0] || 'Envoi impossible.'); }); }
                            else { alert('Le message n’est pas parti. Vérifiez votre connexion et réessayez.'); }
                            champ.value = texte;
                        })
                        .finally(function () { occupe(false); });
                }

                sugg.addEventListener('click', function (e) {
                    var b = e.target.closest('[data-suggestion]');
                    if (b) { e.preventDefault(); envoyer(b.dataset.suggestion); }
                });
                form.addEventListener('submit', function (e) { e.preventDefault(); var t = champ.value; champ.value = ''; champ.style.height = ''; envoyer(t, true); });
                joindre.addEventListener('change', majFichier);
                document.getElementById('assist-fichier-retirer').addEventListener('click', function () { joindre.value = ''; majFichier(); });
                champ.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
                champ.addEventListener('input', function () { champ.style.height = 'auto'; champ.style.height = Math.min(champ.scrollHeight, 140) + 'px'; });
                formConseiller.addEventListener('submit', function (e) {
                    e.preventDefault(); occupe(true);
                    requete(boite.dataset.urlConseiller, {}).then(recevoir).finally(function () { occupe(false); });
                });
                // Réponses de l'équipe : vérification toutes les 8 s (seulement quand la page est visible)
                setInterval(function () {
                    if (document.hidden || boite.classList.contains('est-occupe')) { return; }
                    requete(boite.dataset.urlMessages + '?apres=' + dernier).then(recevoir).catch(function () {});
                }, 8000);
                enBas();
            })();
        </script>
    @endpush
</x-layouts.espace>
