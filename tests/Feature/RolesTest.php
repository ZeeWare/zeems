<?php

namespace Tests\Feature;

use App\Auth\Permission;
use App\Auth\Role;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        Setting::put(['site.name' => 'Roles Zee', 'site.locale' => 'en', 'static.auto_build' => false]);
    }

    private function pageData(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'A page',
            'slug' => 'a-page',
            'blocks' => json_encode([['id' => 'a', 'type' => 'text', 'data' => ['markdown' => 'Hello']]]),
            'status' => 'draft',
        ];
    }

    public function test_every_role_reaches_only_its_own_parts_of_the_admin(): void
    {
        $expected = [
            'admin' => ['/admin/pages' => 200, '/admin/media' => 200, '/admin/redirects' => 200, '/admin/publish' => 200, '/admin/analytics' => 200, '/admin/settings' => 200, '/admin/users' => 200],
            'editor' => ['/admin/pages' => 200, '/admin/media' => 200, '/admin/redirects' => 200, '/admin/publish' => 200, '/admin/analytics' => 200, '/admin/settings' => 403, '/admin/users' => 403],
            'author' => ['/admin/pages' => 200, '/admin/media' => 200, '/admin/redirects' => 403, '/admin/publish' => 403, '/admin/analytics' => 200, '/admin/settings' => 403, '/admin/users' => 403],
            'analyst' => ['/admin/pages' => 403, '/admin/media' => 403, '/admin/redirects' => 403, '/admin/publish' => 403, '/admin/analytics' => 200, '/admin/settings' => 403, '/admin/users' => 403],
        ];

        foreach ($expected as $role => $urls) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->get('/admin')->assertOk();
            $this->actingAs($user)->get('/admin/account')->assertOk();

            foreach ($urls as $url => $status) {
                $this->actingAs($user)->get($url)->assertStatus($status, "$role $url");
            }
        }
    }

    public function test_the_menu_only_shows_what_the_role_can_open(): void
    {
        $this->actingAs(User::factory()->analyst()->create())->get('/admin')
            ->assertSee('href="'.url('/admin/analytics').'"', false)
            ->assertDontSee('href="'.url('/admin/pages').'"', false)
            ->assertDontSee('href="'.url('/admin/settings').'"', false)
            ->assertSee('Analyst');

        $this->actingAs(User::factory()->create())->get('/admin')
            ->assertSee('href="'.url('/admin/users').'"', false);
    }

    public function test_unknown_roles_get_the_fewest_permissions(): void
    {
        $user = User::factory()->create(['role' => 'something-old']);

        $this->assertSame(Role::Analyst, $user->roleEnum());
        $this->assertFalse($user->can(Permission::PAGES_CREATE));
    }

    public function test_authors_cannot_publish_but_can_send_for_review(): void
    {
        $author = User::factory()->author()->create();

        $this->actingAs($author)->post('/admin/pages', $this->pageData(['status' => 'published']))
            ->assertSessionHasErrors('status');
        $this->assertSame(0, Page::count());

        $this->actingAs($author)->post('/admin/pages', $this->pageData(['status' => 'review', 'is_home' => '1', 'published_at' => '2020-01-01 10:00']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'The page was sent for review. An editor will publish it.');

        $page = Page::firstOrFail();
        $this->assertSame('review', $page->status);
        $this->assertFalse($page->is_home);
        $this->assertNull($page->published_at);
        $this->assertSame($author->id, $page->author_id);
        $this->assertFalse($page->isPublished());

        // The form offers no "Published" for authors.
        $this->actingAs($author)->get('/admin/pages/'.$page->id.'/edit')
            ->assertOk()
            ->assertDontSee('<option value="published"', false)
            ->assertDontSee('name="is_home"', false);
    }

    public function test_editors_see_the_review_queue_and_publish(): void
    {
        $author = User::factory()->author()->create(['name' => 'Ada Author']);
        $page = Page::factory()->create(['status' => 'review', 'slug' => 'waiting', 'author_id' => $author->id, 'published_at' => null]);
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->get('/admin')->assertSee('1 page is waiting for review.');
        $this->actingAs($editor)->get('/admin/pages?filter=review')->assertSee($page->title)->assertSee('Waiting for review');
        $this->actingAs($editor)->get('/admin/pages/'.$page->id.'/edit')->assertSee('Ada Author sent this page for review.');

        $this->actingAs($editor)->put('/admin/pages/'.$page->id, $this->pageData(['title' => $page->title, 'slug' => 'waiting', 'status' => 'published']))
            ->assertSessionHasNoErrors();

        $this->assertTrue($page->fresh()->isPublished());
        $this->get('/waiting')->assertOk();
    }

    public function test_authors_only_change_their_own_unpublished_pages(): void
    {
        $author = User::factory()->author()->create();
        $other = Page::factory()->draft()->create(['slug' => 'other']);
        $own = Page::factory()->draft()->create(['slug' => 'own', 'author_id' => $author->id]);
        $ownPublished = Page::factory()->create(['slug' => 'own-live', 'author_id' => $author->id]);

        $this->actingAs($author)->get("/admin/pages/{$other->id}/edit")->assertForbidden();
        $this->actingAs($author)->put("/admin/pages/{$other->id}", $this->pageData(['slug' => 'other']))->assertForbidden();
        $this->actingAs($author)->delete("/admin/pages/{$other->id}")->assertForbidden();

        $this->actingAs($author)->get("/admin/pages/{$ownPublished->id}/edit")->assertForbidden();
        $this->actingAs($author)->delete("/admin/pages/{$ownPublished->id}")->assertForbidden();

        $this->actingAs($author)->get("/admin/pages/{$own->id}/edit")->assertOk();
        $this->actingAs($author)->delete("/admin/pages/{$own->id}")->assertRedirect('/admin/pages');
        $this->assertModelMissing($own);

        // The list shows everything, with links only where the author may edit.
        $this->actingAs($author)->get('/admin/pages')
            ->assertSee($other->title)
            ->assertDontSee('/admin/pages/'.$other->id.'/edit', false);
    }

    public function test_the_edit_link_on_the_site_follows_the_permission(): void
    {
        $page = Page::factory()->create(['slug' => 'live', 'is_home' => false]);

        $this->actingAs(User::factory()->editor()->create())->get('/live')->assertSee('/admin/pages/'.$page->id.'/edit', false);
        $this->actingAs(User::factory()->author()->create())->get('/live')->assertDontSee('/admin/pages/'.$page->id.'/edit', false);
    }

    public function test_authors_manage_only_their_own_media(): void
    {
        $author = User::factory()->author()->create();
        $theirs = Media::query()->create(['path' => '2026/12/theirs.pdf', 'original_name' => 'theirs.pdf', 'mime_type' => 'application/pdf', 'size' => 10]);
        $own = Media::query()->create(['path' => '2026/12/own.pdf', 'original_name' => 'own.pdf', 'mime_type' => 'application/pdf', 'size' => 10, 'uploaded_by' => $author->id]);

        $this->actingAs($author)->get("/admin/media/{$theirs->id}/edit")->assertForbidden();
        $this->actingAs($author)->put("/admin/media/{$theirs->id}", ['alt' => 'x'])->assertForbidden();
        $this->actingAs($author)->delete("/admin/media/{$theirs->id}")->assertForbidden();
        $this->actingAs($author)->get("/admin/media/{$own->id}/edit")->assertOk();

        $json = $this->actingAs($author)->getJson('/admin/media')->json();
        $this->assertNull(collect($json)->firstWhere('id', $theirs->id)['edit']);
        $this->assertNotNull(collect($json)->firstWhere('id', $own->id)['edit']);
    }

    public function test_editors_publish_but_do_not_choose_the_deploy_target(): void
    {
        Setting::put(['site.mode' => 'static']);
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->get('/admin/publish')->assertOk()
            ->assertSee('An administrator chooses where the site is sent.')
            ->assertDontSee('name="type"', false);
        $this->actingAs($editor)->put('/admin/publish/target', ['type' => 'netlify'])->assertForbidden();
    }

    public function test_admins_add_users_with_a_generated_password(): void
    {
        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->post('/admin/users', [
            'name' => 'Nils Editor', 'email' => 'Nils@Example.com', 'role' => 'editor', 'password' => '',
        ])->assertRedirect('/admin/users')->assertSessionHasNoErrors();

        $user = User::where('email', 'nils@example.com')->firstOrFail();
        $this->assertSame(Role::Editor, $user->roleEnum());

        $password = session('generated')['password'];
        $this->assertMatchesRegularExpression('/^[a-z2-9]{4}(-[a-z2-9]{4}){3}$/', $password);
        $this->assertTrue(Hash::check($password, $user->password));

        $this->actingAs($admin)->get('/admin/users')->assertSee('Nils Editor')->assertSee('Editor');

        // Shown once only.
        $this->actingAs($admin)->get('/admin/users')->assertDontSee($password);
    }

    public function test_user_validation(): void
    {
        $admin = User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($admin)->post('/admin/users', ['name' => '', 'email' => 'taken@example.com', 'role' => 'owner', 'password' => 'short'])
            ->assertSessionHasErrors(['name', 'email', 'role', 'password']);
    }

    public function test_there_is_always_an_administrator(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->put("/admin/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'editor'])
            ->assertSessionHasErrors('role');
        $this->assertTrue($admin->fresh()->isAdmin());

        $this->actingAs($admin)->delete("/admin/users/{$admin->id}")->assertSessionHasErrors('user');
        $this->assertModelExists($admin);

        // With a second admin, the first can step down.
        User::factory()->create();
        $this->actingAs($admin)->put("/admin/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'editor'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($admin->fresh()->isAdmin());
    }

    public function test_removing_a_user_keeps_their_pages(): void
    {
        $admin = User::factory()->create();
        $author = User::factory()->author()->create();
        $page = Page::factory()->create(['author_id' => $author->id]);

        $this->actingAs($admin)->get("/admin/users/{$author->id}/edit")->assertSee('1 page stays but will have no author.');
        $this->actingAs($admin)->delete("/admin/users/{$author->id}")->assertRedirect('/admin/users');

        $this->assertModelMissing($author);
        $this->assertNull($page->fresh()->author_id);
    }

    public function test_a_role_change_takes_effect_at_once(): void
    {
        $user = User::factory()->editor()->create();
        $this->actingAs($user)->get('/admin/redirects')->assertOk();

        $user->update(['role' => 'author']);
        $this->actingAs($user->fresh())->get('/admin/redirects')->assertForbidden();
    }

    public function test_everyone_changes_their_own_password(): void
    {
        $user = User::factory()->analyst()->create(['password' => 'old-password-123']);

        $this->actingAs($user)->put('/admin/account', ['name' => 'New Name', 'email' => $user->email, 'current_password' => 'wrong', 'password' => 'new-password-456', 'password_confirmation' => 'new-password-456'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/admin/account', ['name' => 'New Name', 'email' => $user->email, 'current_password' => 'old-password-123', 'password' => 'new-password-456', 'password_confirmation' => 'new-password-456'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'The password was changed. Other sign-ins were signed out.');

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertTrue(Hash::check('new-password-456', $user->password));
        $this->assertSame(Role::Analyst, $user->roleEnum(), 'The role cannot be changed here');

        // Still signed in after changing the password.
        $this->get('/admin')->assertOk();
    }

    public function test_the_account_page_ignores_a_role_in_the_request(): void
    {
        $user = User::factory()->author()->create();

        $this->actingAs($user)->put('/admin/account', ['name' => $user->name, 'email' => $user->email, 'role' => 'admin']);
        $this->assertSame(Role::Author, $user->fresh()->roleEnum());
    }

    public function test_signing_in_records_the_time(): void
    {
        $user = User::factory()->editor()->create(['password' => 'secret-pass-1']);

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect('/admin');
        $this->assertNotNull($user->fresh()->last_login_at);
    }
}
