@php
    $languages = config('app.available_languages');
    // Flag icons are named after countries; only English differs from its language code.
    // A new flag must also be listed in $flag-icons-included-countries (resources/sass/_app.scss).
    $flag = fn (string $code) => $code === 'en' ? 'gb' : $code;
    $current = array_key_exists(app()->getLocale(), $languages) ? app()->getLocale() : 'en';
@endphp
<div class="dropdown text-end">
    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="language-selector"
        data-coreui-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Language') }}: {{ $languages[$current] }}">
        <span class="fi fi-{{ $flag($current) }} fi-custom me-1" aria-hidden="true"></span>
        {{ $languages[$current] }}
    </button>
    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="language-selector">
        @foreach ($languages as $code => $name)
            <li>
                <a href="?language={{ $code }}" lang="{{ $code }}" hreflang="{{ $code }}"
                    @class(['dropdown-item', 'active' => $code === $current]) @if ($code === $current) aria-current="true" @endif>
                    <span class="fi fi-{{ $flag($code) }} fi-custom me-2" aria-hidden="true"></span>{{ $name }}
                </a>
            </li>
        @endforeach
    </ul>
</div>
