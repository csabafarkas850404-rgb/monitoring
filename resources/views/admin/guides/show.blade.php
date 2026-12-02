@extends('layouts.app')

@section('content')
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-8">
                <p class="lead">{{ $guide['intro'] }}</p>

                @foreach ($guide['sections'] as $section)
                    <div class="card mb-3">
                        <div class="card-header py-3">
                            <h5 class="mb-0 text-primary-emphasis">{{ $section['title'] }}</h5>
                        </div>
                        <div class="card-body">
                            <ol class="mb-0">
                                @foreach ($section['items'] as $item)
                                    <li class="mb-2">{{ $item }}</li>
                                @endforeach
                            </ol>

                            @isset($section['code'])
                                <pre class="bg-body-tertiary p-3 rounded small mt-3 mb-0"><code>{{ $section['code'] }}</code></pre>
                            @endisset

                            @isset($section['note'])
                                <div class="alert alert-warning small mt-3 mb-0">
                                    <i class="bi bi-exclamation-triangle"></i> {{ $section['note'] }}
                                </div>
                            @endisset
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="col-lg-4">
                <div class="list-group position-sticky" style="top: 1rem;">
                    @foreach ($guides as $key => $otherGuide)
                        <a href="{{ route('admin.guides.'.$key) }}" class="list-group-item list-group-item-action {{ $key === $guideKey ? 'active' : '' }}" @if ($key === $guideKey) aria-current="page" @endif>
                            <div class="fw-semibold"><i class="bi {{ $otherGuide['icon'] }}"></i> {{ $otherGuide['title'] }}</div>
                            <div class="small {{ $key === $guideKey ? '' : 'text-muted' }}">{{ $otherGuide['summary'] }}</div>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endsection
