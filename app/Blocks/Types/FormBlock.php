<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\RenderContext;
use App\Forms\FormReceiver;
use App\Models\Form;

/**
 * A form from Forms in the admin, such as "Contact us". A plain HTML form
 * that works without JavaScript, also on static sites: it posts to ZeeMS
 * at its own address. A small script sends it in the background when it can,
 * shows what to fix next to each field and reports "generate_lead" to GA4.
 */
class FormBlock extends Block
{
    public function type(): string
    {
        return 'form';
    }

    public function label(): string
    {
        return __('forms.block.label');
    }

    public function icon(): string
    {
        return '✉';
    }

    public function fields(): array
    {
        $forms = Form::choices();

        return [
            ['name' => 'form', 'kind' => 'select', 'inline' => true, 'label' => __('forms.block.form'),
                'options' => $forms ?: ['' => __('forms.block.none')], 'hint' => __('forms.block.hint')],
            ['name' => 'heading', 'kind' => 'text', 'label' => __('forms.block.heading'), 'max' => 200],
        ];
    }

    public function isEmpty(array $data): bool
    {
        return $this->form($data) === null;
    }

    public function viewData(array $data, RenderContext $context): array
    {
        $form = $this->form($data);
        $zeems = $form->postsToZeems();

        if ($zeems) {
            $context->flag('form');
        }

        return [
            'form' => $form,
            'fields' => $form->fieldList(),
            'action' => $form->actionUrl(),
            'zeems' => $zeems,
            'id' => 'zeems-form-'.$form->handle,
            'submit' => (string) $form->setting('submit_label', __('front.forms.submit')),
            'success' => (string) $form->setting('success_message', __('front.forms.sent')),
            'hidden' => $zeems ? [
                FormReceiver::RETURN => url()->current(),
                FormReceiver::LOCALE => $context->locale(),
                FormReceiver::STARTED => '',
            ] : [],
            'honeypot' => FormReceiver::HONEYPOT,
        ];
    }

    public function text(array $data): string
    {
        return '';
    }

    private function form(array $data): ?Form
    {
        $handle = (string) ($data['form'] ?? '');

        return $handle === '' ? null : Form::query()->where('handle', $handle)->first();
    }
}
