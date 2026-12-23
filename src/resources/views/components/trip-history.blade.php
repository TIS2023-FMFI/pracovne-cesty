@props(['changes'])

{{-- Every change of the trip since the history is kept, newest first (2B.7) --}}
<x-content-box :title="__('História zmien')">
    @if($changes === [])
        <p class="mb-0">{{ __('Odkedy sa zmeny zaznamenávajú, táto cesta sa nezmenila.') }}</p>
    @else
    <details>
        <summary>{{ __('Zobraziť zmeny') }} ({{ count($changes) }})</summary>
        <div class="table-responsive mt-3">
            <table class="table table-sm">
                <thead>
                <tr>
                    <th>{{ __('Kedy') }}</th>
                    <th>{{ __('Kto') }}</th>
                    <th>{{ __('Čo') }}</th>
                    <th>{{ __('Predtým') }}</th>
                    <th>{{ __('Potom') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($changes as $change)
                    <tr>
                        <td class="text-nowrap">{{ $change['when'] }}</td>
                        <td>{{ $change['who'] }}</td>
                        <td>{{ $change['what'] }}</td>
                        <td>{{ $change['from'] }}</td>
                        <td>{{ $change['to'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </details>
    @endif
</x-content-box>
