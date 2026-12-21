<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Notifications\LowStockNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** English / Vietnamese responses (ADR-034). */
class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_envelope_is_english_by_default_and_vietnamese_on_request(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');

        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'vi-VN,vi;q=0.9,en;q=0.8'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Chưa đăng nhập hoặc phiên đã hết hạn.');
    }

    public function test_unsupported_language_falls_back_to_english(): void
    {
        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'fr-FR'])
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_validation_messages_and_field_names_are_translated(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'not-an-email'], ['Accept-Language' => 'vi'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Dữ liệu không hợp lệ.')
            ->assertJsonPath('errors.email.0', 'Trường email phải là địa chỉ email hợp lệ.')
            ->assertJsonPath('errors.password.0', 'Trường mật khẩu là bắt buộc.');
    }

    public function test_success_messages_are_translated(): void
    {
        Sanctum::actingAs(User::factory()->create()->refresh());

        $this->postJson('/api/v1/auth/logout', [], ['Accept-Language' => 'vi'])
            ->assertOk()
            ->assertJsonPath('message', 'Đã đăng xuất');
    }

    public function test_the_chosen_language_is_remembered_for_background_work(): void
    {
        $user = User::factory()->create()->refresh();
        Sanctum::actingAs($user);
        $this->assertNull($user->locale);

        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'vi'])->assertOk();
        $this->assertSame('vi', $user->refresh()->locale);
        $this->assertSame('vi', $user->preferredLocale());

        // A language the app does not offer neither changes the saved choice nor the response language.
        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'fr'])->assertOk();
        $this->assertSame('vi', $user->refresh()->locale);

        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'en'])->assertOk();
        $this->assertSame('en', $user->refresh()->locale);
    }

    public function test_notification_text_follows_the_recipient_language(): void
    {
        $notification = new LowStockNotification(1, 'Main', 3, 'COKE', 'Coke', 9, 10);

        $this->assertSame('Low stock: Coke', $notification->title());

        app()->setLocale('vi');
        $this->assertSame('Sắp hết hàng: Coke', $notification->title());
        $this->assertStringContainsString('chỉ còn 9 tại Main', $notification->body());
    }
}
