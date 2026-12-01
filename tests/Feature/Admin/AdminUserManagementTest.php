<?php

namespace Tests\Feature\Admin;

use App\Models\User;

class AdminUserManagementTest extends AdminTestCase
{
    public function test_admin_can_promote_and_demote_users(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), ['role' => 'admin'])->assertSessionHas('success');
        $this->assertSame('admin', $user->fresh()->role);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), ['role' => 'user']);
        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_role_must_be_valid(): void
    {
        $user = User::factory()->create();
        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), ['role' => 'superuser'])->assertSessionHasErrors('role');
    }

    public function test_admin_cannot_demote_or_delete_themselves(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.users.update', $this->admin), ['role' => 'user'])->assertSessionHas('error');
        $this->assertSame('admin', $this->admin->fresh()->role);

        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $this->admin))->assertSessionHas('error');
        $this->assertModelExists($this->admin);
    }

    public function test_admin_can_delete_another_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $user))->assertSessionHas('success');
        $this->assertModelMissing($user);
    }

    public function test_users_index_supports_search(): void
    {
        User::factory()->create(['name' => 'Findable Person', 'email' => 'findable@example.com']);
        User::factory()->create(['name' => 'Someone Else']);

        $this->actingAs($this->admin)->get(route('admin.users.index', ['q' => 'Findable']))
            ->assertInertia(fn ($page) => $page->has('users.data', 1)->where('users.data.0.email', 'findable@example.com'));
    }
}
