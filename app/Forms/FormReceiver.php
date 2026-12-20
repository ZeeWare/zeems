<?php

namespace App\Forms;

use App\Models\Form;
use App\Models\FormSubmission;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Takes a visitor's answers to a form: checks them, stops spam, stores them,
 * e-mails them and calls the form's webhook.
 *
 * Spam: a field people never see (bots fill it in), a minimum time between
 * showing the form and sending it (when the page's script reports it) and a
 * limit per visitor on the route. Spam gets the same answer as a real
 * submission, so bots learn nothing.
 */
class FormReceiver
{
    /** The field people never see. */
    public const HONEYPOT = '_zeems_website';

    /** When the page's script showed the form, in milliseconds since 1970. */
    public const STARTED = '_zeems_started';

    /** The page the form was sent from. */
    public const RETURN = '_zeems_return';

    public const LOCALE = '_zeems_locale';

    /** Faster than this is not a person. */
    public const MIN_SECONDS = 2;

    public function __construct(private readonly Hooks $hooks) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, spam: bool, errors: array<string, string>, submission: FormSubmission|null, data: array<string, mixed>}
     */
    public function receive(Form $form, array $input, ?string $pageUrl = null, ?string $userAgent = null): array
    {
        $result = ['ok' => true, 'spam' => false, 'errors' => [], 'submission' => null, 'data' => []];

        if ($this->isSpam($input)) {
            return ['spam' => true] + $result;
        }

        $data = [];
        $errors = [];

        foreach ($form->fieldList() as $field) {
            [$value, $error] = $field->check($input[$field->key] ?? null);
            $data[$field->key] = $value;

            if ($error !== null) {
                $errors[$field->key] = $error;
            }
        }

        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'data' => $data] + $result;
        }

        $data = $this->hooks->apply('form.data', $data, $form);
        $locale = is_string($input[self::LOCALE] ?? null) && preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})?$/', $input[self::LOCALE]) ? $input[self::LOCALE] : null;

        $submission = new FormSubmission([
            'form_id' => $form->id,
            'data' => $data,
            'page_url' => $pageUrl !== null ? Str::limit($pageUrl, 2000, '') : null,
            'locale' => $locale,
            'user_agent' => $userAgent !== null ? Str::limit($userAgent, 250, '') : null,
        ]);
        $submission->setRelation('form', $form);

        if ($form->storesSubmissions()) {
            $submission->save();
        }

        $this->hooks->fire('form.submitted', $submission, $form);

        // E-mail and webhook once the visitor has their answer.
        // (Not a queued job: an answer that is not kept has nothing to be loaded again from.)
        app()->terminating(fn () => $this->deliver($form, $submission));

        return ['submission' => $submission, 'data' => $data] + $result;
    }

    /** @param  array<string, mixed>  $input */
    private function isSpam(array $input): bool
    {
        if (filled($input[self::HONEYPOT] ?? null)) {
            return true;
        }

        $started = $input[self::STARTED] ?? null;

        if (is_numeric($started) && (int) $started > 0) {
            $seconds = (microtime(true) * 1000 - (int) $started) / 1000;

            // Faster than a person, or a time from the future (a clock off by a day is not a person either).
            if ($seconds < self::MIN_SECONDS && $seconds > -60) {
                return true;
            }
        }

        return false;
    }

    /** Send the e-mail and call the webhook. A failure is reported, never shown to the visitor. */
    public function deliver(Form $form, FormSubmission $submission): void
    {
        if ($addresses = $form->notifyAddresses()) {
            try {
                Mail::to($addresses)->send(new SubmissionMail($form, $submission));
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($url = $form->setting('webhook_url')) {
            try {
                Http::timeout(10)->acceptJson()->post((string) $url, $this->payload($form, $submission))->throw();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array<string, mixed> What the webhook receives. */
    public function payload(Form $form, FormSubmission $submission): array
    {
        return [
            'event' => 'form.submitted',
            'form' => ['id' => $form->id, 'handle' => $form->handle, 'name' => $form->name],
            'submission' => [
                'id' => $submission->id,
                'data' => (array) $submission->data,
                'answers' => $submission->answers(),
                'page_url' => $submission->page_url,
                'locale' => $submission->locale,
                'created_at' => ($submission->created_at ?? now())->toIso8601String(),
            ],
        ];
    }
}
