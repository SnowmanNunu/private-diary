<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiaryV011Test extends TestCase
{
    use RefreshDatabase;

    public function test_editor_exposes_templates_and_writing_controls(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/diary/create?date=2026-11-29')
            ->assertOk()
            ->assertSee('id="template-select"', false)
            ->assertSee('id="template-apply"', false)
            ->assertSee('id="draft-banner"', false)
            ->assertSee('id="word-count"', false)
            ->assertSee('data-state="idle"', false)
            ->assertSee('日常记录')
            ->assertSee('感恩日记');
    }

    public function test_template_config_is_well_formed(): void
    {
        $templates = config('diary.templates');

        $this->assertIsArray($templates);
        $this->assertNotEmpty($templates);

        $moods = array_keys(config('diary.moods'));
        $weathers = array_keys(config('diary.weather'));

        foreach ($templates as $key => $template) {
            $this->assertIsString($key);
            $this->assertIsArray($template);
            $this->assertArrayHasKey('label', $template);
            $this->assertArrayHasKey('body', $template);
            $this->assertIsString($template['body']);
            $this->assertNotSame('', trim($template['body']));
            if (isset($template['mood'])) {
                $this->assertContains($template['mood'], $moods);
            }
            if (isset($template['weather'])) {
                $this->assertContains($template['weather'], $weathers);
            }
        }
    }

    public function test_writing_version_bumps_static_asset_versions(): void
    {
        $layout = (string) file_get_contents(resource_path('views/layouts/app.blade.php'));
        $offline = (string) file_get_contents(resource_path('views/offline.blade.php'));
        $sw = (string) file_get_contents(public_path('sw.js'));
        $css = (string) file_get_contents(public_path('css/app.css'));

        $this->assertStringContainsString('?v=10', $layout);
        $this->assertStringContainsString('?v=10', $offline);
        $this->assertStringContainsString('private-diary-shell-v7', $sw);
        $this->assertStringContainsString('.template-bar', $css);
        $this->assertStringContainsString('.draft-banner', $css);
    }

    public function test_editor_keeps_autosave_conflict_and_local_draft_semantics(): void
    {
        $source = (string) file_get_contents(resource_path('views/diary/edit.blade.php'));

        foreach ([
            'applyTemplate',
            'syncScroll',
            'setPreview',
            'setSaveState',
            'drafts.put(entryDate, collect())',
            'drafts.remove(entryDate)',
            "e.status === 409 && e.body && e.body.conflict",
        ] as $needle) {
            $this->assertStringContainsString($needle, $source);
        }
    }

    public function test_template_body_can_be_autosaved_as_a_draft(): void
    {
        $user = User::factory()->create();
        $body = config('diary.templates.review.body');

        $this->actingAs($user)->postJson('/diary/2026-11-29', [
            'title' => '',
            'body' => $body,
            'tags' => '',
            'mood' => '',
            'weather' => '',
            'autosave' => true,
            'revision' => 0,
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status', 'draft');

        $this->assertDatabaseHas('entries', [
            'user_id' => $user->id,
            'entry_date' => '2026-11-29',
            'body' => trim($body),
            'status' => 'draft',
        ]);
    }
}
