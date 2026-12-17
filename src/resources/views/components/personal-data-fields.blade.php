@props(['person', 'isKeptByPritomnost'])

{{-- The personal data of a person, the same in their own profile and on their card --}}
<div class="form-row">
    <div class="col-md-4 col-12">
        <x-simple-input name="first_name" :label="__('Meno')" :value="$person->first_name" :disabled="$isKeptByPritomnost"/>
    </div>
    <div class="col-md-4 col-12">
        <x-simple-input name="last_name" :label="__('Priezvisko')" :value="$person->last_name" :disabled="$isKeptByPritomnost"/>
    </div>
    <div class="col-md-2 col-6">
        <x-simple-input name="academic_degrees" :label="__('Tituly pred menom')" :value="$person->academic_degrees ?? ''"/>
    </div>
    <div class="col-md-2 col-6">
        <x-simple-input name="academic_degrees_after" :label="__('Tituly za menom')" :value="$person->academic_degrees_after ?? ''"/>
    </div>
</div>
<div class="form-row">
    <div class="col-md-4 col-12">
        <x-simple-input name="department" :label="__('Pracovisko')" :value="$person->department"/>
    </div>
    <div class="col-md-8 col-12">
        <x-simple-input name="address" :label="__('Bydlisko')" :value="$person->address ?? ''"/>
    </div>
</div>
<div class="form-row">
    <div class="col-md-8 col-12">
        <x-simple-input name="iban" :label="__('Číslo účtu')" :value="$person->iban ?? ''"/>
    </div>
</div>
<p class="small text-muted mb-0">{{ __('Meno, tituly, pracovisko a bydlisko sa tlačia na dokumentoch všetkých ciest, aj tých starších.') }}</p>
