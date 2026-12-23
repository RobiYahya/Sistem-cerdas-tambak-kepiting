@push('styles')
    <link rel="stylesheet" href="{{ asset('css/technical.css') }}?v={{ filemtime(public_path('css/technical.css')) }}">
@endpush
