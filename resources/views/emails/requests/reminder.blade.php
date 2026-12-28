@extends('emails.layout', ['subject' => __('app.emails.reminder.subject', ['title' => $request->title])])

@section('content')
    <p style="margin:0 0 12px;font-size:17px;font-weight:bold;">{{ __('app.emails.reminder.title') }}</p>
    <p style="margin:0 0 12px;">{{ __('app.emails.greeting', ['name' => $client?->name ?? '']) }}</p>
    <p style="margin:0 0 12px;">
        {{ __('app.emails.reminder.intro', ['office' => $officeName, 'title' => $request->title]) }}
    </p>

    @if ($dueDate)
        <p style="margin:0 0 12px;{{ $isOverdue ? 'color:#b91c1c;font-weight:bold;' : '' }}">
            {{ $isOverdue ? __('app.emails.reminder.overdue', ['date' => $dueDate]) : __('app.emails.reminder.due', ['date' => $dueDate]) }}
        </p>
    @endif

    @include('emails.partials.button', ['url' => $portalUrl, 'label' => __('app.emails.reminder.button')])

    @if ($expiresAt)
        <p style="margin:12px 0 0;font-size:13px;color:#475569;">{{ __('app.emails.reminder.expires', ['date' => $expiresAt]) }}</p>
    @endif

    <p style="margin:20px 0 0;">{{ __('app.emails.thanks') }}<br>{{ __('app.emails.team', ['office' => $officeName]) }}</p>
@endsection

@section('footer')
    {{ __('app.emails.footer') }}
@endsection
