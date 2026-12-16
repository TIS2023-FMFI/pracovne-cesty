@use('App\Services\AbsenceApproval')
@use('App\Support\SlovakDate')

<x-layout>
    <x-content-box :title="__('Neprítomnosti na schválenie')">
        @if($trips->isEmpty())
            <p class="mb-0">{{ __('Na schválenie nič nečaká.') }}</p>
        @else
            <p class="small text-muted">{{ __('Schválenie sa zapíše do Prítomnosti ku všetkým dňom cesty. Zrušiť ho možno v Prítomnosti.') }}</p>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('Cestujúci') }}</th>
                            <th>{{ __('Miesto') }}</th>
                            <th>{{ __('Začiatok') }}</th>
                            <th>{{ __('Koniec') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($trips as $trip)
                            <tr>
                                <td>{{ $trip->user->fullName() }}</td>
                                <td>{{ $trip->place }}, {{ $trip->country->local_name }}</td>
                                <td>{{ SlovakDate::dateTime($trip->datetime_start) }}</td>
                                <td>{{ SlovakDate::dateTime($trip->datetime_end) }}</td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('absences.approve') }}">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="trips[{{ $trip->id }}]" value="{{ AbsenceApproval::datesOf($trip) }}">
                                        <x-button>{{ __('Schváliť') }}</x-button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($trips->count() > 1)
                {{-- Only the trips shown here: one confirmed in the meantime has not been seen yet --}}
                <form method="POST" action="{{ route('absences.approve') }}" class="d-flex justify-content-end">
                    @csrf
                    @method('PUT')
                    @foreach($trips as $trip)
                        <input type="hidden" name="trips[{{ $trip->id }}]" value="{{ AbsenceApproval::datesOf($trip) }}">
                    @endforeach
                    <x-button color="danger">{{ __('Schváliť všetky') }}</x-button>
                </form>
            @endif
        @endif
    </x-content-box>
</x-layout>
