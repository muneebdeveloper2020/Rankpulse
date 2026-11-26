@extends('layouts.app')
@section('title', 'Projects & competitors')
@section('crumb', 'Projects')
@section('content')
<div class="page-head"><div><div class="eyebrow">YOUR PORTFOLIO</div><h1>Projects & competitors<span class="accent-dot">.</span></h1><p>Each website has its own keywords, AI prompts, and ranking context.</p></div><a class="btn" href="{{ route('keywords') }}">All keywords →</a></div>
<div class="section-grid" @unless($access->can(\App\Services\Access\WorkspaceAccess::CreateProjects)) style="grid-template-columns:1fr" @endunless><section><div class="card-grid">@forelse($sites as $site)<div class="site-card"><x-site-image :site="$site" class="site-initial" /><h3>{{ $site->name }}</h3><p>{{ $site->domain }}</p><div class="site-meta"><span><strong>{{ $site->keyword_count }}</strong> keywords</span><span><strong>{{ $site->prompt_count }}</strong> prompts</span></div><a class="btn primary full" style="margin-top:17px" href="{{ route('projects.show',$site->id) }}">Open project <span>→</span></a><div class="site-meta" style="margin-top:18px"><span><strong>{{ $site->competitors->count() }}</strong> competitors</span></div>@if($canEdit)<form method="post" action="{{ route('competitors.add',$site->id) }}" style="margin-top:12px">@csrf<label class="field">Add competitor<input name="domain" placeholder="competitor.com" required></label><button class="btn" style="margin-top:9px" type="submit">Add domain</button></form>@endif @if($site->competitors->isNotEmpty())<div style="margin-top:12px">@foreach($site->competitors as $competitor)<form method="post" action="{{ route('competitors.remove',['siteId'=>$site->id,'id'=>$competitor->id]) }}" class="site-meta" style="padding:8px 0">@csrf @method('DELETE')<span>{{ $competitor->domain }}</span>@if($canEdit)<button class="text-link" type="submit" aria-label="Remove {{ $competitor->domain }}">Remove</button>@endif</form>@endforeach</div>@endif</div>@empty<div class="panel pad"><div class="empty-icon" style="margin:0 0 15px">◫</div><h3>No projects yet</h3><p class="muted">{{ $canEdit ? 'Add your first website to choose keyword or AI prompt tracking.' : 'Projects shared with you will appear here.' }}</p></div>@endforelse</div></section>@if($access->can(\App\Services\Access\WorkspaceAccess::CreateProjects))<aside class="panel pad" id="add-site"><div class="eyebrow">NEW PROJECT</div><h2 style="font-size:17px">Add a website</h2><p class="muted" style="font-size:11px;line-height:1.7">Use a root domain. After saving, choose keywords, AI prompts, or both.</p><form method="post" action="{{ route('sites.add') }}">@csrf<label class="field">Project name<input name="name" value="{{ old('name') }}" placeholder="My client website" required maxlength="120"></label><label class="field" style="margin-top:15px">Domain<input name="domain" value="{{ old('domain') }}" placeholder="example.com" required maxlength="255"></label><button class="btn primary full" style="margin-top:18px" type="submit">Create project <span>→</span></button></form></aside>@endif</div>
@if($canEdit && $sites->isNotEmpty())
<section class="panel pad" style="margin-top:18px"><div class="eyebrow">WORKSPACE MANAGEMENT</div><h2 style="font-size:16px">Rename a site</h2><div class="card-grid" style="margin-top:16px">@foreach($sites as $site)<form method="post" action="{{ route('sites.rename',$site->id) }}">@csrf @method('PATCH')<label class="field">{{ $site->domain }}<input name="name" value="{{ $site->name }}" required maxlength="120"></label><button class="btn" style="margin-top:9px" type="submit">Save name</button></form>@endforeach</div></section>
@endif
@if($canEdit && $sites->isNotEmpty())
<section class="panel pad project-logo-settings" style="margin-top:18px">
    <div class="eyebrow">PROJECT BRANDING</div>
    <h2>Site logos</h2>
    <p class="muted">RankPulse looks for a favicon automatically. Upload a PNG, JPG, or WebP logo to replace it across your project.</p>
    <div class="project-logo-grid">
        @foreach($sites as $site)
            <div class="project-logo-setting" id="logo-{{ $site->id }}">
                <x-site-image :site="$site" class="project-logo-preview" />
                <div class="project-logo-setting-copy">
                    <strong>{{ $site->name }}</strong>
                    <small>{{ $site->domain }}</small>
                </div>
                <form method="post" action="{{ route('sites.logo.upload', $site->id) }}" enctype="multipart/form-data" class="project-logo-upload">
                    @csrf
                    <label for="logo-file-{{ $site->id }}">Logo image <span class="muted">(up to 1 MB)</span></label>
                    <input id="logo-file-{{ $site->id }}" type="file" name="logo" accept="image/png,image/jpeg,image/webp" required>
                    <button class="btn" type="submit">Save logo</button>
                </form>
                @if($site->logo_path)
                    <form method="post" action="{{ route('sites.logo.remove', $site->id) }}">
                        @csrf @method('DELETE')
                        <button class="text-link" type="submit">Use site favicon</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
</section>
@endif
@endsection
