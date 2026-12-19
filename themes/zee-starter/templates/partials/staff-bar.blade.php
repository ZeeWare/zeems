@staff
    <div class="staff-bar">
        @unless ($page->isPublished())
            <span>{{ __('front.draft') }}</span>
        @endunless
        <a href="{{ route('admin.pages.edit', $page) }}">{{ __('front.edit') }}</a>
    </div>
@endstaff
