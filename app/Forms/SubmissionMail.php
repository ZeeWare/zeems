<?php

namespace App\Forms;

use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A new answer to a form, to the addresses the form notifies. Replies go to the visitor. */
class SubmissionMail extends Mailable
{
    public function __construct(public Form $form, public FormSubmission $submission) {}

    public function envelope(): Envelope
    {
        $replyTo = [];

        if (($field = $this->form->replyToField()) && filter_var($this->submission->value($field->key), FILTER_VALIDATE_EMAIL)) {
            $replyTo[] = new Address((string) $this->submission->value($field->key));
        }

        return new Envelope(
            subject: __('forms.mail.subject', ['form' => $this->form->name, 'site' => Setting::get('site.name', config('app.name'))]),
            replyTo: $replyTo,
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.form-submission',
            text: 'mail.form-submission-text',
            with: [
                'form' => $this->form,
                'answers' => $this->submission->answers(),
                'submission' => $this->submission,
                'adminUrl' => $this->submission->exists ? route('admin.forms.submissions.show', [$this->form, $this->submission]) : null,
            ],
        );
    }
}
