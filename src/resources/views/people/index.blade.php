@use('App\Enums\Permission')

<x-layout>
    <x-modals.add-user/>
    <x-content-box title="Ľudia">
        <form method="GET" action="{{ route('people.index') }}" class="form-row mb-3">
            <div class="col-md-5 col-12 mb-2">
                <label class="sr-only" for="search">Hľadať človeka</label>
                <input class="form-control" type="search" id="search" name="search" value="{{ $search }}" placeholder="Meno, prihlasovacie meno alebo e-mail">
            </div>
            <div class="col-md-3 col-12 mb-2">
                <label class="sr-only" for="status">Stav účtu</label>
                <select class="custom-select" id="status" name="status" onchange="this.form.submit();">
                    <option value="">Aktívne účty</option>
                    <option value="deactivated" @selected($showsDeactivated)>Deaktivované účty</option>
                </select>
            </div>
            <div class="col-md-4 col-12 mb-2 d-flex justify-content-between">
                <button class="btn btn-dark rounded-0">Hľadať</button>
                <button type="button" class="btn btn-danger rounded-0" data-toggle="modal" data-target="#add-users">Poslať pozvánky</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-sm table-hover">
                <thead>
                <tr><th>Meno</th><th>Typ</th><th>Pracovisko</th><th>E-mail</th><th>Roly</th><th></th></tr>
                </thead>
                <tbody>
                @forelse($people as $person)
                    <tr>
                        <td>
                            @can('manage', $person)
                                <a href="{{ route('people.edit', $person) }}">{{ $person->last_name }} {{ $person->first_name }}</a>
                            @else
                                {{ $person->last_name }} {{ $person->first_name }}
                            @endcan
                        </td>
                        <td>{{ $person->user_type->inSlovak() }}</td>
                        <td>{{ $person->department }}</td>
                        <td>{{ $person->email }}</td>
                        <td>{{ $person->accessRoles()->map->inSlovak()->join(', ') }}</td>
                        <td><a href="{{ route('homepage', ['user' => $person->id, 'year' => 'all']) }}">Cesty</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6">Nikto nezodpovedá hľadaniu.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-content-box>
</x-layout>
