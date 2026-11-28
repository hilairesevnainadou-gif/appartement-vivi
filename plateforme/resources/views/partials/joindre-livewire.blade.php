{{--
    Bouton « Joindre un fichier » d'un formulaire Livewire (administration) : propriété publique « fichier » + WithFileUploads.
    $fichier : fichier choisi (TemporaryUploadedFile) ou null ; $id : identifiant unique du champ.
--}}
@once
    <style>
        .jf{display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap}
        .jf__bouton{width:42px;height:42px;flex:none;border-radius:50%;display:grid;place-items:center;border:1.5px solid var(--vivi-teal-700);color:var(--vivi-teal-700);background:#fff;cursor:pointer;transition:background-color .15s,color .15s}
        .jf__bouton:hover{background:var(--vivi-teal-700);color:#fff}
        .jf__bouton:focus-within{outline:3px solid var(--vivi-orange-400);outline-offset:2px}
        .jf__bouton input{position:absolute;width:1px;height:1px;opacity:0;overflow:hidden}
        .jf__puce{display:inline-flex;align-items:center;gap:6px;max-width:240px;padding:5px 6px 5px 12px;border-radius:999px;background:var(--vivi-teal-50);color:var(--vivi-teal-800);font-size:.8rem;font-weight:600}
        .jf__puce span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .jf__retirer{width:22px;height:22px;flex:none;border:0;border-radius:50%;display:grid;place-items:center;background:#fff;color:var(--vivi-teal-800);cursor:pointer}
        .jf__charge{font-size:.78rem;color:var(--vivi-muted)}
    </style>
@endonce
<span class="jf">
    <label class="jf__bouton" title="Joindre un fichier ({{ \App\Support\PieceJointe::AIDE }})">
        <x-filament::icon icon="heroicon-m-paper-clip" style="width:20px;height:20px" />
        <span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Joindre un fichier</span>
        <input type="file" id="{{ $id }}" wire:model="fichier" accept="{{ \App\Support\PieceJointe::accept() }}">
    </label>
    <span class="jf__charge" wire:loading wire:target="fichier">Chargement du fichier…</span>
    @if ($fichier)
        <span class="jf__puce" wire:loading.remove wire:target="fichier">
            <span>{{ $fichier->getClientOriginalName() }}</span>
            <button type="button" class="jf__retirer" wire:click="$set('fichier', null)" aria-label="Retirer le fichier">
                <x-filament::icon icon="heroicon-m-x-mark" style="width:14px;height:14px" />
            </button>
        </span>
    @endif
</span>
@error('fichier')<p style="color:#b83a2b;font-size:.82rem;margin:0">{{ $message }}</p>@enderror
