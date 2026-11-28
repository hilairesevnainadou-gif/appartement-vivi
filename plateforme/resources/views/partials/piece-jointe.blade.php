{{--
    Fichier joint à un message (assistance, messagerie interne) : vignette pour une image, carte pour un document.
    $f : tableau de App\Support\PieceJointe::enTableau() ; lien signé et limité dans le temps.
--}}
@once
    <style>
        .pj{display:flex;align-items:center;gap:10px;max-width:280px;padding:8px 12px 8px 8px;border-radius:14px;background:#fff;border:1px solid var(--vivi-line, #e6e1d8);color:var(--vivi-ink, #1d2a2a)!important;text-decoration:none!important}
        .pj:hover{border-color:var(--vivi-teal-600, #17807e)}
        .pj__icone{width:38px;height:38px;flex:none;border-radius:10px;display:grid;place-items:center;background:var(--vivi-teal-50, #e8f4f3);color:var(--vivi-teal-700, #0e5655)}
        .pj__icone svg{width:20px;height:20px}
        .pj__texte{display:grid;min-width:0;line-height:1.3}
        .pj__nom{font-weight:600;font-size:.86rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .pj__taille{font-size:.74rem;color:var(--vivi-muted, #6b7676)}
        .pj--image{padding:0;overflow:hidden;display:block;max-width:240px}
        .pj--image img{display:block;width:100%;max-height:260px;object-fit:cover}
    </style>
@endonce
@if (! empty($f))
    @if ($f['image'])
        <a class="pj pj--image" href="{{ $f['url'] }}" target="_blank" rel="noopener" title="Ouvrir {{ $f['nom'] }}">
            <img src="{{ $f['url'] }}" alt="{{ $f['nom'] }}" loading="lazy">
        </a>
    @else
        <a class="pj" href="{{ $f['url'] }}" target="_blank" rel="noopener" title="Télécharger {{ $f['nom'] }}">
            <span class="pj__icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg></span>
            <span class="pj__texte"><span class="pj__nom">{{ $f['nom'] }}</span><span class="pj__taille">{{ $f['taille_libelle'] }} · télécharger</span></span>
        </a>
    @endif
@endif
