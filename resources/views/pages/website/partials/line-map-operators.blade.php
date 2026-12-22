@foreach ($petaIso as $person)
    @continue($person['fx'] === null || $person['fy'] === null)
    <div class="line-map-pin {{ $line->status_man !== 'running' ? 'is-hen' : '' }}" style="{{ $person['style'] }}" title="{{ $person['nama'] }}">
        @if ($person['foto'])
            <img src="{{ $person['foto'] }}" alt="{{ $person['nama'] }}" loading="lazy">
        @else
            <span class="av">{{ collect(explode(' ', $person['nama']))->take(2)->map(fn($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') }}</span>
        @endif
    </div>
@endforeach
