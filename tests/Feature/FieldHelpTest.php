<?php

namespace Tests\Feature;

use App\Livewire\RelatedNames;
use App\Models\FieldHelp;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FieldHelpRegistry;
use App\Services\FieldHelpResolver;
use App\Services\PageLockService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PDO;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

class FieldHelpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite is required.');
        }
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.tenant' => config('database.connections.sqlite'),
            'tenancy.database.central_connection' => 'sqlite',
        ]);
        DB::purge('sqlite');
        DB::purge('tenant');
        foreach ([
            '2026_12_11_000001_create_field_help_table.php',
            '2026_02_18_000000_create_page_locks_tables.php',
            '2026_02_18_020000_add_locked_by_tenant_id_to_page_locks.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
        $this->tenant(11, 'Example Team');
        $this->actor('admin');
    }

    protected function tearDown(): void
    {
        if ($this->app) {
            // These tests set context directly, without running tenancy bootstrappers
            tenancy()->initialized = false;
            tenancy()->tenant = null;
        }
        parent::tearDown();
    }

    public function test_all_families_are_readable_but_not_editable_by_a_guest_role(): void
    {
        $this->actor('guest');
        foreach (array_keys(config('field_help')) as $family) {
            $this->get(route('field-help.show', $family))->assertOk()
                ->assertSee('readonly', false)->assertDontSee('data-page-lock=', false);
            $this->put(route('field-help.update', $family), $this->payload($family))->assertForbidden();
        }
        $this->postJson(route('page-locks.acquire'), $this->lockKey())->assertForbidden();
        $this->assertSame(0, FieldHelp::count());
    }

    public function test_anonymous_users_cannot_read_or_write_guidance(): void
    {
        Auth::forgetGuards();
        $this->get(route('field-help.show', 'places'))->assertRedirect();
        $this->putJson(route('field-help.update', 'places'), $this->payload())->assertUnauthorized();
    }

    public function test_both_languages_are_required_together_and_unknown_fields_are_rejected(): void
    {
        $this->acquire();
        $payload = $this->payload();
        $payload['contents']['place__name'] = ['cs' => 'Český popis', 'en' => " \n "];
        $this->putJson(route('field-help.update', 'places'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('contents.place__name');
        $payload = $this->payload();
        $payload['contents']['global_identity__name'] = ['cs' => 'X', 'en' => 'Y'];
        $this->putJson(route('field-help.update', 'places'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('contents');
        $this->assertSame(0, FieldHelp::count());
    }

    public function test_save_requires_lock_ownership_even_for_admins(): void
    {
        $payload = $this->payload();
        $payload['contents']['place__name'] = ['cs' => 'Popis', 'en' => 'Description'];
        $this->from(route('field-help.show', 'places'))->put(route('field-help.update', 'places'), $payload)
            ->assertSessionHasErrors('lock');
        $this->assertSame(0, FieldHelp::count());
    }

    public function test_saved_guidance_is_global_and_attribution_changes_only_for_modified_fields(): void
    {
        $this->acquire();
        $payload = $this->payload();
        $payload['contents']['place__name'] = ['cs' => "  První řádek\r\nDruhý řádek  ", 'en' => 'Two lines'];
        $this->put(route('field-help.update', 'places'), $payload)->assertSessionHasNoErrors();
        $entry = FieldHelp::firstOrFail();
        $this->assertSame("První řádek\nDruhý řádek", $entry->content_cs);
        $this->assertSame('Example Team', $entry->updated_by_tenant_name);
        $this->assertSame('11', $entry->updated_by_tenant_id);
        $updated = $entry->updated_at->toISOString();

        $this->tenant(22, 'Another Example Team');
        $this->actor('developer');
        $this->app->forgetScopedInstances();
        app()->setLocale('cs');
        $this->assertSame("První řádek\nDruhý řádek", app(FieldHelpResolver::class)->text('place.name'));
        $this->get(route('field-help.show', 'places'))->assertOk()->assertSee('Example Team');
        $this->postJson(route('page-locks.acquire'), $this->lockKey())->assertOk()->assertJsonPath('acquired', false);
        $this->from(route('field-help.show', 'places'))->put(route('field-help.update', 'places'), $payload)
            ->assertSessionHasErrors('lock');
        $this->assertSame('11', $entry->fresh()->updated_by_tenant_id);

        $this->travel(2)->minutes();
        $this->acquire();
        $this->put(route('field-help.update', 'places'), $payload)->assertSessionHasNoErrors();
        $this->assertSame($updated, $entry->fresh()->updated_at->toISOString());
        $payload['contents']['place__name'] = ['cs' => 'Nový popis', 'en' => 'New description'];
        $this->put(route('field-help.update', 'places'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('22', $entry->fresh()->updated_by_tenant_id);
        $this->assertSame('Another Example Team', $entry->fresh()->updated_by_tenant_name);
    }

    public function test_clearing_both_languages_hides_help_and_keeps_latest_editor(): void
    {
        $this->acquire();
        $payload = $this->payload();
        $payload['contents']['place__name'] = ['cs' => '0', 'en' => '0'];
        $this->put(route('field-help.update', 'places'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('0', FieldHelp::firstOrFail()->content_cs);
        $payload['contents']['place__name'] = ['cs' => "  \n ", 'en' => null];
        $this->put(route('field-help.update', 'places'), $payload)->assertSessionHasNoErrors();
        $entry = FieldHelp::firstOrFail();
        $this->assertNull($entry->content_cs);
        $this->assertNull($entry->content_en);
        $this->assertNotNull($entry->updated_by_user_id);
        $this->assertSame('', trim(Blade::render('<x-field-help field="place.name" />')));
    }

    public function test_tooltips_escape_html_preserve_lines_and_follow_ui_language(): void
    {
        FieldHelp::create([
            'field_key' => 'place.name', 'content_cs' => "<script>alert(1)</script>\nPříklad",
            'content_en' => 'English explanation', 'updated_by_user_id' => 7,
            'updated_by_user_name' => 'Example Editor', 'updated_by_tenant_id' => '11',
            'updated_by_tenant_name' => 'Example Team',
        ]);
        app()->setLocale('cs');
        $html = Blade::render('<x-label help="place.name" for="name" value="Name" />');
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString("\nPříklad", $html);
        $this->assertStringContainsString('role="tooltip"', $html);
        $this->assertStringContainsString('data-field-help-target="name"', $html);
        app()->setLocale('en');
        $this->assertSame('English explanation', app(FieldHelpResolver::class)->text('place.name'));
        $this->assertNull(app(FieldHelpResolver::class)->text('place.note'));
    }

    public function test_existing_checkbox_labels_work_without_configured_help(): void
    {
        $html = Blade::render('<x-checkbox name="remember_me" label="Remember me" />');
        $this->assertStringContainsString('Remember me', $html);
        $this->assertStringContainsString('name="remember_me"', $html);
        $this->assertStringNotContainsString('data-field-help-trigger', $html);
    }

    public function test_shared_livewire_fields_use_the_explicit_global_prefix(): void
    {
        FieldHelp::create([
            'field_key' => 'global_identity.related_names.surname',
            'content_cs' => 'Globální příjmení', 'content_en' => 'Global surname guidance',
            'updated_by_user_id' => 7, 'updated_by_user_name' => 'Example Editor',
            'updated_by_tenant_id' => '11', 'updated_by_tenant_name' => 'Example Team',
        ]);
        app()->setLocale('en');
        $rows = [['surname' => 'Example', 'forename' => '', 'general_name_modifier' => '']];
        Livewire::test(RelatedNames::class, [
            'helpPrefix' => 'global_identity', 'related_names' => $rows,
        ])->assertSee('Global surname guidance');
        Livewire::test(RelatedNames::class, [
            'helpPrefix' => 'identity', 'related_names' => $rows,
        ])->assertDontSee('Global surname guidance');
    }

    public function test_registry_includes_nested_fields_and_does_not_change_entity_tables(): void
    {
        $registry = app(FieldHelpRegistry::class);
        $this->assertArrayHasKey('letter__copies__repository', $registry->fields('letters'));
        $this->assertArrayHasKey('letter__recipients__salutation', $registry->fields('letters'));
        $this->assertArrayHasKey('global_identity__related_names__surname', $registry->fields('identities'));
        $this->assertFalse(Schema::hasTable('letters'));
    }

    private function actor(string $role): void
    {
        $user = new User(['name' => 'Example Editor', 'email' => 'editor@example.test', 'role' => $role]);
        $user->id = 7; // Same local ID across tenants must not imply shared lock ownership
        $this->actingAs($user);
    }

    private function tenant(int $id, string $name): void
    {
        $tenant = new Tenant(['name' => $name, 'table_prefix' => 'example-'.$id]);
        $tenant->id = $id;
        tenancy()->tenant = $tenant;
        tenancy()->initialized = true;
    }

    private function payload(string $family = 'places'): array
    {
        return ['contents' => array_fill_keys(array_keys(app(FieldHelpRegistry::class)->fields($family)), ['cs' => '', 'en' => ''])];
    }

    private function lockKey(): array
    {
        return ['scope' => 'global', 'resource_type' => 'field_help_edit', 'resource_id' => 'places'];
    }

    private function acquire(): void
    {
        $this->assertTrue(app(PageLockService::class)->acquire($this->lockKey(), Auth::user())['acquired']);
    }
}
