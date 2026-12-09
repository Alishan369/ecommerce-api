<?php

namespace Tests\Feature;

use App\Support\AutoMigrate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AutoMigrateTest extends TestCase
{
    use RefreshDatabase;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->marker = AutoMigrate::markerPath(AutoMigrate::fingerprint());
        File::delete($this->marker);
    }

    protected function tearDown(): void
    {
        File::delete($this->marker);
        parent::tearDown();
    }

    public function test_first_request_after_a_deploy_runs_pending_migrations_once(): void
    {
        config(['app.auto_migrate' => true]);

        // A deploy shipped a migration the live database hasn't run yet.
        Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);
        $this->assertFalse(Schema::hasTable('product_media'));

        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('migrations.pending', 0);

        $this->assertTrue(Schema::hasTable('product_media'));
        $this->assertFileExists($this->marker);

        // Later requests don't migrate again.
        Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);
        $this->getJson('/api/v1/health')->assertOk();
        $this->assertFalse(Schema::hasTable('product_media'));
    }

    public function test_off_unless_enabled(): void
    {
        config(['app.auto_migrate' => false]);
        Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);

        $this->getJson('/api/v1/health')->assertOk()
            ->assertJsonPath('migrations.auto', false)
            ->assertJsonPath('migrations.pending', 1);

        $this->assertFalse(Schema::hasTable('product_media'));
        $this->assertFileDoesNotExist($this->marker);
    }
}
