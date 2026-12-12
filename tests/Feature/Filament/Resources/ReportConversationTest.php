<?php

namespace Tests\Feature\Filament\Resources;

use App\Enums\ReportReason;
use App\Filament\Resources\Reports\Pages\ViewReport;
use App\Models\Admin;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use App\Models\UserMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ReportConversationTest extends TestCase
{
    use RefreshDatabase;

    private User $reporter;

    private User $reported;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->reporter = User::factory()->create(['first_name' => 'Karma', 'middle_name' => null, 'last_name' => 'Dorji']);
        $this->reported = User::factory()->create(['first_name' => 'Tashi', 'middle_name' => null, 'last_name' => 'Wangmo']);
    }

    private function viewReport(Report $report): mixed
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        return Livewire::test(ViewReport::class, ['record' => $report->getRouteKey()]);
    }

    public function test_the_report_page_shows_the_conversation_between_the_two_members(): void
    {
        $match = UserMatch::between($this->reporter, $this->reported);
        Message::factory()->for($match, 'match')->create(['sender_id' => $this->reported->id, 'body' => 'First <script>alert(1)</script>']);
        $image = Message::factory()->image()->for($match, 'match')->create(['sender_id' => $this->reporter->id]);
        $voice = Message::factory()->voice()->for($match, 'match')->create(['sender_id' => $this->reported->id, 'duration' => 12]);
        Message::factory()->for($match, 'match')->create(['sender_id' => $this->reporter->id, 'body' => 'Last word']);
        $report = Report::factory()->create(['reporter_id' => $this->reporter->id, 'reported_id' => $this->reported->id]);

        $this->viewReport($report)
            ->assertOk()
            ->assertSeeInOrder(['Conversation', 'Tashi', 'First', 'Karma', 'Tashi', 'Voice note (0:12)', 'Karma', 'Last word'])
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee(route('filament.admin.messages.media', $image), false)
            ->assertSee(route('filament.admin.messages.media', $voice), false)
            ->assertDontSee($image->mediaUrl(), false);
    }

    public function test_the_section_says_so_when_there_is_no_conversation(): void
    {
        $report = Report::factory()->create(['reporter_id' => $this->reporter->id, 'reported_id' => $this->reported->id]);

        $this->viewReport($report)->assertOk()->assertSee('These members have no messages.');

        $report->reported->delete();

        $this->viewReport($report->refresh())->assertOk()->assertSee('These members have no messages.');
    }

    public function test_messages_with_other_members_are_not_shown(): void
    {
        $third = User::factory()->create();
        Message::factory()->for(UserMatch::between($this->reporter, $third), 'match')->create(['sender_id' => $this->reporter->id, 'body' => 'Reporter elsewhere']);
        Message::factory()->for(UserMatch::between($this->reported, $third), 'match')->create(['sender_id' => $this->reported->id, 'body' => 'Reported elsewhere']);
        Message::factory()->for(UserMatch::between($this->reporter, $this->reported), 'match')->create(['sender_id' => $this->reported->id, 'body' => 'Between them']);
        $report = Report::factory()->create(['reporter_id' => $this->reporter->id, 'reported_id' => $this->reported->id]);

        $this->viewReport($report)
            ->assertSee('Between them')
            ->assertDontSee('Reporter elsewhere')
            ->assertDontSee('Reported elsewhere');
    }

    public function test_the_conversation_shows_after_report_and_block(): void
    {
        $match = UserMatch::between($this->reporter, $this->reported);
        Message::factory()->for($match, 'match')->create(['sender_id' => $this->reported->id, 'body' => 'Unwanted message']);

        $report = $this->reporter->report($this->reported->id, ReportReason::Harassment, null, alsoBlock: true);

        $this->assertSame(0, UserMatch::visibleTo($this->reporter)->count());
        $this->assertSame(['Unwanted message'], $report->conversation()->pluck('body')->all());
        $this->viewReport($report)->assertSee('Unwanted message');
    }

    public function test_the_conversation_is_the_latest_messages_oldest_first(): void
    {
        $match = UserMatch::between($this->reporter, $this->reported);
        $messages = Message::factory()->count(102)->for($match, 'match')->create(['sender_id' => $this->reported->id]);
        $report = Report::factory()->create(['reporter_id' => $this->reporter->id, 'reported_id' => $this->reported->id]);

        $this->assertSame($messages->skip(2)->pluck('id')->all(), $report->conversation()->pluck('id')->all());
    }

    public function test_staff_can_fetch_message_media_and_members_cannot_use_the_staff_route(): void
    {
        $match = UserMatch::between($this->reporter, $this->reported);
        $image = Message::factory()->image()->for($match, 'match')->create(['sender_id' => $this->reported->id]);
        $text = Message::factory()->for($match, 'match')->create(['sender_id' => $this->reported->id]);
        Message::mediaDisk()->put($image->media_path, 'jpeg-bytes');
        $url = route('filament.admin.messages.media', $image);

        $this->get($url)->assertRedirect('/admin/login');

        $this->withToken($this->tokenFor($this->reporter))->get($url)->assertRedirect('/admin/login');
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        $this->actingAs(Admin::factory()->create(), 'admin');

        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame('jpeg-bytes', $response->streamedContent());

        $this->get(route('filament.admin.messages.media', $text))->assertNotFound();
    }
}
