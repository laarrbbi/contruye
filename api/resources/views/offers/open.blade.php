@extends('mail.layout')

@section('title', $title)

@section('head')
    {{-- The page goes on to the offer by itself. The click is counted by the
         browser that shows it (offers/click.js, before the page has loaded),
         never by a mail gateway that only fetches the e-mail's links. --}}
    <script src="{{ $script }}"></script>
    <meta http-equiv="refresh" content="0;url={{ $target }}">
@endsection

@section('content')
    <p lang="{{ $textLang }}" dir="{{ $textDir }}" style="margin:0 0 24px;text-align:{{ $textDir === 'rtl' ? 'right' : 'left' }};">{{ $title }}</p>
    <x-mail.button :href="$target">{{ $ctaLabel }}</x-mail.button>
@endsection
