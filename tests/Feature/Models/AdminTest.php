<?php

namespace Tests\Feature\Models;

use App\Models\Admin;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_access_admin_panel_only(): void
    {
        $admin = Admin::factory()->create();

        $this->assertTrue($admin->canAccessPanel(Filament::getPanel('admin')));
    }
}
