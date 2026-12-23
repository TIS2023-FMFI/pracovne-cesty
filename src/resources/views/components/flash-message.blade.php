{{-- In the page for a guest: over it, it would cover the login form it asks them to use --}}
@if(session()->has('message'))
    <div
        x-data="{ show: true }"
        x-init="setTimeout(() => show = false, 3000)"
        x-show="show"
        @class(['row no-gutters my-2', 'fixed-top' => auth()->check()])>
        <div class="col-lg-5 col-md-12 m-auto">
            <div class="alert alert-dark fade show" role="alert">
                <p>{{ session('message') }}</p>
            </div>
        </div>
    </div>
@endif

@if(session()->has('warning'))
    <div
        x-data="{ show: true }"
        x-show="show"
        @class(['row no-gutters', 'fixed-top' => auth()->check()])>
        <div class="col-lg-5 col-md-12 m-auto">
            <div class="alert alert-dark fade show" role="alert">
                <p style="white-space: pre-line">{{ session('warning') }}</p>
                <div class="d-flex justify-items-end">
                    <button x-on:click="show = false">{{ __('Rozumiem') }}</button>
                </div>
            </div>
        </div>
    </div>
@endif
