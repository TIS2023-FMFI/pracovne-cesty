@props(['name', 'values', 'label' => '', 'selected' => '', 'disabled' => false, 'control' => ''])


<div class="form-group">
    @if ($label != '')
        <label for="{{ $name }}">{{ $label }}</label>
    @endif

    <select
        class="custom-select @error($name) is-invalid @enderror"
        name="{{ $name }}"
        id="{{ $name }}"
        @disabled($disabled)
        {{ $control != "" ? 'x-model='.$control : '' }}
    >

        @foreach ($values as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected(old($name, $selected) == $optionValue)>
                {{ $optionLabel }}
            </option>
        @endforeach
    </select>

    @error($name)
        <p class="invalid-feedback">{{ $message }}</p>
    @enderror
</div>
