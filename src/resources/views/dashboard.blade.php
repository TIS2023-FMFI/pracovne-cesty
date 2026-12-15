@php
    use App\Support\SlovakDate;
    use App\Enums\Permission;
    use App\Enums\UserStatus;

    $selectedUserName = $selectedUser ? $selectedUser->first_name.' '.$selectedUser->last_name : '';
@endphp

<x-layout>
    <div class="mb-3 btn-toolbar" role="toolbar">
        <div class="mr-2 btn-group">
            <x-link-button
              href="{{ $selectedUserId && Auth::user()->can(Permission::PROCESS_TRIPS) ? route('trip.create', ['user' => $selectedUserId]) : route('trip.create') }}">Pridať pracovnú cestu
                @if($selectedUserName && Auth::user()->can(Permission::PROCESS_TRIPS))
                    <x-slot:detail>
                        ako {{ $selectedUserName }}
                    </x-slot:detail>
                @endif
            </x-link-button>
        </div>

        @can(Permission::MANAGE_PEOPLE)
            <div class="mr-2 btn-group">
                <x-button color="danger" modal="add-users">Poslať pozvánky</x-button>
            </div>
        @endcan

        @can(Permission::MANAGE_SETTINGS)
            <div class="mr-2 btn-group">
                <x-link-button color="danger" href="{{ route('spp.manage') }}">ŠPP prvky</x-link-button>
            </div>
        @endcan

        @if($seesAllTrips)
            <div class="mr-2 btn-group">
                @if(request('inactive')=='true')
                <x-link-button color="danger"
                href="{!!route('homepage', ['filter'=>request('filter'),'sort'=>request('sort'),'inactive'=>'false', 'year' => request('year')])!!}"
                >Aktívni používatelia</x-link-button>
                @else
                <x-link-button color="danger"
                href="{!!route('homepage', ['filter'=>request('filter'),'sort'=>request('sort'),'inactive'=>'true', 'year' => request('year')])!!}"
                >Neaktívni používatelia</x-link-button>
                @endif
            </div>

        @endif

        <div class="mr-2 btn-group">
            <x-link-button color="danger"
                href="{{route('instructions') }}">Návod
            </x-link-button>
        </div>
    </div>

    @can(Permission::MANAGE_PEOPLE)
        <x-modals.add-user/>
        <x-modals.activate-user :user="$selectedUser"/>
        <x-modals.deactivate-user :user="$selectedUser"/>
    @endcan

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

    <div class="row">
        @if($seesAllTrips)
            <div class="col-md-4">
                <x-content-box title="Prehľad {{request('inactive') == 'true' ? '(Neaktívni)' : '(Aktívni)'}}">
                    <x-overview-item :ref="route('homepage', ['filter' => 'all', 'sort' => request('sort'), 'inactive' => request('inactive'), 'year' => request('year')])"><b>Všetky</b></x-overview-item>
                    <x-overview-item :ref="route('homepage', ['filter' => 'unconfirmed', 'sort' => request('sort'), 'inactive' => request('inactive'), 'year' => request('year')])"><b>Nepotvrdené</b></x-overview-item>
                    <x-overview-item :ref="route('homepage', ['filter' => 'unaccounted', 'sort' => request('sort'), 'inactive' => request('inactive'), 'year' => request('year')])"><b>Nevyúčtované</b></x-overview-item>

                    <div class="my-3"></div>

                    @foreach($users as $user)
                        @if($user['status'] == $visibleUsersStatus)
                        <x-overview-item :ref="route('homepage', ['user' => $user->id, 'sort' => request('sort'), 'inactive' => request('inactive'), 'year' => request('year')])">
                            {{$user->last_name.' '.$user->first_name.' ' }}</x-overview-item>
                        @endif
                    @endforeach
                    @if($selectedUser && Auth::user()->can(Permission::MANAGE_PEOPLE))
                        <div class="mr-2 btn-group">
                            @if($selectedUser->status == UserStatus::ACTIVE)
                                <x-button color="danger" modal="deactivate-user">  Deaktivovať účet: {{$selectedUserName}}</x-button>
                            @else
                                <x-button color="danger" modal="activate-user">Aktivovať účet: {{$selectedUserName}}</x-button>
                            @endif
                        </div>
                    @endif
                </x-content-box>
            </div>

        @endif

        <div class="{{$seesAllTrips ? 'col-md-8' : 'col-md'}}">
            <x-content-box title="Pracovné cesty">

                <form method="GET" action="{{ route('trip.index') }}">
                    <input type="hidden" name="filter" value="{{ request('filter') }}">
                    <input type="hidden" name="user" value="{{ request('user') }}">
                    <input type="hidden" name="inactive" value="{{ request('inactive') }}">
                    <x-content-section title="Zobraziť a usporiadať cesty">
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
        </div>
    </div>

</x-layout>
