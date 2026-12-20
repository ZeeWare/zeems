<!DOCTYPE html>
<html>
<body style="font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #1f1f1f; line-height: 1.5;">
<h2 style="font-size: 18px;">{{ __('forms.mail.heading', ['form' => $form->name]) }}</h2>
<table cellpadding="6" style="border-collapse: collapse;">
    @foreach ($answers as $answer)
        <tr>
            <th align="left" valign="top" style="border-bottom: 1px solid #e0e0e0; padding-right: 16px;">{{ $answer['label'] }}</th>
            <td style="border-bottom: 1px solid #e0e0e0; white-space: pre-wrap;">{{ $answer['value'] }}</td>
        </tr>
    @endforeach
</table>
@if ($submission->page_url)
    <p style="color: #5f6368; font-size: 13px;">{{ __('forms.mail.from_page', ['url' => $submission->page_url]) }}</p>
@endif
@if ($adminUrl)
    <p><a href="{{ $adminUrl }}">{{ __('forms.mail.open') }}</a></p>
@endif
</body>
</html>
