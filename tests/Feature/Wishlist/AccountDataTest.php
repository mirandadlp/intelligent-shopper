<?php

namespace Tests\Feature\Wishlist;

use App\Models\AppNotification;
use App\Models\Product;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCatalog;
use Tests\TestCase;

class AccountDataTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    public function test_data_export_contains_only_own_data(): void
    {
        $me = User::factory()->create(['email' => 'me@example.com']);
        $other = User::factory()->create(['email' => 'other@example.com']);
        $this->makeItem($me, Product::factory()->create(['name' => 'My Lamp']));
        $this->makeItem($other, Product::factory()->create(['name' => 'Their Secret Watch']));

        $response = $this->actingAs($me)->get('/settings/export')->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('content-disposition'));
        $json = json_decode($response->streamedContent(), true);
        $this->assertSame('me@example.com', $json['account']['email']);
        $this->assertCount(1, $json['wishlist_items']);
        $this->assertSame('My Lamp', $json['wishlist_items'][0]['product']['name']);
        $this->assertStringNotContainsString('Their Secret Watch', $response->streamedContent());
        $this->assertStringNotContainsString('other@example.com', $response->streamedContent());
        $this->assertStringNotContainsString('password', $response->streamedContent());
    }

    public function test_account_deletion_removes_user_data_but_keeps_shared_products(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $product = Product::factory()->create();
        $mine = $this->makeItem($me, $product);
        $theirs = $this->makeItem($other, $product);
        AppNotification::create(['user_id' => $me->id, 'type' => 'price_drop', 'title' => 'x', 'dedupe_key' => 'k']);
        $me->preferences();

        $this->actingAs($me)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertModelMissing($me);
        $this->assertModelMissing($mine);
        $this->assertSame(0, AppNotification::where('user_id', $me->id)->count());
        $this->assertDatabaseMissing('user_preferences', ['user_id' => $me->id]);
        $this->assertModelExists($product);
        $this->assertModelExists($theirs);
    }

    public function test_settings_preferences_update_validates_and_saves(): void
    {
        $me = User::factory()->create();
        $this->actingAs($me)->patch('/settings/preferences', [
            'currency' => 'EUR', 'country_code' => 'de', 'default_monitoring_frequency' => 'daily', 'theme' => 'dark',
        ])->assertSessionHasNoErrors();
        $this->assertSame('DE', $me->fresh()->preferences()->country_code);
        $this->assertSame('EUR', $me->fresh()->preferences()->currency);

        $this->patch('/settings/preferences', ['currency' => 'XXX', 'country_code' => 'USA', 'default_monitoring_frequency' => 'never', 'theme' => 'neon'])
            ->assertSessionHasErrors(['currency', 'country_code', 'default_monitoring_frequency', 'theme']);
        $this->patch('/settings/notifications', ['notification_mode' => 'daily_digest', 'notify_in_app' => true, 'notify_email' => true,
            'min_price_drop_pct' => 8, 'quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00', 'timezone' => 'America/New_York',
            'notification_types' => ['price_drop', 'restock']])->assertSessionHasNoErrors();
        $this->assertSame(['price_drop', 'restock'], $me->fresh()->preferences()->notification_types);
    }
}
