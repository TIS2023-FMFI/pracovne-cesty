@use('App\Http\Requests\Codebooks\SaveCodebookItemRequest')
@use('App\Support\Deadlines')

<x-layout>
    <x-content-box :title="__('Lehoty')" id="lehoty">
        <form method="POST" action="{{ route('codebooks.deadlines') }}">
            @csrf
            @method('PUT')
            <div class="form-row">
                @foreach([
                    Deadlines::REPORT_DUE => __('Správa z cesty: do koľkých dní po návrate (tlačí sa aj v Dohode)'),
                    Deadlines::REMINDER => __('Pripomienka správy: koľko dní po návrate'),
                    Deadlines::DOMESTIC_NOTICE => __('Tuzemská cesta: koľko pracovných dní vopred'),
                    Deadlines::FOREIGN_NOTICE => __('Zahraničná cesta: koľko pracovných dní vopred'),
                    Deadlines::INVITATION_VALID => __('Pozvánka na registráciu: koľko dní platí'),
                ] as $deadline => $label)
                    <div class="col-md-6 col-12">
                        <x-simple-input :name="$deadline" type="number" min="0" :label="$label" :value="$deadlines[$deadline]"/>
                    </div>
                @endforeach
            </div>
            <p class="small text-muted">{{ __('Pripomienka sa posiela raz, presne v zadaný deň po návrate. Ak počet dní znížite, ľudia, ktorým tento deň už prešiel, ju nedostanú.') }}</p>
            <div class="d-flex justify-content-end"><x-button color="danger">{{ __('Uložiť lehoty') }}</x-button></div>
        </form>
    </x-content-box>

    @foreach($codebooks as $codebook)
        <x-content-box :title="$codebook->label()" id="{{ $codebook->value }}">
            <p class="small text-muted">
                {{ __('Skrytú položku už cestujúci nemajú na výber, v starších cestách ostáva. Premenovanie sa prejaví aj v starších cestách; dokumenty, ktoré sú pri cestách už vytvorené, sa nezmenia.') }}
            </p>
            @php($newItem = SaveCodebookItemRequest::errorBagOf($codebook, null))
            <form method="POST" action="{{ route('codebooks.store', $codebook) }}" class="form-row mb-3">
                @csrf
                <input type="hidden" name="user_visible" value="1">
                <div class="col-md-4 col-12">
                    <input class="form-control @error('name', $newItem) is-invalid @enderror" name="name" maxlength="{{ $codebook->nameMaxLength() }}"
                           placeholder="{{ __('Nová položka') }}" aria-label="{{ $codebook->label() }}: {{ __('nová položka') }}" value="{{ $errors->getBag($newItem)->any() ? old('name') : '' }}">
                    @error('name', $newItem)<p class="invalid-feedback">{{ $message }}</p>@enderror
                </div>
                <div class="col-md-4 col-8">
                    <input class="form-control" name="name_en" maxlength="100" placeholder="{{ __('Po anglicky (nepovinné)') }}"
                           aria-label="{{ $codebook->label() }}: {{ __('nová položka po anglicky') }}" value="{{ $errors->getBag($newItem)->any() ? old('name_en') : '' }}">
                </div>
                <div class="col"><button class="btn btn-dark rounded-0">{{ __('Pridať') }}</button></div>
            </form>

            <details @if($codebook->items()->count() <= 20 || collect($errors->getBags())->keys()->contains(fn ($bag) => str_starts_with($bag, $codebook->value.'-'))) open @endif>
                <summary>{{ __('Položky') }} ({{ $codebook->items()->count() }})</summary>
                <div class="mt-2">
                    @foreach($codebook->items()->orderBy('name')->get() as $item)
                        @php($bag = SaveCodebookItemRequest::errorBagOf($codebook, $item->id))
                        @php($refused = $errors->getBag($bag)->any())
                        @if($item->isFixed())
                            <p class="mb-2 pl-2"><b>{{ $item->name }}</b> <span class="small text-muted">– {{ __('nedá sa zmeniť, podľa nej sa určuje tuzemská cesta') }}</span></p>
                        @else
                            <form method="POST" action="{{ route('codebooks.update', [$codebook, $item->id]) }}" class="form-row align-items-center mb-2">
                                @csrf
                                @method('PUT')
                                <div class="col-md-4 col-12">
                                    <input class="form-control form-control-sm {{ $refused ? 'is-invalid' : '' }}" name="name" maxlength="{{ $codebook->nameMaxLength() }}"
                                           aria-label="{{ __('Názov položky') }} {{ $item->name }}" value="{{ $refused ? old('name') : $item->name }}">
                                    @error('name', $bag)<p class="invalid-feedback">{{ $message }}</p>@enderror
                                </div>
                                <div class="col-md-4 col-12">
                                    <input class="form-control form-control-sm" name="name_en" maxlength="100" placeholder="{{ __('Po anglicky (nepovinné)') }}"
                                           aria-label="{{ __('Anglický názov položky') }} {{ $item->name }}" value="{{ $refused ? old('name_en') : $item->name_en }}">
                                </div>
                                <div class="col-auto">
                                    <label class="mb-0"><input type="checkbox" name="user_visible" value="1" @checked($refused ? old('user_visible') : $item->user_visible)> {{ __('ponúkať cestujúcim') }}</label>
                                </div>
                                <div class="col-auto"><button class="btn btn-sm btn-outline-dark rounded-0">{{ __('Uložiť') }}</button></div>
                            </form>
                        @endif
                    @endforeach
                </div>
            </details>
        </x-content-box>
    @endforeach
</x-layout>
