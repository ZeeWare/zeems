<?php

namespace App\Http\Controllers\Front;

use App\Forms\FormReceiver;
use App\Http\Controllers\Controller;
use App\Installer\InstallState;
use App\Languages\Languages;
use App\Models\Form;
use App\Support\Origins;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives forms: POST /zeems/forms/<handle>, from the live site, from a
 * static site on another host, or from a headless front end.
 *
 * Without JavaScript the browser posts the form and is sent back to the page
 * (#zeems-form-<handle>-sent shows the thank-you text, also on a static
 * page), or shown what to fix. With the form script, or with
 * Accept: application/json, the answer is JSON.
 *
 * No session or CSRF token: a static page cannot have one. Browsers must
 * come from one of the site's own origins (see Origins), and each visitor
 * may send a few forms a minute.
 */
class FormController extends Controller
{
    public function __invoke(Request $request, FormReceiver $receiver, string $handle): Response
    {
        $origin = $request->headers->get('Origin');
        $cors = $origin && Origins::allows($origin, $request->getHost())
            ? ['Access-Control-Allow-Origin' => $origin, 'Vary' => 'Origin']
            : ['Vary' => 'Origin'];

        if ($request->isMethod('OPTIONS')) {
            return response('', 204, $cors + [
                'Access-Control-Allow-Methods' => 'POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, Accept',
                'Access-Control-Max-Age' => '86400',
            ]);
        }

        $json = $request->expectsJson() || $request->isJson();

        if (! InstallState::fromConfig()->isInstalled()) {
            abort(503);
        }

        // Another site's page may not send visitors' answers here.
        if ($origin && ! isset($cors['Access-Control-Allow-Origin'])) {
            return $json
                ? response()->json(['ok' => false, 'message' => __('front.forms.errors.origin')], 403, $cors)
                : response(__('front.forms.errors.origin'), 403, $cors);
        }

        $form = Form::query()->where('handle', $handle)->first();

        if (! $form) {
            return $json
                ? response()->json(['ok' => false, 'message' => __('front.forms.errors.unknown')], 404, $cors)
                : response(__('front.forms.errors.unknown'), 404, $cors);
        }

        // Messages in the language of the page the form is on.
        if (is_string($code = $request->input(FormReceiver::LOCALE)) && ($language = Languages::find($code))) {
            Languages::use($language);
        }

        $return = $this->returnUrl($request);
        $result = $receiver->receive($form, $request->all(), $return, $request->userAgent());
        $redirect = $result['ok'] ? $this->redirectUrl($form, $return) : null;

        if ($json) {
            return response()->json(array_filter([
                'ok' => $result['ok'],
                'message' => $result['ok'] ? $this->successMessage($form) : __('front.forms.errors.check'),
                'errors' => $result['ok'] ? null : $result['errors'],
                'redirect' => $redirect,
            ], fn ($v) => $v !== null), $result['ok'] ? 200 : 422, $cors);
        }

        if (! $result['ok']) {
            return response()->view('forms.result', [
                'form' => $form,
                'ok' => false,
                'problems' => array_map(fn ($key, $message) => ['label' => $form->field($key)?->label ?? $key, 'message' => $message], array_keys($result['errors']), $result['errors']),
                'back' => $return,
            ], 422, $cors);
        }

        if ($redirect || $return) {
            return redirect()->away($redirect ?? $return.'#zeems-form-'.$form->handle.'-sent', 303)->withHeaders($cors);
        }

        return response()->view('forms.result', ['form' => $form, 'ok' => true, 'message' => $this->successMessage($form), 'back' => null], 200, $cors);
    }

    /** The page the form was on, when it is one of the site's. */
    private function returnUrl(Request $request): ?string
    {
        foreach ([$request->input(FormReceiver::RETURN), $request->headers->get('Referer')] as $url) {
            if (is_string($url) && strlen($url) <= 2000 && Origins::allows($url, $request->getHost())) {
                return strtok($url, '#') ?: null;
            }
        }

        return null;
    }

    /** The form's thank-you page, on the same site as the form when it is a path. */
    private function redirectUrl(Form $form, ?string $return): ?string
    {
        $to = (string) $form->setting('redirect_url', '');

        if ($to === '') {
            return null;
        }

        if (str_starts_with($to, '/')) {
            return ($return ? Origins::normalize($return) : rtrim(url('/'), '/')).$to;
        }

        return $to;
    }

    private function successMessage(Form $form): string
    {
        return (string) $form->setting('success_message', __('front.forms.sent'));
    }
}
