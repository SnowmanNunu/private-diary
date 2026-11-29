<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\User;
use App\Services\DiaryStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiaryV010Test extends TestCase
{
    use RefreshDatabase;

    /**
     * 直接建日记（项目没有 EntryFactory），缺省字段给合理默认值。
     */
    private function entry(int $userId, string $date, array $overrides = []): Entry
    {
        return Entry::create(array_merge([
            'user_id' => $userId,
            'entry_date' => $date,
            'title' => '无标题',
            'body' => '正文内容',
            'status' => 'published',
        ], $overrides));
    }

    public function test_report_and_timeline_require_login(): void
    {
        $this->get('/report')->assertRedirect(route('login'));
        $this->get('/timeline')->assertRedirect(route('login'));
        $this->get('/timeline/random')->assertRedirect(route('login'));
    }

    public function test_report_summarizes_year_scoped_to_current_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->entry($user->id, '2026-03-01', [
            'title' => '我的三月',
            'body' => '写了很长的一段日记内容',
            'mood' => 'happy',
            'weather' => 'sunny',
        ]);
        $this->entry($other->id, '2026-03-02', [
            'title' => '别人的日记',
            'body' => '不该出现在我的回顾里',
            'mood' => 'sad',
        ]);
        $this->entry($user->id, '2025-05-01', [
            'title' => '去年的一篇',
            'body' => '旧文字',
        ]);

        $this->actingAs($user)->get('/report?year=2026')
            ->assertOk()
            ->assertSee('2026 年，你一共留下了这些日子', false)
            ->assertSee('开心')
            ->assertSee('晴');

        // 聚合数字应该只包含当前用户的数据：1 篇、7 个字、开心/晴各 1 天。
        $this->actingAs($user);
        $report = app(DiaryStats::class)->forReport(2026);
        $this->assertSame(1, $report['total']);
        $this->assertSame(1, $report['moods']['happy']);
        $this->assertSame(0, $report['moods']['sad']);
        $this->assertSame(1, $report['weathers']['sunny']);

        $this->actingAs($user)->get('/report?year=2025')
            ->assertOk()
            ->assertSee('2025 年，你一共留下了这些日子', false)
            ->assertDontSee('2026 年，你一共留下了这些日子', false);
    }

    public function test_report_accepts_valid_year_but_rejects_invalid_year(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/report?year=1900')->assertOk();
        $this->actingAs($user)->get('/report?year=2100')->assertOk();
        $this->actingAs($user)->get('/report?year=20xx')->assertNotFound();
        $this->actingAs($user)->get('/report?year=1899')->assertNotFound();
        $this->actingAs($user)->get('/report?year=2101')->assertNotFound();
    }

    public function test_timeline_groups_entries_by_month_and_hides_other_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->entry($user->id, '2026-11-10', [
            'title' => '十一月的日记',
            'body' => '这是正文摘要内容',
        ]);
        $this->entry($user->id, '2026-12-05', [
            'title' => '十二月的日记',
            'body' => '另一段正文',
        ]);
        $this->entry($other->id, '2026-11-20', [
            'title' => '别人的时间轴',
            'body' => '私密内容',
        ]);

        $this->actingAs($user)->get('/timeline')
            ->assertOk()
            ->assertSee('2026 年 12 月')
            ->assertSee('2026 年 11 月')
            ->assertSee('十一月的日记')
            ->assertSee('十二月的日记')
            ->assertDontSee('别人的时间轴')
            ->assertDontSee('私密内容');
    }

    public function test_timeline_year_filter_and_invalid_year(): void
    {
        $user = User::factory()->create();

        $this->entry($user->id, '2026-11-10', ['title' => '二零二六']);
        $this->entry($user->id, '2025-11-10', ['title' => '二零二五']);

        $this->actingAs($user)->get('/timeline?year=2025')
            ->assertOk()
            ->assertSee('二零二五')
            ->assertDontSee('二零二六');

        $this->actingAs($user)->get('/timeline?year=2026-11')->assertNotFound();
        $this->actingAs($user)->get('/timeline?year=1899')->assertNotFound();
    }

    public function test_random_returns_to_a_day_and_handles_empty_journal(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/timeline/random')
            ->assertRedirect(route('diary.timeline'))
            ->assertSessionHas('status');

        $entry = $this->entry($user->id, '2026-11-10', ['title' => '随机命中']);

        $this->actingAs($user)->get('/timeline/random')
            ->assertRedirect(route('diary.show', $entry->entry_date->toDateString()));
    }
}
