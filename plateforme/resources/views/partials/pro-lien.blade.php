{{-- Entrée du menu propriétaire : lien réel, ou message « bientôt » pour un écran des lots suivants.
     Le libellé est dans .pro-libelle (masqué quand le menu est réduit ; le title sert alors d'infobulle). --}}
@if (isset($m['route']))
    <li><a href="{{ route($m['route']) }}" title="{{ $m['label'] }}" @if($m['id'] === $page) aria-current="page" @endif><i class="bi {{ $m['icone'] }}" aria-hidden="true"></i><span class="pro-libelle">{{ $m['label'] }}</span></a></li>
@else
    <li><a href="#" title="{{ $m['label'] }}" data-bientot="{{ $m['bientot'] }}"><i class="bi {{ $m['icone'] }}" aria-hidden="true"></i><span class="pro-libelle">{{ $m['label'] }}</span>@if($m['pastille'] ?? true)<span class="soon">bientôt</span>@endif</a></li>
@endif
