@props(['title'])

<div class="my-2" @if($attributes->has('id')) id="{{ $attributes->get('id') }}" @endif>
    <div {{ $attributes->except('id')->merge(['class' => 'p-3 bg-dark text-uppercase text-white font-weight-bold']) }}>{{ $title }}</div>
    <div class="bg-white border border-top-0 p-3">
        {{ $slot }}
    </div>
</div>
