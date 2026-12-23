@props(['icon', 'title', 'id' => null])
<div class="tech-heading">
    <span class="tech-icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
    <h2 @if ($id) id="{{ $id }}" @endif>{{ $title }}</h2>
    {{ $slot }}
</div>
