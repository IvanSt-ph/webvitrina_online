<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BuyerProfileExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_profile_shows_compact_personal_and_contact_sections_with_cropper(): void
    {
        $buyer = User::factory()->create(['name' => 'Жанна', 'avatar' => null, 'phone' => null]);

        $html = $this->actingAs($buyer)->get(route('buyer.profile'))->assertOk()
            ->assertSee('Настройки профиля')
            ->assertSee('Управляйте личными данными и безопасностью аккаунта.')
            ->assertSee('Личные данные')
            ->assertSee('Личная информация')
            ->assertSee('Контактные данные')
            ->assertSee('Личный аккаунт WebVitrina')
            ->assertSee('buyerAvatarCropper()', false)
            ->assertSee('aspectRatio: 1', false)
            ->assertSee('Подтверждение телефона необходимо для оформления заказа.')
            ->getContent();

        $this->assertStringNotContainsString('ui-avatars.com', $html);
        $this->assertStringNotContainsString('blur-[44px]', $html);
        $this->assertStringContainsString('>Ж</span>', $html);
    }

    public function test_buyer_can_save_unicode_name_and_get_a_unicode_initial(): void
    {
        $buyer = User::factory()->create(['name' => 'Мария']);

        $this->actingAs($buyer)->patch(route('buyer.profile.update'), [
            'profile_section' => 'personal',
            'name' => 'Юлия',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Юлия', $buyer->fresh()->name);

        // A real redirected GET starts a new request and reloads the user via the auth provider.
        // actingAs() keeps its original model instance cached across test requests, so replace it
        // with the persisted user to model that request boundary.
        $response = $this->actingAs($buyer->fresh())->get(route('buyer.profile'))->assertOk();
        $this->assertMatchesRegularExpression('/>\s*Ю\s*<\/span>/u', $response->getContent());
    }

    public function test_buyer_email_change_uses_the_current_password_and_resets_verification(): void
    {
        $buyer = User::factory()->create(['email' => 'old-buyer@example.test']);

        $this->actingAs($buyer)->patch(route('buyer.profile.update'), [
            'profile_section' => 'email',
            'email' => 'new-buyer@example.test',
        ])->assertSessionHasErrors('current_password');
        $this->assertSame('old-buyer@example.test', $buyer->fresh()->email);

        $this->patch(route('buyer.profile.update'), [
            'profile_section' => 'email',
            'email' => 'new-buyer@example.test',
            'current_password' => 'password',
        ])->assertSessionHasNoErrors();

        $buyer->refresh();
        $this->assertSame('new-buyer@example.test', $buyer->email);
        $this->assertNull($buyer->email_verified_at);
    }

    public function test_missing_avatar_file_uses_public_image_fallback(): void
    {
        Storage::fake('public');
        $buyer = User::factory()->create(['name' => 'Ирина', 'avatar' => 'avatars/not-present.webp']);

        $html = $this->actingAs($buyer)->get(route('buyer.profile'))->assertOk()->getContent();

        $this->assertStringContainsString(asset('images/avatar-placeholder.svg'), $html);
        $this->assertStringContainsString('mb_substr(trim(auth()->user()->name', file_get_contents(resource_path('views/layouts/buyer-layout.blade.php')));
    }

    public function test_telegram_ui_allows_a_new_request_after_expiry_without_changing_server_limits(): void
    {
        $buyer = User::factory()->create(['phone' => '+37377111222', 'phone_verified_at' => null]);

        $this->actingAs($buyer)->get(route('buyer.profile'))->assertOk()
            ->assertSee('data-phone-start', false)
            ->assertSee('data-phone-check', false)
            ->assertSee("['inactive', 'expired']", false)
            ->assertSee('contact_verified')
            ->assertSee('pending')
            ->assertSee('expired');

        $service = file_get_contents(app_path('Services/TelegramPhoneVerificationService.php'));
        $this->assertStringContainsString("now()->subMinutes(10)", $service);
        $this->assertStringContainsString(">= 3", $service);
    }

    public function test_canceling_crop_does_not_send_a_replacement_request(): void
    {
        $source = file_get_contents(resource_path('views/buyer/profile/general.blade.php'));
        $cancel = substr($source, strpos($source, 'closeCropper() {'), strpos($source, 'async saveCrop() {') - strpos($source, 'closeCropper() {'));

        $this->assertStringContainsString('this.$refs.fileInput.value = \'\'', $cancel);
        $this->assertStringNotContainsString('fetch(', $cancel);
        $this->assertStringContainsString('getCroppedCanvas({width: 400, height: 400', $source);
    }
}
