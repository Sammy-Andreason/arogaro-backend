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

    /**
     * A report filed by the reporter against the reported member.
     */
    private function fileReport(): Report
    {
        return Report::factory()->create(['reporter_id' => $this->reporter->id, 'reported_id' => $this->reported->id]);
    }

    public function test_the_report_page_shows_the_conversation_between_the_two_members(): void
    {
        $match = UserMatch::between($this->reporter, $this->reported);
        Message::factory()->between($match, $this->reported)->create(['body' => 'First <script>alert(1)</script>']);
        $image = Message::factory()->between($match, $this->reporter)->image()->create();
        $voice = Message::factory()->between($match, $this->reported)->voice()->create(['duration' => 12]);
        Message::factory()->between($match, $this->reporter)->create(['body' => 'Last word']);

        $this->viewReport($this->fileReport())
            ->assertOk()
            ->assertSeeInOrder(['Conversation', 'Tashi', 'First', 'Karma', 'Tashi', 'Voice note (0:12)', 'Karma', 'Last word'])
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee(route('filament.admin.messages.media', $image), false)
            ->assertSee(route('filament.admin.messages.media', $voice), false)
            ->assertDontSee($image->mediaUrl(), false);
    }

    public function test_a_voice_note_without_a_duration_still_renders(): void
    {
        Message::factory()->between(UserMatch::between($this->reporter, $this->reported), $this->reported)->voice()->create(['duration' => null]);

        $this->viewReport($this->fileReport())->assertOk()->assertSee('Voice note (0:00)');
    }

    public function test_the_section_says_so_when_there_is_no_conversation(): void
    {
        $report = $this->fileReport();

        $this->viewReport($report)->assertOk()->assertSee('These members have no messages.');

        $report->reported->delete();

        $this->viewReport($report->refresh())->assertOk()->assertSee('These members have no messages.');
    }

    public function test_messages_with_other_members_are_not_shown(): void
    {
        $third = User::factory()->create();
        Message::factory()->between(UserMatch::between($this->reporter, $third), $this->reporter)->create(['body' => 'Reporter elsewhere']);
        Message::factory()->between(UserMatch::between($this->reported, $third), $this->reported)->create(['body' => 'Reported elsewhere']);
        Message::factory()->between(UserMatch::between($this->reporter, $this->reported), $this->reported)->create(['body' => 'Between them']);

        $this->viewReport($this->fileReport())
            ->assertSee('Between them')
            ->assertDontSee('Reporter elsewhere')
            ->assertDontSee('Reported elsewhere');
    }

    public function test_the_conversation_shows_after_report_and_block(): void
    {
        Message::factory()->between(UserMatch::between($this->reporter, $this->reported), $this->reported)->create(['body' => 'Unwanted message']);

        $report = $this->reporter->report($this->reported->id, ReportReason::Harassment, null, alsoBlock: true);

        $this->assertSame(0, UserMatch::visibleTo($this->reporter)->count());
        $this->assertSame(['Unwanted message'], $report->conversation()->pluck('body')->all());
        $this->viewReport($report)->assertSee('Unwanted message');
    }

    public function test_the_conversation_is_the_latest_messages_oldest_first(): void
    {
        config(['chat.report_conversation_length' => 2]);
        $messages = Message::factory()->between(UserMatch::between($this->reporter, $this->reported), $this->reported)->count(4)->create();

        $this->assertSame($messages->skip(2)->pluck('id')->all(), $this->fileReport()->conversation()->pluck('id')->all());
    }

    public function test_members_and_guests_cannot_use_the_staff_media_route(): void
    {
        $image = Message::factory()->between(UserMatch::between($this->reporter, $this->reported), $this->reported)->image()->create();
        Message::mediaDisk()->put($image->media_path, 'jpeg-bytes');
        $url = route('filament.admin.messages.media', $image);

        $this->get($url)->assertRedirect('/admin/login');
        $this->withToken($this->tokenFor($this->reporter))->get($url)->assertRedirect('/admin/login');
    }

    public function test_staff_can_fetch_message_media_of_a_reported_pair(): void
    {
        $match = UserMatch::between($this->reporter, $this->reported);
        Report::factory()->create(['reporter_id' => $this->reported->id, 'reported_id' => $this->reporter->id]);
        $image = Message::factory()->between($match, $this->reported)->image()->create();
        $text = Message::factory()->between($match, $this->reported)->create();
        Message::mediaDisk()->put($image->media_path, 'jpeg-bytes');
        $this->actingAs(Admin::factory()->create(), 'admin');

        $response = $this->get(route('filament.admin.messages.media', $image))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertEqualsCanonicalizing(['no-store', 'private'], explode(', ', $response->headers->get('Cache-Control')));
        $this->assertSame('jpeg-bytes', $response->streamedContent());

        $this->get(route('filament.admin.messages.media', $text))->assertNotFound();
        $this->get(route('filament.admin.messages.media', $text->id + 1000))->assertNotFound();
    }

    public function test_staff_get_404_for_media_of_a_pair_nobody_reported(): void
    {
        $image = Message::factory()->between(UserMatch::between($this->reporter, $this->reported), $this->reported)->image()->create();
        Message::mediaDisk()->put($image->media_path, 'jpeg-bytes');
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get(route('filament.admin.messages.media', $image))->assertNotFound();
    }

    public function test_a_report_with_a_third_member_does_not_open_the_pairs_media(): void
    {
        $image = Message::factory()->between(UserMatch::between($this->reporter, $this->reported), $this->reported)->image()->create();
        Message::mediaDisk()->put($image->media_path, 'jpeg-bytes');
        $third = User::factory()->create();
        Report::factory()->create(['reporter_id' => $this->reporter->id, 'reported_id' => $third->id]);
        Report::factory()->create(['reporter_id' => $third->id, 'reported_id' => $this->reported->id]);
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get(route('filament.admin.messages.media', $image))->assertNotFound();

        $this->fileReport();

        $this->get(route('filament.admin.messages.media', $image))->assertOk();
    }
}
