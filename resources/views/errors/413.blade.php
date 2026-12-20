{{-- The request (usually an upload) was larger than the server accepts in one go: PHP's post_max_size or the web server's limit. --}}
@extends('errors.layout')

@section('code', '413')
@section('title', __('errors.413.title'))

@section('message')
    <p>{{ __('errors.413.text') }}</p>
    @php($limit = trim((string) ini_get('post_max_size')))
    @if ($limit !== '' && $limit !== '0')
        <p>{{ __('errors.413.limit', ['max' => preg_replace('/^(\d+)\s*([KMG])$/i', '$1 $2B', $limit)]) }}</p>
    @endif
    <p>{{ __('errors.413.tip') }}</p>
@endsection
