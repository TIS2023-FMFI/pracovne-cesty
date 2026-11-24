<div>
    <a href="{{ route('trip.export', ['trip' => $id, 'fileType' => $docType]) }}" class="text-decoration-none text-dark">
        <i class="fa-solid {{ $docType->icon() }} fa-2x mb-1"></i>
        <p>{{ $docType->inSlovak() }}</p>
    </a>
</div>
