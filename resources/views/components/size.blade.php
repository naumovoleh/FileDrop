@props(['bytes'])
<span title="{{ $bytes }} bytes">
    @if ($bytes >= 1_000_000)
        {{ round($bytes / 1_000_000, 2) }} MB
    @elseif ($bytes >= 1_000)
        {{ round($bytes / 1_000, 1) }} kB
    @else
        {{ $bytes }} bytes
    @endif
</span>
