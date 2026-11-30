<?php

namespace Tests\Feature\Filament\Resources;

use App\Filament\Resources\Interests\Pages\ManageInterests;
use App\Models\Admin;
use App\Models\Interest;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InterestResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_staff_can_create_interest(): void
    {
        Livewire::test(ManageInterests::class)
            ->callAction(TestAction::make('create'), data: ['name' => 'Archery'])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('interests', ['name' => 'Archery']);
    }

    public function test_duplicate_interest_name_is_rejected(): void
    {
        Interest::factory()->create(['name' => 'Archery']);

        Livewire::test(ManageInterests::class)
            ->callAction(TestAction::make('create'), data: ['name' => 'Archery'])
            ->assertHasFormErrors(['name' => 'unique']);

        $this->assertDatabaseCount('interests', 1);
    }

    public function test_table_shows_member_count_per_interest(): void
    {
        $interest = Interest::factory()->hasUsers(3)->create();

        Livewire::test(ManageInterests::class)
            ->assertCanSeeTableRecords([$interest])
            ->assertTableColumnStateSet('users_count', 3, $interest);
    }

    public function test_delete_confirmation_says_how_many_members_lose_the_interest(): void
    {
        $interest = Interest::factory()->hasUsers(2)->create();
        $unused = Interest::factory()->create();

        Livewire::test(ManageInterests::class)
            ->mountAction(TestAction::make('delete')->table($interest))
            ->assertMountedActionModalSee('2 members will lose this interest.');

        Livewire::test(ManageInterests::class)
            ->mountAction(TestAction::make('delete')->table($unused))
            ->assertMountedActionModalSee('No members have this interest.');
    }

    public function test_bulk_delete_confirmation_counts_each_affected_member_once(): void
    {
        [$first, $second, $third] = User::factory()->count(3)->create();
        $archery = Interest::factory()->create();
        $hiking = Interest::factory()->create();
        $archery->users()->attach([$first->id, $second->id]);
        $hiking->users()->attach([$second->id, $third->id]);

        Livewire::test(ManageInterests::class)
            ->selectTableRecords([$archery, $hiking])
            ->mountAction(TestAction::make('delete')->table()->bulk())
            ->assertMountedActionModalSee('3 members will lose at least one of these interests.');
    }
}
