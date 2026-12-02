@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <x-admin-tile-grid :items="array_filter($items, fn (array $item): bool => $item['tile'] ?? true)" />
    </div>
</div>
@endsection
