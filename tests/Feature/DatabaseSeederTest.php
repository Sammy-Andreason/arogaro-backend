<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Interest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_outside_local_creates_reference_data_only(): void
    {
        $this->seed();

        $this->assertSame(14, Interest::count());
        $this->assertSame(0, User::count());
        $this->assertSame(0, Admin::count());
    }
}
