@include('partials.social-share', ['shareTitle' => $listing->title, 'shareUrl' => $canonicalUrl])
@if(auth()->user()?->role === \App\Enums\UserRole::SUPERVISOR)
    @include('partials.listing-hub-share')
@endif
