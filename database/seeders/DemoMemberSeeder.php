<?php

namespace Database\Seeders;

use App\Enums\Dzongkhag;
use App\Enums\PhotoStatus;
use App\Models\Block;
use App\Models\Interest;
use App\Models\Photo;
use App\Models\Report;
use App\Models\Swipe;
use App\Models\User;
use App\Models\UserMatch;
use Database\Factories\PhotoFactory;
use Database\Factories\ReportFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class DemoMemberSeeder extends Seeder
{
    /**
     * Seed demo members and their activity. Expects the interests to exist already.
     */
    public function run(): void
    {
        $interestIds = Interest::pluck('id');
        $dzongkhags = Dzongkhag::cases();

        $members = collect(range(0, 59))->map(function (int $index) use ($dzongkhags, $interestIds): User {
            $dzongkhag = $index < 20 ? Dzongkhag::Thimphu : $dzongkhags[($index - 20) % count($dzongkhags)];

            $member = User::factory()->livesIn($dzongkhag)->create();

            $member->interests()->attach($interestIds->random(fake()->numberBetween(2, 5)));

            foreach (range(0, fake()->numberBetween(0, 3)) as $position) {
                $status = fake()->randomElement(PhotoStatus::cases());

                Photo::factory()
                    ->for($member)
                    ->when($status === PhotoStatus::Approved, fn (PhotoFactory $photo) => $photo->approved())
                    ->when($status === PhotoStatus::Rejected, fn (PhotoFactory $photo) => $photo->rejected())
                    ->create(['position' => $position]);
            }

            return $member;
        });

        User::factory()->unfinished()->count(5)->create();
        User::factory()->banned()->count(3)->create();

        $this->seedSwipesAndMatches($members);
        $this->seedBlocksAndReports($members);
    }

    /**
     * @param  Collection<int, User>  $members
     */
    private function seedSwipesAndMatches(Collection $members): void
    {
        foreach (range(0, 4) as $pair) {
            $first = $members[$pair * 2];
            $second = $members[$pair * 2 + 1];

            Swipe::factory()->like()->create(['swiper_id' => $first->id, 'target_id' => $second->id]);
            Swipe::factory()->like()->create(['swiper_id' => $second->id, 'target_id' => $first->id]);
            UserMatch::between($first, $second);
        }

        foreach (range(0, 19) as $index) {
            Swipe::factory()->like()->create(['swiper_id' => $members[$index]->id, 'target_id' => $members[$index + 10]->id]);
        }

        foreach (range(20, 29) as $index) {
            Swipe::factory()->pass()->create(['swiper_id' => $members[$index]->id, 'target_id' => $members[$index + 20]->id]);
        }
    }

    /**
     * @param  Collection<int, User>  $members
     */
    private function seedBlocksAndReports(Collection $members): void
    {
        foreach (range(0, 3) as $offset) {
            Block::factory()->create(['blocker_id' => $members[10 + $offset]->id, 'blocked_id' => $members[20 + $offset]->id]);
        }

        foreach (range(0, 5) as $offset) {
            Report::factory()
                ->when($offset >= 4, fn (ReportFactory $report) => $report->dismissed())
                ->create(['reporter_id' => $members[30 + $offset]->id, 'reported_id' => $members[40 + $offset]->id]);
        }
    }
}
