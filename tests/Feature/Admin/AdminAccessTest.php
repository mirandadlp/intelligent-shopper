<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function adminPages(): array
    {
        return [
            ['admin.dashboard', 'Admin/Dashboard'],
            ['admin.users.index', 'Admin/Users'],
            ['admin.products.index', 'Admin/Products'],
            ['admin.categories.index', 'Admin/Categories'],
            ['admin.retailers.index', 'Admin/Retailers'],
            ['admin.promo-codes.index', 'Admin/PromoCodes'],
            ['admin.cashback.index', 'Admin/Cashback'],
            ['admin.sale-events.index', 'Admin/SaleEvents'],
            ['admin.providers.index', 'Admin/Providers'],
            ['admin.monitoring.index', 'Admin/Monitoring'],
            ['admin.reports.index', 'Admin/Reports'],
            ['admin.matching.index', 'Admin/Matching'],
        ];
    }

    #[DataProvider('adminPages')]
    public function test_guests_are_redirected_to_login(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('login'));
    }

    #[DataProvider('adminPages')]
    public function test_regular_users_are_forbidden(string $route): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route($route))->assertForbidden();
    }

    #[DataProvider('adminPages')]
    public function test_admins_can_view_every_page(string $route, string $component): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route($route))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component));
    }

    public function test_regular_users_cannot_mutate_admin_resources(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $category = Category::factory()->create();

        $this->actingAs($user)->post(route('admin.categories.store'), ['name' => 'Hacked'])->assertForbidden();
        $this->actingAs($user)->delete(route('admin.categories.destroy', $category))->assertForbidden();
        $this->actingAs($user)->patch(route('admin.users.update', $user), ['role' => 'admin'])->assertForbidden();

        $this->assertDatabaseMissing('categories', ['name' => 'Hacked']);
        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_unverified_admins_are_redirected_to_verification(): void
    {
        $admin = User::factory()->unverified()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('verification.notice'));
    }
}
