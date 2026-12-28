@extends('emails.layout', ['subject' => __('app.emails.invitation.title', ['title' => $request->title])])

@section('content')
    <p style="margin:0 0 12px;font-size:17px;font-weight:bold;">{{ __('app.emails.invitation.title', ['title' => $request->title]) }}</p>
    <p style="margin:0 0 12px;">{{ __('app.emails.greeting', ['name' => $client?->name ?? '']) }}</p>
    <p style="margin:0 0 12px;">
        {{ __($reopened ? 'app.emails.invitation.reopened_intro' : 'app.emails.invitation.intro', ['office' => $officeName]) }}
    </p>
    <p style="margin:0 0 12px;">
        {{ $dueDate ? __('app.emails.invitation.due', ['date' => $dueDate]) : __('app.emails.invitation.due_none') }}
    </p>

    @include('emails.partials.button', ['url' => $portalUrl, 'label' => __('app.emails.invitation.button')])

    <p style="margin:12px 0 0;font-size:13px;color:#475569;">{{ __('app.emails.invitation.no_login') }}</p>
    <p style="margin:12px 0 0;font-size:13px;color:#475569;">
        {{ __('app.emails.invitation.link_fallback') }}<br>
        <a href="{{ $portalUrl }}" style="color:#0f766e;word-break:break-all;">{{ $portalUrl }}</a>
    </p>
    <p style="margin:12px 0 0;font-size:13px;color:#475569;">{{ __('app.emails.invitation.expires') }}</p>
    <p style="margin:20px 0 0;">{{ __('app.emails.thanks') }}<br>{{ __('app.emails.team', ['office' => $officeName]) }}</p>
@endsection

@section('footer')
    {{ __('app.emails.footer') }}
@endsection
