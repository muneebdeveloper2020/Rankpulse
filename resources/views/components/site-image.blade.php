@props(['site'])
<rp-site-image
    {{ $attributes }}
    data-domain="{{ $site->domain }}"
    @if($site->logo_path) data-logo-url="{{ route('projects.logo', $site->id) }}?v={{ substr(hash('sha256', $site->logo_path), 0, 12) }}" @endif
    aria-hidden="true"
>
    <img alt="" decoding="async" loading="lazy" referrerpolicy="no-referrer">
    <span class="site-image-letter">{{ strtoupper(mb_substr($site->name, 0, 1)) }}</span>
</rp-site-image>
