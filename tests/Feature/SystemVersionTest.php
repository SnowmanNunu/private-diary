<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AppVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_version_is_read_from_version_file(): void
    {
        $version = app(AppVersion::class)->current();

        $this->assertSame(trim((string) file_get_contents(base_path('VERSION'))), $version);
        $this->assertNotSame('', $version);
    }

    public function test_version_env_override_takes_priority(): void
    {
        putenv('APP_VERSION=v9.9.9-test');
        $_ENV['APP_VERSION'] = 'v9.9.9-test';
        $_SERVER['APP_VERSION'] = 'v9.9.9-test';

        try {
            $this->assertSame('v9.9.9-test', app(AppVersion::class)->current());
        } finally {
            putenv('APP_VERSION');
            unset($_ENV['APP_VERSION'], $_SERVER['APP_VERSION']);
        }
    }

    public function test_settings_page_shows_system_version(): void
    {
        $user = User::factory()->create();
        $version = app(AppVersion::class)->current();

        $this->actingAs($user)->get('/settings')
            ->assertOk()
            ->assertSee('系统信息')
            ->assertSee('系统版本')
            ->assertSee('version-badge', false)
            ->assertSee(e($version), false);
    }

    public function test_footer_shows_version_on_authenticated_pages(): void
    {
        $user = User::factory()->create();
        $version = app(AppVersion::class)->current();

        $this->actingAs($user)->get('/diary')
            ->assertOk()
            ->assertSee('footer-version', false)
            ->assertSee(e($version), false);
    }

    public function test_ui_refresh_assets_and_styles_are_present(): void
    {
        $layout = (string) file_get_contents(resource_path('views/layouts/app.blade.php'));
        $css = (string) file_get_contents(public_path('css/app.css'));

        foreach (['nav-icon', 'write-button', 'topbar-actions', 'footer-version'] as $needle) {
            $this->assertStringContainsString($needle, $layout);
        }
        foreach (['.write-button', '.system-info-card', '.version-badge', '.nav-icon'] as $needle) {
            $this->assertStringContainsString($needle, $css);
        }
    }
}
