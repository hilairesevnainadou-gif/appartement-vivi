{{-- Bloc « Une question ? » : assistance en ligne (site et application), puis WhatsApp et email du service client s'ils sont réglés. --}}
<div class="panel aide-contact">
    <div>
        <h2 class="mb-1">Une question ?</h2>
        <p class="mb-0 text-soft">Écrivez à l’assistance VIVI directement ici : réponse immédiate aux questions courantes, puis un conseiller prend le relais.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="{{ route('assistance') }}"><i class="bi bi-headset" aria-hidden="true"></i>Écrire à l’assistance</a>
        @if ($whatsapp)
            <a class="btn btn-ghost" href="{{ $whatsapp }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp" aria-hidden="true"></i>WhatsApp</a>
        @endif
        @if ($emailContact)
            <a class="btn btn-ghost" href="mailto:{{ $emailContact }}" title="{{ $emailContact }}"><i class="bi bi-envelope" aria-hidden="true"></i>Email</a>
        @endif
    </div>
</div>
