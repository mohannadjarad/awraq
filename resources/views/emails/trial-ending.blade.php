@extends('emails.layout', ['subject' => __('app.emails.trial.subject', ['days' => $daysLeft])])

@section('content')
    <p style="margin:0 0 12px;font-size:17px;font-weight:bold;">{{ __('app.emails.trial.title') }}</p>
    <p style="margin:0 0 12px;">{{ __('app.emails.greeting', ['name' => $ownerName]) }}</p>
    <p style="margin:0 0 12px;">
        {{ __('app.emails.trial.intro', ['office' => $officeName, 'date' => $trialEndsAt, 'days' => $daysLeft]) }}
    </p>
    <p style="margin:0 0 12px;">{{ __('app.emails.trial.body') }}</p>

    @include('emails.partials.button', ['url' => $plansUrl, 'label' => __('app.emails.trial.button')])

    <p style="margin:12px 0 0;font-size:13px;color:#475569;">{{ __('app.emails.trial.no_action') }}</p>
@endsection

@section('footer')
    {{ __('app.emails.office.footer') }}
@endsection
