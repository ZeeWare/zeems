<?php

namespace Tests\Feature;

use App\Forms\FormReceiver;
use App\Forms\SubmissionMail;
use App\Models\AccessToken;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Static\StaticSiteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Form Zee', 'site.locale' => 'en', 'site.url' => 'http://localhost', 'static.auto_build' => false]);
    }

    private function contactForm(array $settings = []): Form
    {
        return Form::create([
            'name' => 'Contact',
            'handle' => 'contact',
            'fields' => [
                ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                ['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true],
                ['key' => 'topic', 'label' => 'Topic', 'type' => 'select', 'options' => ['sales' => 'Sales', 'support' => 'Support']],
                ['key' => 'channels', 'label' => 'Reach me by', 'type' => 'checkboxes', 'options' => ['phone' => 'Phone', 'mail' => 'Mail']],
                ['key' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => true],
                ['key' => 'consent', 'label' => 'I agree', 'type' => 'checkbox', 'required' => true],
            ],
            'settings' => $settings + ['store' => true],
        ]);
    }

    private function pageWithForm(string $handle = 'contact'): Page
    {
        return Page::factory()->create(['title' => 'Contact us', 'slug' => 'contact-us', 'blocks' => [
            ['id' => 'f1', 'type' => 'form', 'data' => ['form' => $handle, 'heading' => 'Write to us']],
        ]]);
    }

    private function answers(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'topic' => 'support',
            'channels' => ['mail'],
            'message' => "Hello\nthere",
            'consent' => '1',
            FormReceiver::RETURN => 'http://localhost/contact-us',
            FormReceiver::LOCALE => 'en',
        ];
    }

    public function test_an_editor_creates_a_form_in_the_admin(): void
    {
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR]);

        $this->actingAs($editor)->get('/admin/forms')->assertOk()->assertSee('No forms yet.');
        $this->actingAs($editor)->get('/admin/forms/create')->assertOk()->assertSee('value="message"', false);

        $this->actingAs($editor)->post('/admin/forms', [
            'name' => 'Book a table',
            'fields' => [
                ['label' => 'Your name', 'key' => 'name', 'type' => 'text', 'required' => '1'],
                ['label' => 'Guests', 'key' => 'guests', 'type' => 'select', 'options' => "2\n4\nbig|Six or more"],
                ['label' => '', 'key' => ''],
            ],
            'settings' => ['notify' => 'a@example.com, b@example.com', 'store' => '1', 'retention_days' => '30', 'success_message' => 'See you!'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $form = Form::query()->sole();
        $this->assertSame('book-a-table', $form->handle);
        $this->assertCount(2, $form->fieldList());
        $this->assertSame(['2' => '2', '4' => '4', 'big' => 'Six or more'], $form->field('guests')->options);
        $this->assertSame(['a@example.com', 'b@example.com'], $form->notifyAddresses());
        $this->assertSame(30, $form->setting('retention_days'));

        $this->actingAs($editor)->get('/admin/forms')->assertOk()->assertSee('Book a table');
    }

    public function test_bad_form_definitions_are_refused(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->from('/admin/forms/create')->post('/admin/forms', [
            'name' => 'Broken',
            'fields' => [
                ['label' => 'One', 'key' => 'same', 'type' => 'text'],
                ['label' => 'Two', 'key' => 'same', 'type' => 'text'],
                ['label' => 'Choice', 'key' => 'choice', 'type' => 'radio', 'options' => ''],
                ['label' => 'Hidden', 'key' => '_zeems_return', 'type' => 'text'],
            ],
            'settings' => ['notify' => 'not-an-address', 'action' => 'http://insecure.example'],
        ])->assertSessionHasErrors(['settings.notify', 'settings.action']);

        $this->actingAs($admin)->from('/admin/forms/create')->post('/admin/forms', [
            'name' => 'Broken',
            'fields' => [
                ['label' => 'One', 'key' => 'same', 'type' => 'text'],
                ['label' => 'Two', 'key' => 'same', 'type' => 'text'],
                ['label' => 'Choice', 'key' => 'choice', 'type' => 'radio', 'options' => ''],
                ['label' => 'Hidden', 'key' => '_zeems_return', 'type' => 'text'],
            ],
        ])->assertSessionHasErrors(['fields.1.key', 'fields.2.options', 'fields.3.key']);

        $this->assertSame(0, Form::query()->count());
    }

    public function test_authors_and_analysts_cannot_see_forms(): void
    {
        $this->contactForm();

        foreach ([User::ROLE_AUTHOR, User::ROLE_ANALYST] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/admin/forms')->assertForbidden();
        }
    }

    public function test_the_form_block_renders_an_accessible_form_that_works_without_javascript(): void
    {
        $this->contactForm(['submit_label' => 'Send it']);
        $this->pageWithForm();

        $html = $this->get('/contact-us')->assertOk()->getContent();

        $this->assertStringContainsString('<h2>Write to us</h2>', $html);
        $this->assertStringContainsString('action="'.url('/zeems/forms/contact').'"', $html);
        $this->assertStringContainsString('data-zeems-form="contact"', $html);
        $this->assertStringContainsString('<label for="zeems-form-contact-name">Name', $html);
        $this->assertStringContainsString('type="email" id="zeems-form-contact-email" name="email"', $html);
        $this->assertStringContainsString('autocomplete="email"', $html);
        $this->assertStringContainsString('<legend>Reach me by</legend>', $html);
        $this->assertStringContainsString('name="channels[]" value="mail"', $html);
        $this->assertStringContainsString('<option value="support">Support</option>', $html);
        $this->assertStringContainsString('name="_zeems_website" tabindex="-1"', $html);
        $this->assertStringContainsString('name="_zeems_return" value="'.url('/contact-us').'"', $html);
        $this->assertStringContainsString('id="zeems-form-contact-sent" role="status" tabindex="-1" hidden>Thank you!', $html);
        $this->assertStringContainsString('.zeems-form-sent:target', $html);
        $this->assertStringContainsString("gtag('event', 'generate_lead'", $html);
        $this->assertStringContainsString('>Send it</button>', $html);
        $this->assertSame(1, substr_count($html, 'if (window.zeemsForms) return;'));
    }

    public function test_a_visitor_sends_a_form_and_it_is_stored_and_e_mailed(): void
    {
        Mail::fake();
        $form = $this->contactForm(['notify' => 'office@example.com']);

        $this->post('/zeems/forms/contact', $this->answers(), ['Origin' => 'http://localhost'])
            ->assertStatus(303)
            ->assertRedirect('http://localhost/contact-us#zeems-form-contact-sent')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost');

        $submission = FormSubmission::query()->sole();
        $this->assertSame('Ada Lovelace', $submission->value('name'));
        $this->assertSame(['mail'], $submission->value('channels'));
        $this->assertTrue($submission->value('consent'));
        $this->assertSame("Hello\nthere", $submission->value('message'));
        $this->assertSame('http://localhost/contact-us', $submission->page_url);
        $this->assertSame('en', $submission->locale);

        Mail::assertSent(SubmissionMail::class, function (SubmissionMail $mail) use ($form) {
            $mail->assertSeeInHtml('Ada Lovelace');
            $mail->assertSeeInHtml('Support');

            return $mail->hasTo('office@example.com') && $mail->hasReplyTo('ada@example.com') && $mail->form->is($form);
        });
    }

    public function test_the_script_gets_json_with_messages_for_each_field(): void
    {
        $this->contactForm(['success_message' => 'Thanks, Ada!']);

        $this->postJson('/zeems/forms/contact', $this->answers(['email' => 'nope', 'topic' => 'hacking', 'message' => '', 'consent' => '0']))
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.email', 'Please enter an e-mail address, like name@example.com.')
            ->assertJsonPath('errors.topic', 'Please choose one of the options.')
            ->assertJsonPath('errors.message', 'Please fill this in.')
            ->assertJsonPath('errors.consent', 'Please fill this in.')
            ->assertJsonMissingPath('errors.name');

        $this->assertSame(0, FormSubmission::query()->count());

        $this->postJson('/zeems/forms/contact', $this->answers())
            ->assertOk()
            ->assertExactJson(['ok' => true, 'message' => 'Thanks, Ada!']);
    }

    public function test_messages_follow_the_language_of_the_page(): void
    {
        Setting::put(['site.languages' => [
            ['code' => 'en', 'name' => 'English', 'region' => 'en-GB', 'prefix' => 'en', 'published' => true],
            ['code' => 'sv', 'name' => 'Svenska', 'region' => 'sv-SE', 'prefix' => 'sv', 'published' => true],
        ]]);
        $this->contactForm();

        $this->postJson('/zeems/forms/contact', $this->answers(['name' => '', FormReceiver::LOCALE => 'sv']))
            ->assertStatus(422)
            ->assertJsonPath('errors.name', 'Fyll i det här.');
    }

    public function test_without_javascript_errors_are_listed_with_a_way_back(): void
    {
        $this->contactForm();

        $this->post('/zeems/forms/contact', $this->answers(['email' => 'nope']))
            ->assertStatus(422)
            ->assertSee('Please check the form.')
            ->assertSee('E-mail:')
            ->assertSee('href="http://localhost/contact-us"', false);
    }

    public function test_spam_is_answered_like_a_real_submission_but_not_kept(): void
    {
        Mail::fake();
        $this->contactForm(['notify' => 'office@example.com']);

        // A bot filled in the hidden field.
        $this->postJson('/zeems/forms/contact', $this->answers([FormReceiver::HONEYPOT => 'http://spam.example']))
            ->assertOk()->assertJsonPath('ok', true);

        // A bot sent it a moment after the page loaded.
        $this->postJson('/zeems/forms/contact', $this->answers([FormReceiver::STARTED => (string) round(microtime(true) * 1000)]))
            ->assertOk()->assertJsonPath('ok', true);

        $this->assertSame(0, FormSubmission::query()->count());
        Mail::assertNothingSent();

        // A person, after a while.
        $this->postJson('/zeems/forms/contact', $this->answers([FormReceiver::STARTED => (string) round(microtime(true) * 1000 - 15_000)]))
            ->assertOk();
        $this->assertSame(1, FormSubmission::query()->count());
    }

    public function test_other_sites_cannot_post_and_visitors_are_rate_limited(): void
    {
        $this->contactForm();
        config(['zeems.forms.per_minute' => 3]);

        $this->postJson('/zeems/forms/contact', $this->answers(), ['Origin' => 'https://evil.example'])
            ->assertForbidden()
            ->assertHeaderMissing('Access-Control-Allow-Origin');

        $this->postJson('/zeems/forms/contact', $this->answers())->assertOk();
        $this->postJson('/zeems/forms/contact', $this->answers())->assertOk();
        $this->postJson('/zeems/forms/contact', $this->answers())->assertStatus(429);
    }

    public function test_static_sites_post_to_zeems_at_its_own_address_with_cors(): void
    {
        Setting::put([
            'site.mode' => 'static',
            'site.url' => 'https://cms.example.com',
            'static.url' => 'https://www.example.com',
        ]);
        $this->contactForm();
        $this->pageWithForm();

        app(StaticSiteBuilder::class)->build();
        $html = file_get_contents(config('zeems.static.path').'/contact-us/index.html');

        $this->assertStringContainsString('action="https://cms.example.com/zeems/forms/contact"', $html);
        $this->assertStringContainsString('name="_zeems_return" value="https://www.example.com/contact-us"', $html);
        $this->assertStringContainsString('window.zeemsForms', $html);

        // The browser asks first, then posts from the static site.
        $this->call('OPTIONS', '/zeems/forms/contact', [], [], [], ['HTTP_ORIGIN' => 'https://www.example.com', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://www.example.com');

        $this->post('/zeems/forms/contact', $this->answers([FormReceiver::RETURN => 'https://www.example.com/contact-us']), ['Origin' => 'https://www.example.com'])
            ->assertRedirect('https://www.example.com/contact-us#zeems-form-contact-sent');

        // The address forms go to can be set apart from the site's.
        Setting::put(['forms.endpoint' => 'https://forms.example.com/']);
        Setting::put(['forms.endpoint' => 'https://forms.example.com']);
        app(StaticSiteBuilder::class)->build(full: true);
        $this->assertStringContainsString('action="https://forms.example.com/zeems/forms/contact"', file_get_contents(config('zeems.static.path').'/contact-us/index.html'));
    }

    public function test_a_thank_you_page_and_an_external_service(): void
    {
        $this->contactForm(['redirect_url' => '/thanks']);

        $this->post('/zeems/forms/contact', $this->answers())->assertRedirect('http://localhost/thanks');
        $this->postJson('/zeems/forms/contact', $this->answers())->assertJsonPath('redirect', 'http://localhost/thanks');

        Form::query()->sole()->update(['settings' => ['action' => 'https://formspree.io/f/abc']]);
        $this->pageWithForm();
        $html = $this->get('/contact-us')->getContent();

        $this->assertStringContainsString('action="https://formspree.io/f/abc"', $html);
        $this->assertStringNotContainsString('data-zeems-form', $html);
        $this->assertStringNotContainsString('_zeems_website', $html);
    }

    public function test_answers_go_to_the_webhook_and_plugins_hear_about_them(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true])]);
        $this->contactForm(['webhook_url' => 'https://hooks.example.com/zeems', 'store' => false]);
        $heard = null;
        app(\App\Plugins\Hooks::class)->on('form.submitted', function (FormSubmission $submission) use (&$heard) {
            $heard = $submission->value('email');
        });

        $this->postJson('/zeems/forms/contact', $this->answers())->assertOk();

        $this->assertSame('ada@example.com', $heard);
        $this->assertSame(0, FormSubmission::query()->count(), 'Not kept when the form says so.');
        Http::assertSent(fn ($request) => $request->url() === 'https://hooks.example.com/zeems'
            && $request['event'] === 'form.submitted'
            && $request['form']['handle'] === 'contact'
            && $request['submission']['data']['name'] === 'Ada Lovelace'
            && $request['submission']['answers'][2]['value'] === 'Support');
    }

    public function test_the_admin_lists_shows_and_exports_answers(): void
    {
        $form = $this->contactForm();
        $this->postJson('/zeems/forms/contact', $this->answers())->assertOk();
        $this->postJson('/zeems/forms/contact', $this->answers(['name' => '=HYPERLINK("http://x")', 'email' => 'bob@example.com']))->assertOk();
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin')->assertSee('title="2 new"', false);
        $this->actingAs($admin)->get('/admin/forms')->assertOk()->assertSee('2 new');
        $this->actingAs($admin)->get("/admin/forms/{$form->id}/submissions")->assertOk()
            ->assertSee('Ada Lovelace · ada@example.com · Support');

        $first = FormSubmission::query()->orderBy('id')->first();
        $this->actingAs($admin)->get("/admin/forms/{$form->id}/submissions/{$first->id}")->assertOk()
            ->assertSee('mailto:ada@example.com', false)
            ->assertSee('Reach me by');
        $this->assertNotNull($first->refresh()->read_at);

        $csv = $this->actingAs($admin)->get("/admin/forms/{$form->id}/submissions/export")->assertOk()->streamedContent();
        $this->assertStringContainsString('Sent,Name,E-mail,Topic,"Reach me by",Message,"I agree",Page', $csv);
        $this->assertStringContainsString('"Ada Lovelace",ada@example.com,Support,Mail', $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://x\"\")\"", $csv);

        $this->actingAs($admin)->delete("/admin/forms/{$form->id}/submissions/{$first->id}")->assertRedirect();
        $this->assertSame(1, FormSubmission::query()->count());

        // Another form's answer is not reachable through this one.
        $other = Form::create(['name' => 'Other', 'handle' => 'other', 'fields' => [['key' => 'x', 'label' => 'X', 'type' => 'text']]]);
        $last = FormSubmission::query()->sole();
        $this->actingAs($admin)->get("/admin/forms/{$other->id}/submissions/{$last->id}")->assertNotFound();
    }

    public function test_old_answers_are_deleted_after_the_retention_period(): void
    {
        $form = $this->contactForm(['retention_days' => 30]);
        $keep = Form::create(['name' => 'Keep', 'handle' => 'keep', 'fields' => [['key' => 'x', 'label' => 'X', 'type' => 'text']]]);

        foreach ([$form, $keep] as $f) {
            $f->submissions()->create(['data' => ['x' => 'old']])->forceFill(['created_at' => now()->subDays(40)])->save();
            $f->submissions()->create(['data' => ['x' => 'new']]);
        }

        $this->assertSame(1, Form::pruneSubmissions());
        $this->assertSame(1, $form->submissions()->count());
        $this->assertSame(2, $keep->submissions()->count());
    }

    public function test_changing_a_form_rebuilds_the_static_site(): void
    {
        Setting::put(['site.mode' => 'static']);
        $form = $this->contactForm();
        Setting::put(['static.dirty' => false]);

        $form->update(['name' => 'Contact us']);

        $this->assertTrue((bool) Setting::get('static.dirty'));
    }

    public function test_ai_assistants_manage_forms_and_read_answers(): void
    {
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR]);
        ['plain' => $token] = AccessToken::issue($editor, 'Claude');
        $call = fn (string $tool, array $args = []) => $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]])
            ->assertOk()->json('result');

        $result = $call('save_form', [
            'name' => 'Newsletter',
            'fields' => [['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true]],
            'settings' => ['success_message' => 'Welcome aboard'],
        ]);
        $this->assertFalse($result['isError'], $result['content'][0]['text']);
        $this->assertSame('newsletter', json_decode($result['content'][0]['text'], true)['form']['handle']);

        $this->postJson('/zeems/forms/newsletter', ['email' => 'reader@example.com'])->assertOk()->assertJsonPath('message', 'Welcome aboard');

        $list = json_decode($call('list_forms')['content'][0]['text'], true);
        $this->assertSame(1, $list['forms'][0]['unread']);

        $answers = json_decode($call('list_form_submissions', ['handle' => 'newsletter'])['content'][0]['text'], true);
        $this->assertSame('reader@example.com', $answers['submissions'][0]['answers'][0]['value']);

        // Authors may not.
        $author = User::factory()->create(['role' => User::ROLE_AUTHOR]);
        ['plain' => $authorToken] = AccessToken::issue($author, 'Claude');
        $this->withHeaders(['Authorization' => 'Bearer '.$authorToken])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list_forms', 'arguments' => (object) []]])
            ->assertOk()->assertJsonPath('result.isError', true);
    }
}
