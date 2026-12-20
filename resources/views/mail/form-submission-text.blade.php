{!! __('forms.mail.heading', ['form' => $form->name]) !!}

@foreach ($answers as $answer)
{!! $answer['label'] !!}: {!! $answer['value'] !!}
@endforeach

@if ($submission->page_url)
{!! __('forms.mail.from_page', ['url' => $submission->page_url]) !!}
@endif
@if ($adminUrl)
{!! __('forms.mail.open') !!}: {!! $adminUrl !!}
@endif
