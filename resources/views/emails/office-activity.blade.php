@extends('emails.layout', ['subject' => __('app.emails.office.'.$activity.'.subject', ['client' => $client?->name ?? '', 'title' => $request->title])])

@section('content')
    <p style="margin:0 0 12px;font-size:17px;font-weight:bold;">{{ __('app.emails.office.'.$activity.'.title') }}</p>
    <p style="margin:0 0 12px;">
        {{ __('app.emails.office.'.$activity.'.body', ['client' => $client?->name ?? '', 'title' => $request->title]) }}
    </p>

    @include('emails.partials.button', ['url' => $requestUrl, 'label' => __('app.emails.office.button')])
@endsection

@section('footer')
    {{ __('app.emails.office.footer') }}
@endsection
