@props(['state'])

<span
    class="badge state-badge"
    style="background-color: {{ $state->iconColor() }}; color: {{ $state->labelTextColor() }};">
    <i class="fa-solid fa-{{ $state->icon() }}"></i>
    {{ $state->inSlovak() }}
</span>
