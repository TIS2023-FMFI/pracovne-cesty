@if($actionUrl)
    <p style="margin: 20px 0;">
        <a href="{{ $actionUrl }}"
           style="display: inline-block; padding: 10px 20px; background-color: #007bff; color: #ffffff; text-decoration: none; border-radius: 4px;">{{ $actionLabel }}</a>
    </p>
@endif
