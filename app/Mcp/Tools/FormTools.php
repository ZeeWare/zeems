<?php

namespace App\Mcp\Tools;

use App\Api\Present;
use App\Auth\Permission;
use App\Forms\FormField;
use App\Forms\FormInput;
use App\Mcp\Context;
use App\Mcp\Registry;
use App\Mcp\Tool;
use App\Models\Form;
use App\Models\FormSubmission;

/** Forms: list, read, create and change them, and read what visitors sent. */
final class FormTools
{
    public static function register(Registry $registry): void
    {
        $registry->add(Tool::make('list_forms')
            ->title('List forms')
            ->description('The site\'s forms, with how many answers each has and how many are unread. Show a form on a page with a block {"type": "form", "data": {"form": "<handle>"}}.')
            ->permission(Permission::FORMS_MANAGE)
            ->readOnly()
            ->handle(fn () => ['forms' => Form::query()->withCount(['submissions', 'submissions as unread' => fn ($q) => $q->whereNull('read_at')])->orderBy('name')->get()
                ->map(fn (Form $form) => self::summary($form) + ['submissions' => $form->submissions_count, 'unread' => $form->unread])->all()]));

        $registry->add(Tool::make('get_form')
            ->title('Get a form')
            ->description('A form\'s fields and settings, and the pages that show it.')
            ->input(['handle' => ['type' => 'string']], ['handle'])
            ->permission(Permission::FORMS_MANAGE)
            ->readOnly()
            ->handle(function (array $args, Context $context) {
                $form = Form::query()->where('handle', $args['handle'])->firstOrFail();
                $context->subject('form', $form->id);

                return ['form' => self::details($form)];
            }));

        $field = [
            'type' => 'object',
            'properties' => [
                'key' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$'],
                'label' => ['type' => 'string'],
                'type' => ['type' => 'string', 'enum' => FormField::TYPES],
                'required' => ['type' => 'boolean'],
                'options' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'For select, radio and checkboxes: value => label.'],
                'placeholder' => ['type' => 'string'],
                'hint' => ['type' => 'string'],
            ],
            'required' => ['label', 'type'],
        ];
        $settings = [
            'type' => 'object',
            'properties' => [
                'submit_label' => ['type' => 'string'],
                'success_message' => ['type' => 'string'],
                'redirect_url' => ['type' => 'string', 'description' => 'A path ("/thanks") or https:// address to send visitors to after sending.'],
                'notify' => ['type' => 'string', 'description' => 'E-mail addresses that get each answer, separated by commas.'],
                'webhook_url' => ['type' => 'string'],
                'store' => ['type' => 'boolean', 'description' => 'Keep answers in the admin. Default true.'],
                'retention_days' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Delete answers after this many days; 0 keeps them.'],
                'action' => ['type' => 'string', 'description' => 'An https:// address of another service to send the form to instead of ZeeMS.'],
            ],
        ];

        $registry->add(Tool::make('save_form')
            ->title('Create or change a form')
            ->description('Without "handle" of an existing form, a new form is created. Fields replace the old ones when given; settings not given are kept.')
            ->input([
                'handle' => ['type' => 'string', 'description' => 'The form to change, or the handle for a new one.'],
                'name' => ['type' => 'string'],
                'fields' => ['type' => 'array', 'items' => $field, 'minItems' => 1],
                'settings' => $settings,
            ])
            ->permission(Permission::FORMS_MANAGE)
            ->handle(function (array $args, Context $context) {
                $form = isset($args['handle']) ? Form::query()->where('handle', $args['handle'])->first() : null;

                $data = FormInput::validate([
                    'name' => $args['name'] ?? $form?->name,
                    'handle' => $args['handle'] ?? null,
                    'fields' => $args['fields'] ?? $form?->fields,
                    'settings' => array_merge((array) ($form?->settings ?? []), (array) ($args['settings'] ?? [])),
                ], $form);

                $form ? $form->update($data) : $form = Form::create($data);
                $context->subject('form', $form->id);

                return ['form' => self::details($form->refresh())];
            }));

        $registry->add(Tool::make('list_form_submissions')
            ->title('List a form\'s answers')
            ->description('What visitors sent with a form, newest first. Answers contain personal data: only use them for what the person asked.')
            ->input([
                'handle' => ['type' => 'string'],
                'unread_only' => ['type' => 'boolean'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
            ], ['handle'])
            ->permission(Permission::FORMS_MANAGE)
            ->readOnly()
            ->handle(function (array $args, Context $context) {
                $form = Form::query()->where('handle', $args['handle'])->firstOrFail();
                $context->subject('form', $form->id);

                return ['submissions' => $form->submissions()
                    ->when($args['unread_only'] ?? false, fn ($q) => $q->whereNull('read_at'))
                    ->latest('id')->limit($args['limit'] ?? 50)->get()
                    ->map(fn (FormSubmission $s) => [
                        'id' => $s->id,
                        'created_at' => $s->created_at?->toIso8601String(),
                        'read' => $s->read_at !== null,
                        'page_url' => $s->page_url,
                        'answers' => $s->setRelation('form', $form)->answers(),
                    ])->all()];
            }));
    }

    private static function summary(Form $form): array
    {
        return ['handle' => $form->handle, 'name' => $form->name, 'fields' => count($form->fieldList())];
    }

    private static function details(Form $form): array
    {
        return Present::form($form) + [
            'settings' => (array) $form->settings,
            'pages' => $form->pages()->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'path' => $p->path()])->all(),
            'admin_url' => route('admin.forms.edit', $form),
        ];
    }
}
