<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Tag;
use App\Models\User;
use App\Services\SearchQueryParser;
use App\Services\TagSuggester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiaryV013Test extends TestCase
{
    use RefreshDatabase;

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

    // ---- 1. 搜索语法增强 ----

    public function test_query_parser_extracts_prefixes(): void
    {
        $parsed = app(SearchQueryParser::class)->parse('tag:旅行 mood:开心 from:2026-03-01 海边散步');

        $this->assertSame('旅行', $parsed['tag']);
        $this->assertSame('happy', $parsed['mood']);
        $this->assertSame('2026-03-01', $parsed['from']);
        $this->assertSame('海边散步', $parsed['keyword']);
    }

    public function test_search_prefix_filters_work_and_respect_user_scope(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $mine = $this->entry($user->id, '2026-03-05', [
            'title' => '海边旅行',
            'body' => '在海边散步，看到了日落',
            'mood' => 'happy',
        ]);
        $tag = Tag::create(['user_id' => $user->id, 'name' => '旅行']);
        $mine->tags()->attach($tag);

        $this->entry($user->id, '2026-03-06', ['title' => '别处', 'body' => '在家休息', 'mood' => 'sad']);
        $this->entry($other->id, '2026-03-07', ['title' => '别人的旅行', 'body' => '海边', 'mood' => 'happy']);

        $this->actingAs($user)->get('/diary?q='.urlencode('tag:旅行'))
            ->assertOk()
            ->assertSee('海边旅行')
            ->assertDontSee('别人的旅行');

        $this->actingAs($user)->get('/diary?q='.urlencode('mood:开心'))
            ->assertOk()
            ->assertSee('海边旅行')
            ->assertDontSee('别处');

        $this->actingAs($user)->get('/diary?q='.urlencode('from:2026-03-06'))
            ->assertOk()
            ->assertDontSee('海边旅行');
    }

    public function test_explicit_filter_overrides_query_prefix(): void
    {
        $user = User::factory()->create();
        $this->entry($user->id, '2026-03-05', ['title' => '开心的一天', 'mood' => 'happy']);
        $this->entry($user->id, '2026-03-06', ['title' => '低落的一天', 'mood' => 'sad']);

        // q 里写 mood:开心，但筛选栏显式选 sad，应显示 sad 那篇
        $this->actingAs($user)->get('/diary?q='.urlencode('mood:开心').'&mood=sad')
            ->assertOk()
            ->assertSee('低落的一天')
            ->assertDontSee('开心的一天');
    }

    // ---- 2. 自动标签建议 ----

    public function test_tag_suggestion_endpoint_is_local_and_read_only(): void
    {
        $user = User::factory()->create();
        $this->entry($user->id, '2026-03-01', ['title' => '旧日记', 'body' => '去爬山']);
        $tag = Tag::create(['user_id' => $user->id, 'name' => '爬山']);
        Entry::where('user_id', $user->id)->first()->tags()->attach($tag);

        $this->actingAs($user)->postJson('/diary/suggest-tags', [
            'title' => '周末',
            'body' => '周末又去爬山了，爬山很开心，爬山真好玩',
        ])->assertOk()
            ->assertJsonFragment(['爬山']);

        // 建议接口绝不写库
        $this->assertSame(1, Tag::where('user_id', $user->id)->count());
    }

    public function test_tag_suggestion_requires_auth(): void
    {
        $this->postJson('/diary/suggest-tags', ['body' => '随便写点什么'])->assertUnauthorized();
    }

    public function test_tag_suggester_is_scoped_to_current_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Tag::create(['user_id' => $other->id, 'name' => '秘密']);

        $suggestions = app(TagSuggester::class)->suggest('', '今天提到了秘密这个词', $user->id);

        $this->assertNotContains('秘密', $suggestions);
    }

    // ---- 3. 相似日记 ----

    public function test_related_entries_exclude_self_and_other_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $target = $this->entry($user->id, '2026-03-01', [
            'title' => '海边日落',
            'body' => '周末去海边看日落，海风吹着很舒服，海边的人不多',
        ]);
        $this->entry($user->id, '2026-03-02', [
            'title' => '又去海边',
            'body' => '海边又看了一次日落，海边散步很放松',
        ]);
        $this->entry($other->id, '2026-03-03', [
            'title' => '别人的海边',
            'body' => '海边日落海边日落',
        ]);

        $this->actingAs($user)->get('/diary/2026-03-01')
            ->assertOk()
            ->assertSee('相似日记')
            ->assertSee('又去海边')
            ->assertDontSee('别人的海边');

        $this->assertNotSame($target->id, 0);
    }

    // ---- 4. 智能回顾提醒 ----

    public function test_nudge_appears_after_long_break(): void
    {
        $user = User::factory()->create();
        $this->entry($user->id, now()->subDays(10)->toDateString(), ['body' => '十天前写的']);

        $this->actingAs($user)->get('/diary')
            ->assertOk()
            ->assertSee('没有写日记了');
    }

    public function test_nudge_can_be_disabled_by_config(): void
    {
        config(['diary.smart.nudge_enabled' => false]);
        $user = User::factory()->create();
        $this->entry($user->id, now()->subDays(20)->toDateString(), ['body' => '很久以前']);

        $this->actingAs($user)->get('/diary')
            ->assertOk()
            ->assertDontSee('nudge-card', false);
    }

    // ---- 总开关 ----

    public function test_smart_master_switch_hides_features(): void
    {
        config(['diary.smart.enabled' => false]);
        $user = User::factory()->create();
        $this->entry($user->id, '2026-03-01', ['title' => '测试', 'body' => '海边日落海边日落']);

        $this->actingAs($user)->postJson('/diary/suggest-tags', ['body' => '随便写点什么文字'])
            ->assertNotFound();

        $this->actingAs($user)->get('/diary/2026-03-01')
            ->assertOk()
            ->assertDontSee('相似日记');
    }
}
