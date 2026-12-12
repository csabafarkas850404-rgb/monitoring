{{-- A státuszoldal létrehozó és szerkesztő űrlap közös része. --}}
<x-required-note />

<div class="mb-3">
    <x-input-label for="title" class="form-label" required>{{ __('monitoring.status_page.title_label') }}</x-input-label>
    <input type="text" name="title" id="title" maxlength="120" class="form-control @error('title') is-invalid @enderror"
           value="{{ old('title', $page->title) }}" required @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
    <x-field-error field="title" />
</div>

<div class="mb-3">
    <x-input-label for="slug" class="form-label" required>{{ __('monitoring.status_page.slug_label') }}</x-input-label>
    <div class="input-group">
        <span class="input-group-text">{{ rtrim(url('/status'), '/') }}/</span>
        <input type="text" name="slug" id="slug" minlength="3" maxlength="64" pattern="[a-z0-9]+(-[a-z0-9]+)*" class="form-control @error('slug') is-invalid @enderror"
               value="{{ old('slug', $page->slug) }}" required aria-describedby="slug-help @error('slug') slug-error @enderror" @error('slug') aria-invalid="true" @enderror>
    </div>
    <div id="slug-help" class="form-text">{{ __('monitoring.status_page.slug_help') }}</div>
    <x-field-error field="slug" />
</div>

<div class="form-check form-switch mb-3">
    <input type="hidden" name="is_public" value="0">
    <input type="checkbox" class="form-check-input" role="switch" name="is_public" id="is_public" value="1" @checked((bool) old('is_public', $page->is_public))>
    <label class="form-check-label" for="is_public">{{ __('monitoring.status_page.public_label') }}</label>
    <div class="form-text">{{ __('monitoring.status_page.public_help') }}</div>
</div>

<div class="mb-3">
    <x-input-label for="password" class="form-label">{{ __('monitoring.status_page.password_label') }}</x-input-label>
    <x-password-input id="password" name="password" minlength="8" maxlength="100" autocomplete="new-password" class="@error('password') is-invalid @enderror"
           aria-describedby="password-help @error('password') password-error @enderror" :aria-invalid="$errors->has('password') ? 'true' : null" />
    <div id="password-help" class="form-text">{{ $page->exists && $page->isPasswordProtected() ? __('monitoring.status_page.password_set_help') : __('monitoring.status_page.password_help') }}</div>
    <x-field-error field="password" />
    @if ($page->exists && $page->isPasswordProtected())
        <div class="form-check mt-2">
            <input type="checkbox" class="form-check-input" name="remove_password" id="remove_password" value="1" @checked(old('remove_password'))>
            <label class="form-check-label" for="remove_password">{{ __('monitoring.status_page.remove_password') }}</label>
        </div>
    @endif
</div>

<fieldset class="mb-4">
    <legend class="form-label fs-6 fw-normal">{{ __('monitoring.status_page.monitors_label') }}</legend>
    <p class="form-text mt-0">{{ __('monitoring.status_page.monitors_help') }}</p>
    @forelse ($monitors as $monitor)
        @php
            $isSelected = in_array($monitor->id, array_map('intval', (array) old('monitors', array_keys($selected))), true);
        @endphp
        <div class="row g-2 align-items-center mb-2">
            <div class="col-12 col-md-5">
                <div class="form-check">
                    <input type="checkbox" class="form-check-input" name="monitors[]" id="monitor-{{ $monitor->id }}" value="{{ $monitor->id }}" @checked($isSelected)>
                    <label class="form-check-label" for="monitor-{{ $monitor->id }}">{{ $monitor->name }}</label>
                </div>
            </div>
            <div class="col-8 col-md-5">
                <label for="display-name-{{ $monitor->id }}" class="visually-hidden">{{ __('monitoring.status_page.display_name_label') }}</label>
                <input type="text" name="display_name[{{ $monitor->id }}]" id="display-name-{{ $monitor->id }}" maxlength="120" class="form-control form-control-sm"
                       placeholder="{{ __('monitoring.status_page.display_name_label') }}" value="{{ old('display_name.'.$monitor->id, $selected[$monitor->id]['display_name'] ?? '') }}">
            </div>
            <div class="col-4 col-md-2">
                <label for="sort-order-{{ $monitor->id }}" class="visually-hidden">{{ __('monitoring.status_page.sort_order_label') }}</label>
                <input type="number" name="sort_order[{{ $monitor->id }}]" id="sort-order-{{ $monitor->id }}" min="0" max="65535" class="form-control form-control-sm"
                       placeholder="{{ __('monitoring.status_page.sort_order_label') }}" value="{{ old('sort_order.'.$monitor->id, $selected[$monitor->id]['sort_order'] ?? '') }}">
            </div>
        </div>
    @empty
        <p class="mb-1 text-body-secondary">{{ __('monitoring.status_page.monitors_none') }}</p>
    @endforelse
    <x-field-error field="monitors.*" id="monitors-error" />
</fieldset>

@if ($page->exists && $page->is_public && ! $page->isPasswordProtected())
    {{-- Beágyazható jelvények: csak a nyilvános, jelszó nélküli oldalhoz működnek (lásd StatusPageBadgeController). --}}
    @php
        $badges = [
            'status' => route('status-page.badge', $page->slug),
            'uptime' => route('status-page.uptime-badge', $page->slug),
        ];
    @endphp
    <section class="mb-4" aria-labelledby="badges-title">
        <h2 id="badges-title" class="h6">{{ __('monitoring.badge.title') }}</h2>
        <p class="form-text mt-0">{{ __('monitoring.badge.help') }}</p>
        @foreach ($badges as $key => $badgeUrl)
            <div class="mb-3">
                <img src="{{ $badgeUrl }}" alt="{{ __('monitoring.badge.'.$key, ['days' => \App\Services\StatusPageData::DAYS]) }}" class="mb-2 d-block" height="20">
                <label for="badge-md-{{ $key }}" class="form-label small mb-1">{{ __('monitoring.badge.markdown') }}</label>
                <input type="text" id="badge-md-{{ $key }}" class="form-control form-control-sm font-monospace mb-2" readonly value="[![{{ __('monitoring.badge.'.$key, ['days' => \App\Services\StatusPageData::DAYS]) }}]({{ $badgeUrl }})]({{ route('status-page.show', $page->slug) }})">
                <label for="badge-html-{{ $key }}" class="form-label small mb-1">HTML</label>
                <input type="text" id="badge-html-{{ $key }}" class="form-control form-control-sm font-monospace" readonly value='<a href="{{ route('status-page.show', $page->slug) }}"><img src="{{ $badgeUrl }}" alt="{{ __('monitoring.badge.'.$key, ['days' => \App\Services\StatusPageData::DAYS]) }}"></a>'>
            </div>
        @endforeach
    </section>
@endif

<div class="d-flex flex-wrap gap-2">
    <button type="submit" class="btn btn-primary">{{ $page->exists ? __('monitoring.form.save_update') : __('monitoring.status_page.save_create') }}</button>
    <a href="{{ route('status-pages.index') }}" class="btn btn-outline-secondary">{{ __('monitoring.form.cancel') }}</a>
</div>
