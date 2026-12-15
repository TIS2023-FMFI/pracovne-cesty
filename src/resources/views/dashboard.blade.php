@php
    use App\Support\SlovakDate;
    use App\Enums\Permission;
@endphp

<x-layout>
    {{-- Everything else is in the menu (Peter, 15. 12.); the menu does not know the chosen person --}}
    @if($selectedUser && Auth::user()->can(Permission::PROCESS_TRIPS))
        <div class="mb-3">
            <x-link-button href="{{ route('trip.create', ['user' => $selectedUser->id]) }}">Pridať cestu
                <x-slot:detail>
                    ako {{ $selectedUser->fullName() }}
                </x-slot:detail>
            </x-link-button>
        </div>
    @endif

    @if($work !== [])
        <x-content-box title="Na vybavenie">
            <div class="d-flex flex-wrap">
                @foreach($work as $queue)
                    <a class="mr-4 {{ $queue['count'] > 0 ? 'text-danger font-weight-bold' : 'text-muted' }}"
                       href="{{ $queue['url'] }}">{{ $queue['label'] }}: {{ $queue['count'] }}</a>
                @endforeach
            </div>
        </x-content-box>
    @endif

    <x-content-box title="Pracovné cesty">

        <form method="GET" action="{{ route('trip.index') }}">
            <x-content-section title="Zobraziť a usporiadať cesty">
                @if($seesAllTrips)
                <div class="form-row">
                    <div class="col-md-6 col-12 mb-2">
                        <label class="sr-only" for="filter">Ktoré cesty</label>
                        <select class="custom-select" name="filter" id="filter" onchange="this.form.submit();">
                            @foreach($filters as $filter => $label)
                                <option value="{{ $filter }}" @selected(request('filter') === $filter)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 col-12 mb-2">
                        <label class="sr-only" for="user">Cestujúci</label>
                        <select class="custom-select" name="user" id="user" onchange="this.form.submit();">
                            <option value="">Všetci cestujúci</option>
                            @foreach(['Aktívne účty' => true, 'Deaktivované účty' => false] as $group => $active)
                                <optgroup label="{{ $group }}">
                                    @foreach($users->filter(fn ($person) => $person->isActive() === $active) as $person)
                                        <option value="{{ $person->id }}" @selected($selectedUserId === $person->id)>{{ $person->last_name }} {{ $person->first_name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                </div>
                @endif
                <div class="form-row">
                    <div class="col-md-6 col-12 mb-2">
                        <label class="sr-only" for="year">Rok začiatku cesty</label>
                        <select class="custom-select" name="year" id="year" onchange="this.form.submit();">
                            <option value="{{ \App\Support\TripListPeriod::CURRENT }}" {{ $period->isChosen(\App\Support\TripListPeriod::CURRENT) ? 'selected' : '' }}>Aktuálne cesty</option>
                            @foreach($years as $year)
                                <option value="{{ $year }}" {{ $period->isChosen($year) ? 'selected' : '' }}>Cesty začínajúce v roku {{ $year }}</option>
                            @endforeach
                            <option value="{{ \App\Support\TripListPeriod::ALL }}" {{ $period->isChosen(\App\Support\TripListPeriod::ALL) ? 'selected' : '' }}>Všetky roky</option>
                        </select>
                    </div>
                    <div class="col-md-6 col-12">
                        <select
                            class="custom-select"
                            name="sort"
                            id="sort"
                            onchange="this.form.submit();"
                        >
                            <option value="date_created" {{ request('sort') == 'date_created' ? 'selected' : '' }}>Najnovšie</option>
                            <option value="date_start" {{ request('sort') == 'date_start' ? 'selected' : '' }}>Dátum začiatku</option>
                            <option value="place" {{ request('sort') == 'place' ? 'selected' : '' }}>Miesto</option>
                            <option value="sofia_id" {{ request('sort') == 'sofia_id' ? 'selected' : '' }}>Identifikátor</option>
                        </select>
                    </div>
                </div>
            </x-content-section>
        </form>

        @forelse ($trips as $trip)
            @php
                $user = $trip->user;
                $fullName = $user->first_name.' '.$user->last_name;
                $sofiaId = $trip->sofia_id == null ? '0000' : $trip->sofia_id;
                $dates = SlovakDate::date($trip->datetime_start).' - '.SlovakDate::date($trip->datetime_end);
            @endphp
            <x-trip-list-item :trip="$trip"/>
            @empty
                <p>Zoznam ciest je momentálne prázdny.</p>
        @endforelse

        <div class="d-flex justify-content-end">
            {{$trips->links()}}
        </div>
    </x-content-box>
</x-layout>
