@props(['profile', 'name'])

{{--
    Kis kör alakú profilkép a navbar user-dropdownjához - ugyanazt az
    avatarUrl()/kezdőbetű-placeholder mintát követi, mint a
    resources/views/components/avatar-manager.blade.php (avatar-cropper),
    csak sokkal kisebb méretben.
--}}
@if ($profile?->avatarUrl())
    <img src="{{ $profile->avatarUrl() }}" alt="" class="nav-avatar" data-nav-avatar>
@else
    <span class="nav-avatar nav-avatar-placeholder" data-nav-avatar>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($name, 0, 1)) }}</span>
@endif
