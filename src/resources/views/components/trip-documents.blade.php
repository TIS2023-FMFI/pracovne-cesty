@props(['trip', 'types'])
@use('App\Http\Controllers\Trips\TripDocumentController')
@use('App\Support\SlovakDate')

{{--
    The official documents of the trip (2B.6): a button makes a document from the data of this moment and keeps it,
    the list below offers every document made so far exactly as it was. The management only downloads.
--}}
@php($issued = $trip->issuedDocuments()->with('issuer')->get())

@can('update', $trip)
    @foreach($types as $type)
        <form method="POST" action="{{ route('trip.documents.issue', $trip) }}" class="mb-2"
              onsubmit="this.querySelector('button').disabled = true">
            @csrf
            <input type="hidden" name="fileType" value="{{ $type->value }}">
            <button class="btn btn-outline-dark rounded-0">
                <i class="fa-solid {{ $type->icon() }} mr-2" aria-hidden="true"></i>{{ __('Vytvoriť') }}: {{ $type->label() }}
            </button>
        </form>
    @endforeach
@endcan

@if($issued->isNotEmpty())
    <div class="table-responsive mt-3">
        <table class="table table-sm">
            <thead><tr><th>{{ __('Vytvorený dokument') }}</th><th>{{ __('Kedy') }}</th><th>{{ __('Kto') }}</th></tr></thead>
            <tbody>
            @foreach($issued as $document)
                <tr>
                    <td>
                        <a href="{{ route('trip.documents.download', [$trip, $document]) }}">
                            <i class="fa-solid {{ $document->document_type->icon() }} mr-1" aria-hidden="true"></i>{{ $document->document_type->label() }}</a>
                    </td>
                    <td class="text-nowrap">{{ SlovakDate::dateTime($document->created_at) }}</td>
                    <td>{{ $document->issuer->fullName() }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

@if($justIssued = $issued->firstWhere('id', session(TripDocumentController::ISSUED_FLASH)))
    <p class="text-success" role="status">{{ __('Dokument je vytvorený a uložený pri ceste, sťahuje sa.') }}</p>
    <script>window.addEventListener('load', () => window.location.assign(@js(route('trip.documents.download', [$trip, $justIssued]))));</script>
@endif
