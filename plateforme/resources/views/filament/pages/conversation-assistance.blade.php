{{--
    Fil d'une conversation d'assistance (administration), aux couleurs VIVI (variables de admin.css) :
    la personne à gauche (blanc), l'assistant automatique et l'équipe à droite (turquoise). Rafraîchi toutes les 10 s.
--}}
@php
    use App\Models\ConversationAssistance;
    $u = $conversation->utilisateur;
    $initiales = collect(explode(' ', (string) ($u?->name ?? '?')))->filter()->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('');
    $statut = $conversation->statut;
@endphp
<x-filament-panels::page>
    <style>
        .va{display:grid;gap:16px}
        .va-carte{background:#fff;border:1px solid var(--vivi-line);border-radius:var(--vivi-radius);box-shadow:var(--vivi-shadow-sm);overflow:hidden}
        .va-qui{display:flex;flex-wrap:wrap;align-items:center;gap:14px;padding:16px 18px}
        .va-qui__avatar{width:48px;height:48px;border-radius:50%;background:var(--vivi-teal-700);color:#fff;display:grid;place-items:center;font-weight:700;font-family:var(--vivi-font-title);flex:none}
        .va-qui__nom{font-family:var(--vivi-font-title);font-size:1.1rem;font-weight:600;color:var(--vivi-ink);margin:0}
        .va-qui__contact{display:flex;flex-wrap:wrap;gap:4px 14px;font-size:.85rem;color:var(--vivi-muted);margin-top:2px}
        .va-qui__contact a{color:var(--vivi-teal-700);text-decoration:none;font-weight:500}
        .va-qui__contact a:hover{text-decoration:underline}
        .va-puces{display:flex;flex-wrap:wrap;gap:6px;margin-left:auto}
        .va-puce{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:4px 11px;font-size:.78rem;font-weight:600;background:var(--vivi-teal-50);color:var(--vivi-teal-700)}
        .va-puce--equipe{background:var(--vivi-orange-50);color:var(--vivi-orange-ink)}
        .va-puce--resolue{background:#e7f5ee;color:#14633d}
        .va-puce--agent{background:var(--vivi-teal-700);color:#fff}
        .va-puce::before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}

        .va-fil{display:flex;flex-direction:column;gap:4px;padding:18px;background:var(--vivi-sand);max-height:62vh;overflow-y:auto}
        .va-msg{display:flex;align-items:flex-end;gap:8px;max-width:78%;margin-top:10px}
        .va-msg--droite{align-self:flex-end;flex-direction:row-reverse}
        .va-msg__avatar{width:28px;height:28px;border-radius:50%;flex:none;display:grid;place-items:center;font-size:.72rem;font-weight:700;margin-bottom:20px;
            background:#fff;color:var(--vivi-teal-700);border:1px solid var(--vivi-line)}
        .va-msg--assistant .va-msg__avatar{background:var(--vivi-teal-50);border-color:var(--vivi-teal-100)}
        .va-msg--equipe .va-msg__avatar{background:var(--vivi-teal-700);color:#fff;border-color:var(--vivi-teal-700)}
        .va-msg__corps{display:flex;flex-direction:column;min-width:0}
        .va-msg--droite .va-msg__corps{align-items:flex-end}
        .va-msg__nom{font-size:.74rem;font-weight:600;color:var(--vivi-muted);margin:0 6px 3px}
        .va-bulle{padding:10px 14px;border-radius:18px;line-height:1.5;white-space:pre-line;overflow-wrap:anywhere;font-size:.92rem}
        .va-msg--utilisateur .va-bulle{background:#fff;color:var(--vivi-body);border:1px solid var(--vivi-line);border-bottom-left-radius:6px}
        .va-msg--assistant .va-bulle{background:var(--vivi-teal-50);color:var(--vivi-teal-800);border:1px solid var(--vivi-teal-100);border-bottom-right-radius:6px}
        .va-msg--equipe .va-bulle{background:var(--vivi-teal-700);color:#fff;border-bottom-right-radius:6px}
        .va-bulle a{color:inherit;font-weight:600;text-decoration:underline;text-underline-offset:2px}
        .va-msg__corps .pj{margin-top:4px}
        .va-msg__heure{font-size:.7rem;color:var(--vivi-muted);margin:4px 6px 0}

        .va-reponse{display:grid;gap:10px;padding:14px 18px;border-top:1px solid var(--vivi-line);background:#fff}
        .va-reponse textarea{width:100%;min-height:96px;resize:vertical;border:1px solid var(--vivi-line-strong);border-radius:14px;padding:12px 14px;
            font:inherit;font-size:.95rem;color:var(--vivi-ink);background:var(--vivi-sand);outline:none;transition:border-color .15s,box-shadow .15s,background-color .15s}
        .va-reponse textarea:focus{border-color:var(--vivi-teal-600);background:#fff;box-shadow:0 0 0 3px rgba(19,111,110,.15)}
        .va-reponse__pied{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px}
        .va-reponse__aide{font-size:.8rem;color:var(--vivi-muted)}
        .va-envoyer{display:inline-flex;align-items:center;gap:8px;border:0;border-radius:12px;padding:10px 18px;min-height:42px;font-weight:600;font-size:.9rem;
            background:var(--vivi-teal-700);color:#fff;cursor:pointer;transition:background-color .15s}
        .va-envoyer:hover{background:var(--vivi-teal-800)}
        .va-envoyer:focus-visible{outline:3px solid var(--vivi-orange-400);outline-offset:2px}
        .va-envoyer[disabled]{opacity:.6;cursor:wait}
        .va-close{padding:14px 18px;border-top:1px solid var(--vivi-line);font-size:.88rem;color:var(--vivi-muted);background:#fff}
        .va-erreur{color:#b83a2b;font-size:.82rem;margin:0}
        @media (max-width:640px){.va-msg{max-width:92%}.va-puces{margin-left:0}}
        /* Grand écran : la personne en colonne à gauche, la discussion sur toute la largeur restante */
        @media (min-width:1280px){
            .va{grid-template-columns:300px minmax(0,1fr);align-items:start}
            .va-qui{position:sticky;top:80px;flex-direction:column;align-items:flex-start;text-align:left}
            .va-qui > *{align-self:flex-start}
            .va-puces{margin-left:0}
            .va-fil{max-height:calc(100vh - 360px);min-height:380px}
            .va-msg{max-width:70%}
        }
    </style>

    <div class="va">
        {{-- Qui écrit --}}
        <div class="va-carte va-qui">
            <span class="va-qui__avatar" aria-hidden="true">{{ $initiales ?: '?' }}</span>
            <div style="min-width:0">
                <p class="va-qui__nom">{{ $u?->name ?? 'Compte supprimé' }}</p>
                <div class="va-qui__contact">
                    @if ($u?->email)<a href="mailto:{{ $u->email }}">{{ $u->email }}</a>@endif
                    @if ($u?->telephone)<a href="tel:{{ $u->telephone }}">{{ $u->telephone }}</a>@endif
                    <span>Conversation ouverte le {{ $conversation->created_at->format('d/m/Y à H:i') }}</span>
                </div>
            </div>
            <div class="va-puces">
                <span class="va-puce">{{ $conversation->profil === 'proprietaire' ? 'Propriétaire' : 'Client' }}</span>
                <span @class(['va-puce', 'va-puce--equipe' => $statut === ConversationAssistance::EQUIPE, 'va-puce--resolue' => $statut === ConversationAssistance::RESOLUE])>
                    {{ ConversationAssistance::STATUTS[$statut] ?? $statut }}
                </span>
                @if ($conversation->agent)
                    <span class="va-puce va-puce--agent" title="Agent attribué">
                        {{ $conversation->agent_id === auth()->id() ? 'Vous' : $conversation->agent->name }}
                        · {{ app(\App\Services\AttributionAssistance::class)->estEnLigne($conversation->agent) ? 'en ligne' : 'hors ligne' }}
                    </span>
                @elseif ($statut === ConversationAssistance::EQUIPE)
                    <span class="va-puce va-puce--equipe">En attente d’un agent</span>
                @endif
            </div>
        </div>

        {{-- Fil et réponse --}}
        <div class="va-carte">
            <div class="va-fil" id="va-fil" wire:poll.10s x-data x-init="$el.scrollTop = $el.scrollHeight" x-effect="$nextTick(() => $el.scrollTop = $el.scrollHeight)">
                @foreach ($messages as $m)
                    @php
                        $d = $m->enTableau();
                        $client = $d['auteur'] === 'utilisateur';
                        $nom = $client ? ($u?->name ?? 'Utilisateur') : $d['nom'];
                        $lettres = $client ? ($initiales ?: '?') : ($d['auteur'] === 'equipe' ? 'EQ' : 'AI');
                    @endphp
                    <div @class(['va-msg', 'va-msg--'.$d['auteur'], 'va-msg--droite' => ! $client]) wire:key="m{{ $d['id'] }}">
                        <span class="va-msg__avatar" aria-hidden="true">
                            @if ($d['auteur'] === 'assistant')<x-filament::icon icon="heroicon-m-sparkles" style="width:14px;height:14px" />@else{{ $lettres }}@endif
                        </span>
                        <div class="va-msg__corps">
                            <span class="va-msg__nom">{{ $nom }}</span>
                            @if ($d['texte'] !== '')<div class="va-bulle">{!! \App\Support\TexteAssistance::html($d['texte']) !!}</div>@endif
                            @include('partials.piece-jointe', ['f' => $d['fichier']])
                            <span class="va-msg__heure">{{ $m->created_at->isToday() ? 'Aujourd’hui' : $m->created_at->translatedFormat('j M') }} · {{ $d['heure'] }}</span>
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($peutRepondre)
                <form class="va-reponse" wire:submit="repondre">
                    <label for="va-texte" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap">Votre réponse</label>
                    <textarea id="va-texte" wire:model="reponse" maxlength="{{ \App\Services\Assistance::LONGUEUR_MAX }}"
                              placeholder="Votre réponse à {{ $u?->prenom() ?? 'la personne' }}…"
                              x-on:keydown.ctrl.enter="$wire.repondre()"></textarea>
                    @error('reponse')<p class="va-erreur">{{ $message }}</p>@enderror
                    <div class="va-reponse__pied">
                        <span style="display:inline-flex;align-items:center;gap:12px;flex-wrap:wrap">
                            @include('partials.joindre-livewire', ['fichier' => $fichier, 'id' => 'va-fichier'])
                            <span class="va-reponse__aide">La personne est prévenue (site, application, email). Ctrl + Entrée pour envoyer.</span>
                        </span>
                        <button class="va-envoyer" type="submit" wire:loading.attr="disabled" wire:target="repondre,fichier">
                            <x-filament::icon icon="heroicon-m-paper-airplane" style="width:18px;height:18px" />
                            Envoyer la réponse
                        </button>
                    </div>
                </form>
            @elseif ($statut === ConversationAssistance::RESOLUE)
                <div class="va-close">Conversation close. Si la personne écrit de nouveau, une nouvelle conversation apparaîtra dans la liste.</div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
