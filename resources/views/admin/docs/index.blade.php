@extends('layouts.app')

@section('content')
    <div class="container">
        <p class="lead">{{ __('admin-docs.overview.summary') }}</p>

        @foreach ($sections as $sectionKey => $slugs)
            <h2 class="h5 mt-4 mb-3">{{ __('admin-docs.sections.'.$sectionKey) }}</h2>
            <div class="row">
                <x-admin-tile-grid :items="array_map(fn (string $slug): array => [
                    'route' => 'admin.docs.'.$slug,
                    'label' => 'admin-docs.pages.'.$slug.'.title',
                    'desc' => 'admin-docs.pages.'.$slug.'.summary',
                    'icon' => config('admin-docs.pages.'.$slug.'.icon'),
                    'color' => config('admin-docs.pages.'.$slug.'.color'),
                ], $slugs)" />
            </div>
        @endforeach
    </div>
@endsection
