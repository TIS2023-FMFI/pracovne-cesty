@use('App\Enums\Permission')

<x-layout>
    <x-modals.add-user/>
    <x-content-box :title="__('Ľudia')">
        <form method="GET" action="{{ route('people.index') }}" class="form-row mb-3">
            <div class="col-md-5 col-12 mb-2">
                <label class="sr-only" for="search">{{ __('Hľadať človeka') }}</label>
                <input class="form-control" type="search" id="search" name="search" value="{{ $search }}" placeholder="{{ __('Meno, prihlasovacie meno alebo e-mail') }}">
            </div>
            <div class="col-md-3 col-12 mb-2">
                <label class="sr-only" for="status">{{ __('Stav účtu') }}</label>
                <select class="custom-select" id="status" name="status" onchange="this.form.submit();">
                    <option value="">{{ __('Aktívne účty') }}</option>
                    <option value="deactivated" @selected($showsDeactivated)>{{ __('Deaktivované účty') }}</option>
                </select>
            </div>
            <div class="col-md-4 col-12 mb-2 d-flex justify-content-between">
                <button class="btn btn-dark rounded-0">{{ __('Hľadať') }}</button>
                <button type="button" class="btn btn-danger rounded-0" data-toggle="modal" data-target="#add-users">{{ __('Poslať pozvánky') }}</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-sm table-hover">
                <thead>
                <tr><th>{{ __('Meno a priezvisko') }}</th><th>{{ __('Typ') }}</th><th>{{ __('Pracovisko') }}</th><th>{{ __('E-mail') }}</th><th>{{ __('Roly') }}</th><th></th></tr>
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
                        <td>{{ $person->user_type->label() }}</td>
                        <td>{{ $person->department }}</td>
                        <td>{{ $person->email }}</td>
                        <td>{{ $person->accessRoles()->map->label()->join(', ') }}</td>
                        <td><a href="{{ route('homepage', ['user' => $person->id, 'year' => 'all']) }}">{{ __('Cesty') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6">{{ __('Nikto nezodpovedá hľadaniu.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-content-box>
</x-layout>
