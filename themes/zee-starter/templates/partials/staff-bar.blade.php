{{-- Not in the editor's preview, where the page may not be saved yet. --}}
@staff
@unless ($preview ?? false)
    <div class="staff-bar">
        @unless ($page->isPublished())
            <span>{{ __('front.draft') }}</span>
        @endunless
        <a href="{{ route('admin.pages.edit', $page) }}">{{ __('front.edit') }}</a>
    </div>
@endunless
@endstaff
