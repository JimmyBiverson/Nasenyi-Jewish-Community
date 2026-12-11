<?php

namespace Tests\Feature;

use App\Jobs\SendVisitorNotifications;
use App\Models\ContentEntry;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const AGENT = 'Mozilla/5.0 (Linux; Android 12; Mobile) Chrome/120.0';

    public function test_collector_requires_same_origin_and_consent_and_deduplicates_events(): void
    {
        $event = ['event' => (string) Str::uuid(), 'path' => '/', 'consent' => true];
        $headers = ['Origin' => rtrim(url('/'), '/'), 'User-Agent' => self::AGENT];

        $this->postJson('/visitor-analytics', $event, ['Origin' => 'https://other.example'])->assertForbidden();
        $this->postJson('/visitor-analytics', [...$event, 'consent' => false], $headers)->assertNoContent();
        $this->postJson('/visitor-analytics', $event, [...$headers, 'Sec-GPC' => '1'])->assertNoContent();
        $this->postJson('/visitor-analytics', $event, [...$headers, 'User-Agent' => 'TestBot'])->assertNoContent();
        $this->postJson('/visitor-analytics', [...$event, 'path' => '/admin'], $headers)->assertNoContent();
        $this->assertDatabaseEmpty('visitor_page_views');

        $response = $this->postJson('/visitor-analytics', [...$event, 'referrer' => 'www.google.com'], $headers)->assertNoContent();
        $this->withCredentials()->withCookie('nasenyi_visitor', $response->getCookie('nasenyi_visitor')->getValue());
        $this->postJson('/visitor-analytics', $event, $headers)->assertNoContent();
        $this->postJson('/visitor-analytics', ['event' => (string) Str::uuid(), 'path' => '/updates', 'consent' => true], $headers)->assertNoContent();

        $this->assertDatabaseCount('visitor_sessions', 1);
        $this->assertDatabaseCount('visitor_notification_logs', 1);
        $this->assertDatabaseCount('visitor_page_views', 2);
        $this->assertDatabaseHas('visitor_sessions', ['views' => 2, 'device' => 'Mobile', 'country' => null, 'source' => 'Organic search']);
    }

    public function test_only_admins_can_inspect_visitor_sessions_and_export_reports(): void
    {
        $this->postJson('/visitor-analytics', ['event' => (string) Str::uuid(), 'path' => '/', 'consent' => true],
            ['Origin' => rtrim(url('/'), '/'), 'User-Agent' => self::AGENT])->assertNoContent();
        $id = DB::table('visitor_sessions')->value('id');

        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor)->get(route('admin.analytics'))->assertForbidden();
        $this->get(route('admin.analytics.session', $id))->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.analytics', ['period' => 'today']))->assertOk()->assertSee('Recent visitor sessions');
        $this->getJson(route('admin.analytics.session', $id))->assertOk()
            ->assertJsonPath('device', 'Mobile')->assertJsonPath('activity.0.path', '/')->assertJsonMissingPath('visitor_id');
        $csv = $this->get(route('admin.analytics.export', ['period' => 'today']))->assertOk();
        self::assertStringContainsString('Landing path', $csv->streamedContent());
        $this->post(route('admin.notifications.read'))->assertRedirect();
        $this->getJson(route('admin.notifications.pulse'))->assertJsonPath('unread', 0);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'admin.notifications.read', 'staff_id' => $admin->id]);
    }

    public function test_enabled_email_is_delivered_once_per_session_with_quiet_hours(): void
    {
        $this->travelTo(now('Africa/Kampala')->setTime(22, 30));
        SiteSetting::factory()->create(['key' => 'visitor_analytics', 'value' => json_encode([
            'email' => true, 'recipients' => ['analytics@example.test'], 'quiet_start' => '22:00', 'quiet_end' => '07:00',
        ])]);
        $this->postJson('/visitor-analytics', ['event' => (string) Str::uuid(), 'path' => '/', 'consent' => true],
            ['Origin' => rtrim(url('/'), '/'), 'User-Agent' => self::AGENT])->assertNoContent();

        $mailer = Mail::mailer('array');
        $job = new SendVisitorNotifications;
        $job->handle();
        self::assertCount(0, $mailer->getSymfonyTransport()->messages());
        $this->travel(9)->hours();
        $job->handle();
        $job->handle();
        self::assertCount(1, $mailer->getSymfonyTransport()->messages());
        $this->assertDatabaseHas('visitor_notification_logs', ['kind' => 'email', 'delivery' => 'sent']);
    }

    public function test_scheduled_posts_can_be_previewed_and_restored_without_losing_publication_date(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $post = ContentEntry::factory()->create(['type' => 'post', 'status' => 'published', 'slug' => 'phase-one-story',
            'title' => 'Original title', 'published_at' => now()->addWeek()]);
        $publishedAt = $post->published_at->format('Y-m-d H:i:s');
        $this->get('/phase-one-story/')->assertNotFound();
        $this->actingAs($editor)->get(route('admin.content.preview', $post))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->patch(route('admin.content.update', $post), [
            'type' => 'post', 'status' => 'published', 'title' => 'Changed title', 'slug' => $post->slug,
            'display_options' => ['published' => 'hide'],
        ])->assertSessionHasNoErrors();
        self::assertSame($publishedAt, $post->refresh()->published_at->format('Y-m-d H:i:s'));
        $revision = DB::table('post_revisions')->where('content_entry_id', $post->id)->value('id');
        $this->patch(route('admin.content.revision', [$post, $revision]))->assertRedirect();
        self::assertSame('Original title', $post->refresh()->title);
        $this->delete(route('admin.content.destroy', $post))->assertRedirect();
        $this->assertSoftDeleted($post);
        $this->patch(route('admin.content.restore', $post->id))->assertRedirect();
        self::assertSame($publishedAt, $post->refresh()->published_at->format('Y-m-d H:i:s'));
    }

    public function test_admin_can_save_sanitized_reusable_blocks_for_the_post_editor(): void
    {
        $data = ['name' => 'Community callout', 'action' => 'save', 'html' => '<p onclick="alert(1)">Plan a visit.</p><script>alert(2)</script>'];
        $editor = User::factory()->create(['role' => 'editor']);
        $this->actingAs($editor)->post(route('admin.blog-display.blocks'), $data)->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.blog-display.blocks'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('site_settings', [
            'key' => 'blog_reusable_blocks', 'value' => json_encode(['Community callout' => '<p>Plan a visit.</p>']),
        ]);
        $this->actingAs($editor)->get(route('admin.content.create', ['type' => 'post']))->assertOk()
            ->assertSee('Community callout');
        $this->actingAs($admin)->post(route('admin.blog-display.blocks'), ['name' => 'Community callout', 'action' => 'remove'])
            ->assertSessionHasNoErrors();
        $this->get(route('admin.content.create', ['type' => 'post']))->assertOk()->assertDontSee('Community callout');
    }

    public function test_global_blog_display_can_hide_a_date_without_modifying_the_post(): void
    {
        $post = ContentEntry::factory()->create(['type' => 'post', 'status' => 'published', 'slug' => 'dated-story', 'published_at' => now()->subDay()]);
        SiteSetting::factory()->create(['key' => 'blog_display', 'value' => json_encode(['global' => ['published' => false]])]);
        $this->get('/dated-story/')->assertOk()->assertDontSee($post->published_at->format('j F Y'));
        $post->update(['display_options' => ['published' => 'show']]);
        $this->get('/dated-story/')->assertOk()->assertSee($post->published_at->format('j F Y'));
    }
}
