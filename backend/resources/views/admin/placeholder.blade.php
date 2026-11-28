@extends('layouts.admin')

@section('title', $title)

@section('content')
{{-- Registered so the sidebar navigation resolves. Modules whose storage the
         marketplace schema does not have yet point here, and each one gets its own
         screen once the tables behind it exist. --}}
<div style="background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 40px; max-width: 720px;">
    <h2 style="font-size: 20px; font-weight: 700; color: #1a1a1a; margin: 0 0 12px;">{{ $title }}</h2>
    <p style="font-size: 14px; line-height: 1.7; color: #555; margin: 0;">
        This section is part of the admin panel that is still being ported. The data it needs
        lives in different tables in this marketplace, so its screen is not wired up yet.
    </p>
    <p style="font-size: 13px; line-height: 1.7; color: #777; margin: 16px 0 0;">
        The <a href="{{ route('admin.dashboard') }}" style="color: #2196F3; font-weight: 600;">dashboard</a> is
        already live and shows the current order, revenue and sales figures.
    </p>
</div>
@endsection