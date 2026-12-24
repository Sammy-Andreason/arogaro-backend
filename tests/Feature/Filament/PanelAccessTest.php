<?php

namespace Tests\Feature\Filament;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_panel_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_guest_opening_staff_media_is_redirected_to_panel_login(): void
    {
        $this->get('/admin/messages/1/media')->assertRedirect('/admin/login');
    }

    public function test_member_session_cannot_reach_panel(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_admin_sees_dashboard(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get('/admin')->assertOk();
    }
}
