@props(['bytes'])
<span title="{{ $bytes }} bytes">
    @if ($bytes >= 1048576)
        {{ round($bytes / 1048576, 2) }} MiB
    @elseif ($bytes >= 1024)
        {{ round($bytes / 1024, 1) }} KiB
    @else
        {{ $bytes }} bytes
    @endif
</span>
