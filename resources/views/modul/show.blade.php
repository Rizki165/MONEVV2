@extends('layouts.app')

@section('title', $module['label'])

@section('content')
<div class="space-y-6">
    <x-page-header :title="$module['label']" :description="$module['description']" />

    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
        @foreach ($module['items'] as $item)
        <x-module-tile :href="$item['url']" :label="$item['label']" :icon="$item['icon']" :detail="$item['hint']" :figure="$figures[$item['label']] ?? null" />
        @endforeach
    </div>
</div>
@endsection
