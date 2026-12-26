@props([
    'href' => '#',
    'iconClasses' => '',
    'text' => '',
    'active' => false,
])

<li class="nav-item">
    <a @class(['nav-link', 'active' => $active]) href="{{ $href }}">
        <i class="nav-icon {{ $iconClasses }}"></i>
        {{ $text }}
    </a>
</li>
