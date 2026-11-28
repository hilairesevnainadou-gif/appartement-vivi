{{--
    Messagerie interne de l'équipe (administration), aux couleurs VIVI (variables de admin.css).
    Gauche : collègues (non lus, dernier message, en ligne). Droite : discussion et envoi. Rafraîchi toutes les 5 s.
--}}
@php
    use App\Filament\Pages\Messagerie;
    $initiales = fn ($nom) => collect(explode(' ', (string) $nom))->filter()->take(2)->map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)))->implode('') ?: '?';
    $roles = fn ($u) => $u->getRoleNames()->map(fn ($r) => \App\Enums\Role::tryFrom($r)?->libelle() ?? ucfirst(str_replace('_', ' ', $r)))->implode(', ');
@endphp
<x-filament-panels::page>
    <style>
        .mi{display:grid;grid-template-columns:300px 1fr;background:#fff;border:1px solid var(--vivi-line);border-radius:var(--vivi-radius);box-shadow:var(--vivi-shadow-sm);overflow:hidden;height:min(74vh,760px);min-height:480px}
        .mi-liste{display:flex;flex-direction:column;border-right:1px solid var(--vivi-line);min-height:0}
        .mi-liste__tete{padding:12px}
        .mi-liste__tete input{width:100%;border:1px solid var(--vivi-line-strong);border-radius:999px;padding:9px 14px;font:inherit;font-size:.88rem;background:var(--vivi-sand);outline:none}
        .mi-liste__tete input:focus{border-color:var(--vivi-teal-600);background:#fff}
        .mi-contacts{flex:1;overflow-y:auto;min-height:0}
        .mi-contact{display:flex;gap:10px;align-items:center;width:100%;text-align:left;padding:10px 12px;border:0;border-top:1px solid var(--vivi-line);background:#fff;cursor:pointer}
        .mi-contact:hover{background:var(--vivi-sand)}
        .mi-contact.is-actif{background:var(--vivi-teal-50);box-shadow:inset 3px 0 0 var(--vivi-teal-700)}
        .mi-av{position:relative;width:40px;height:40px;border-radius:50%;flex:none;display:grid;place-items:center;font-weight:700;font-size:.8rem;background:var(--vivi-teal-700);color:#fff}
        .mi-av.est-en-ligne::after{content:"";position:absolute;right:-1px;bottom:-1px;width:11px;height:11px;border-radius:50%;background:#1f9d55;border:2px solid #fff}
        .mi-contact__texte{flex:1;min-width:0;display:grid;gap:1px}
        .mi-contact__nom{font-weight:600;color:var(--vivi-ink);font-size:.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .mi-contact__apercu{font-size:.78rem;color:var(--vivi-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .mi-contact.a-non-lus .mi-contact__apercu{color:var(--vivi-ink);font-weight:600}
        .mi-badge{min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:var(--vivi-orange-400);color:var(--vivi-ink);font-size:.72rem;font-weight:700;display:grid;place-items:center}

        .mi-fil{display:flex;flex-direction:column;min-width:0;min-height:0}
        .mi-fil__tete{display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid var(--vivi-line)}
        .mi-fil__nom{font-family:var(--vivi-font-title);font-weight:600;color:var(--vivi-ink);margin:0;line-height:1.2}
        .mi-fil__etat{font-size:.8rem;color:var(--vivi-muted)}
        .mi-messages{flex:1;overflow-y:auto;padding:16px;background:var(--vivi-sand);display:flex;flex-direction:column;gap:4px;min-height:0}
        .mi-msg{max-width:72%;display:flex;flex-direction:column;margin-top:8px}
        .mi-msg--moi{align-self:flex-end;align-items:flex-end}
        .mi-bulle{padding:9px 14px;border-radius:18px;line-height:1.5;white-space:pre-line;overflow-wrap:anywhere;font-size:.92rem}
        .mi-msg--lui .mi-bulle{background:#fff;border:1px solid var(--vivi-line);color:var(--vivi-body);border-bottom-left-radius:6px}
        .mi-msg--moi .mi-bulle{background:var(--vivi-teal-700);color:#fff;border-bottom-right-radius:6px}
        .mi-msg .pj{margin-top:4px}
        .mi-saisie .jf{align-self:center}
        .mi-heure{font-size:.7rem;color:var(--vivi-muted);margin:3px 6px 0}
        .mi-jour{align-self:center;font-size:.72rem;font-weight:600;color:var(--vivi-muted);background:#fff;border:1px solid var(--vivi-line);border-radius:999px;padding:3px 10px;margin:12px 0 4px}
        .mi-saisie{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;padding:10px 14px;border-top:1px solid var(--vivi-line)}
        .mi-saisie textarea{flex:1;resize:none;min-height:46px;max-height:140px;border:1px solid var(--vivi-line-strong);border-radius:24px;padding:11px 16px;font:inherit;font-size:.92rem;background:var(--vivi-sand);outline:none;color:var(--vivi-ink)}
        .mi-saisie textarea:focus{border-color:var(--vivi-teal-600);background:#fff;box-shadow:0 0 0 3px rgba(19,111,110,.15)}
        .mi-envoyer{width:46px;height:46px;border-radius:50%;border:0;flex:none;display:grid;place-items:center;background:var(--vivi-teal-700);color:#fff;cursor:pointer}
        .mi-envoyer:hover{background:var(--vivi-teal-800)}
        .mi-envoyer:focus-visible{outline:3px solid var(--vivi-orange-400);outline-offset:2px}
        .mi-lecture{padding:12px 16px;border-top:1px solid var(--vivi-line);font-size:.85rem;color:var(--vivi-orange-ink);background:var(--vivi-orange-50)}
        .mi-vide{flex:1;display:grid;place-items:center;text-align:center;color:var(--vivi-muted);padding:24px;background:var(--vivi-sand)}
        .mi-vide strong{display:block;color:var(--vivi-ink);font-family:var(--vivi-font-title);font-size:1.05rem;margin:8px 0 4px}
        .mi-retour{display:none;border:0;background:none;color:var(--vivi-teal-700);cursor:pointer;padding:4px}
        @media (max-width:768px){
            .mi{grid-template-columns:1fr;height:calc(100dvh - 190px)}
            .mi.a-discussion .mi-liste{display:none}
            .mi:not(.a-discussion) .mi-fil{display:none}
            .mi-retour{display:inline-flex}
            .mi-msg{max-width:88%}
        }
    </style>

    <div @class(['mi', 'a-discussion' => $collegue]) wire:poll.5s>
        {{-- Collègues --}}
        <aside class="mi-liste" aria-label="Collègues">
            <div class="mi-liste__tete">
                <input type="search" wire:model.live.debounce.300ms="recherche" placeholder="Rechercher un collègue" aria-label="Rechercher un collègue">
            </div>
            <div class="mi-contacts">
                @forelse ($contacts as $c)
                    @php $m = $c['membre']; $dernier = $c['dernier']; @endphp
                    <button type="button" wire:click="ouvrir({{ $m->id }})" wire:key="c{{ $m->id }}"
                            @class(['mi-contact', 'is-actif' => $collegue?->id === $m->id, 'a-non-lus' => $c['non_lus'] > 0])>
                        <span @class(['mi-av', 'est-en-ligne' => Messagerie::enLigne($m)]) aria-hidden="true">{{ $initiales($m->name) }}</span>
                        <span class="mi-contact__texte">
                            <span class="mi-contact__nom">{{ $m->name }}</span>
                            <span class="mi-contact__apercu">
                                @if ($dernier){{ $dernier->expediteur_id === $moi->id ? 'Vous : ' : '' }}{{ $dernier->texte !== '' ? \Illuminate\Support\Str::limit($dernier->texte, 60) : 'Fichier : '.$dernier->fichier_nom }}@else{{ $roles($m) ?: 'Équipe VIVI' }}@endif
                            </span>
                        </span>
                        @if ($c['non_lus'] > 0)<span class="mi-badge" aria-label="{{ $c['non_lus'] }} non lu(s)">{{ $c['non_lus'] }}</span>@endif
                    </button>
                @empty
                    <p style="padding:16px;color:var(--vivi-muted);font-size:.88rem">Aucun collègue trouvé.</p>
                @endforelse
            </div>
        </aside>

        {{-- Discussion --}}
        <section class="mi-fil" aria-label="Discussion">
            @if ($collegue)
                <div class="mi-fil__tete">
                    <button type="button" class="mi-retour" wire:click="$set('avec', null)" aria-label="Retour aux collègues">
                        <x-filament::icon icon="heroicon-m-arrow-left" style="width:20px;height:20px" />
                    </button>
                    <span @class(['mi-av', 'est-en-ligne' => Messagerie::enLigne($collegue)]) aria-hidden="true">{{ $initiales($collegue->name) }}</span>
                    <div style="min-width:0">
                        <p class="mi-fil__nom">{{ $collegue->name }}</p>
                        <span class="mi-fil__etat">{{ $roles($collegue) ?: 'Équipe VIVI' }} · {{ Messagerie::enLigne($collegue) ? 'en ligne' : ($collegue->vu_admin_le ? 'vu '.$collegue->vu_admin_le->diffForHumans() : 'hors ligne') }}</span>
                    </div>
                </div>

                <div class="mi-messages" x-data x-init="$el.scrollTop = $el.scrollHeight" x-effect="$nextTick(() => $el.scrollTop = $el.scrollHeight)">
                    @php $jour = null; @endphp
                    @forelse ($messages as $msg)
                        @if ($jour !== $msg->created_at->toDateString())
                            @php $jour = $msg->created_at->toDateString(); @endphp
                            <span class="mi-jour">{{ $msg->created_at->isToday() ? 'Aujourd’hui' : ($msg->created_at->isYesterday() ? 'Hier' : $msg->created_at->translatedFormat('l j F')) }}</span>
                        @endif
                        @php $deMoi = $msg->expediteur_id === $moi->id; @endphp
                        <div @class(['mi-msg', 'mi-msg--moi' => $deMoi, 'mi-msg--lui' => ! $deMoi]) wire:key="m{{ $msg->id }}">
                            @if ($msg->texte !== '')<div class="mi-bulle">{{ $msg->texte }}</div>@endif
                            @include('partials.piece-jointe', ['f' => \App\Support\PieceJointe::enTableau('messagerie', $msg)])
                            <span class="mi-heure">{{ $msg->created_at->format('H:i') }}@if ($deMoi) · {{ $msg->lu_le ? 'lu' : 'envoyé' }}@endif</span>
                        </div>
                    @empty
                        <div class="mi-vide"><div>Aucun message avec {{ $collegue->prenom() }} pour le moment.</div></div>
                    @endforelse
                </div>

                @if ($peutEcrire)
                    <form class="mi-saisie" wire:submit="envoyer">
                        @include('partials.joindre-livewire', ['fichier' => $fichier, 'id' => 'mi-fichier'])
                        <label for="mi-texte" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Votre message</label>
                        <textarea id="mi-texte" wire:model="texte" rows="1" maxlength="{{ \App\Services\MessagerieInterne::LONGUEUR_MAX }}"
                                  placeholder="Écrire à {{ $collegue->prenom() }}…"
                                  x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.envoyer() }"></textarea>
                        <button class="mi-envoyer" type="submit" aria-label="Envoyer" wire:loading.attr="disabled" wire:target="envoyer,fichier">
                            <x-filament::icon icon="heroicon-m-paper-airplane" style="width:20px;height:20px" />
                        </button>
                    </form>
                    @error('texte')<p style="color:#b83a2b;font-size:.82rem;margin:0 16px 10px">{{ $message }}</p>@enderror
                @else
                    <div class="mi-lecture">Lecture seule : pour répondre, demandez la permission « Écrire aux collègues » à un administrateur.</div>
                @endif
            @else
                <div class="mi-vide">
                    <div>
                        <x-filament::icon icon="heroicon-o-chat-bubble-oval-left-ellipsis" style="width:44px;height:44px;color:var(--vivi-teal-600);margin:0 auto" />
                        <strong>Messagerie de l’équipe</strong>
                        Choisissez un collègue à gauche pour lire ou écrire.
                    </div>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
