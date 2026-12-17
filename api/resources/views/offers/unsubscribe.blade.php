@extends('mail.layout')

@section('title', __('Stop receiving offers by e-mail?'))

@section('content')
    <p style="margin:0 0 16px;">{{ __('Stop receiving offers by e-mail?') }}</p>
    <p style="margin:0 0 24px;color:#6b7280;">{{ __('Your course and your access do not change.') }}</p>
    {{-- Only this button opts out, never the link that opened the page: a mail
         gateway opens every link of an e-mail before the student reads it. --}}
    <form method="post" action="{{ $action }}" style="margin:0 0 32px;">
        <button type="submit" style="display:inline-block;min-height:44px;background-color:#1F3A5F;color:#ffffff;border:0;padding:12px 24px;border-radius:8px;font:bold 16px Tahoma,Arial,sans-serif;cursor:pointer;">{{ __('Stop receiving offers by e-mail') }}</button>
    </form>
@endsection
