<?php

namespace Tests\Feature\app\Http\Controllers\Profile;

use App\Services\SupabaseAuthService;
use Exception;
use Mockery;
use Tests\PmappTestCase;

class ProfileUpdateControllerTest extends PmappTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->webUser->update([
            'name' => '変更前の氏名',
            'email' => 'before@example.com',
            'uid' => 'uid-profile-update',
        ]);
    }

    public function test_氏名のみ変更できること(): void
    {
        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldNotReceive('updateUser');
        $this->app->instance(SupabaseAuthService::class, $mock);

        $this->actingAs($this->webUser, 'api');

        $response = $this->putJson(route('profile.update'), [
            'profile' => [
                'name' => '変更後の氏名',
                'email' => 'before@example.com',
            ],
        ]);

        $response->assertOk();
        $response->assertJson([
            'name' => '変更後の氏名',
            'email' => 'before@example.com',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $this->webUser->id,
            'name' => '変更後の氏名',
            'email' => 'before@example.com',
        ]);
    }

    public function test_メールアドレスのみ変更が申請できること(): void
    {
        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldReceive('updateUser')
            ->once()
            ->with('test-token', ['email' => 'after@example.com']);
        $this->app->instance(SupabaseAuthService::class, $mock);

        $this->actingAs($this->webUser, 'api');

        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->putJson(route('profile.update'), [
                'profile' => [
                    'name' => '変更前の氏名',
                    'email' => 'after@example.com',
                ],
            ]);

        $response->assertOk();
        $response->assertJson([
            'name' => '変更前の氏名',
            'email' => 'before@example.com',
        ]);
        // 確認メールによる所有確認が完了するまではローカルDBは変更されない
        $this->assertDatabaseHas('users', [
            'id' => $this->webUser->id,
            'name' => '変更前の氏名',
            'email' => 'before@example.com',
        ]);
    }

    public function test_氏名とメールアドレスの両方を変更できること(): void
    {
        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldReceive('updateUser')
            ->once()
            ->with('test-token', ['email' => 'after@example.com']);
        $this->app->instance(SupabaseAuthService::class, $mock);

        $this->actingAs($this->webUser, 'api');

        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->putJson(route('profile.update'), [
                'profile' => [
                    'name' => '変更後の氏名',
                    'email' => 'after@example.com',
                ],
            ]);

        $response->assertOk();
        $response->assertJson([
            'name' => '変更後の氏名',
            'email' => 'before@example.com',
        ]);
        // 氏名は即時反映され、メールアドレスは確認完了まで旧アドレスのまま
        $this->assertDatabaseHas('users', [
            'id' => $this->webUser->id,
            'name' => '変更後の氏名',
            'email' => 'before@example.com',
        ]);
    }

    public function test_メール変更でsupabase側の更新に失敗した場合は422になり氏名も保存されないこと(): void
    {
        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldReceive('updateUser')
            ->once()
            ->andThrow(new Exception('Update failed'));
        $this->app->instance(SupabaseAuthService::class, $mock);

        $this->actingAs($this->webUser, 'api');

        $response = $this->withHeader('Authorization', 'Bearer test-token')
            ->putJson(route('profile.update'), [
                'profile' => [
                    'name' => '変更後の氏名',
                    'email' => 'after@example.com',
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJson([
            'message' => 'メールアドレスの変更に失敗しました。',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $this->webUser->id,
            'name' => '変更前の氏名',
            'email' => 'before@example.com',
        ]);
    }

    public function test_氏名が未入力の場合は422になること(): void
    {
        $this->actingAs($this->webUser, 'api');

        $response = $this->putJson(route('profile.update'), [
            'profile' => [
                'email' => 'before@example.com',
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['profile.name']);
    }

    public function test_メール形式が不正な場合は422になること(): void
    {
        $this->actingAs($this->webUser, 'api');

        $response = $this->putJson(route('profile.update'), [
            'profile' => [
                'name' => '変更後の氏名',
                'email' => 'invalid-email',
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['profile.email']);
    }

    public function test_他のユーザーが使用中のメールアドレスは422になること(): void
    {
        $this->actingAs($this->webUser, 'api');

        $response = $this->putJson(route('profile.update'), [
            'profile' => [
                'name' => '変更後の氏名',
                'email' => $this->adminUser->email,
            ],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['profile.email']);
    }

    public function test_管理者でも自分のプロフィールを更新できること(): void
    {
        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldNotReceive('updateUser');
        $this->app->instance(SupabaseAuthService::class, $mock);

        $this->actingAs($this->adminUser, 'api');

        $response = $this->putJson(route('profile.update'), [
            'profile' => [
                'name' => '管理者の氏名',
                'email' => $this->adminUser->email,
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('users', [
            'id' => $this->adminUser->id,
            'name' => '管理者の氏名',
        ]);
    }

    public function test_モバイルユーザーでも自分のプロフィールを更新できること(): void
    {
        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldNotReceive('updateUser');
        $this->app->instance(SupabaseAuthService::class, $mock);

        $this->actingAs($this->mobileUser, 'api');

        $response = $this->putJson(route('profile.update'), [
            'profile' => [
                'name' => 'モバイルユーザーの氏名',
                'email' => $this->mobileUser->email,
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('users', [
            'id' => $this->mobileUser->id,
            'name' => 'モバイルユーザーの氏名',
        ]);
    }

    public function test_未ログイン時は401になること(): void
    {
        $response = $this->putJson(route('profile.update'), [
            'profile' => [
                'name' => '変更後の氏名',
                'email' => 'after@example.com',
            ],
        ]);

        $response->assertStatus(401);
    }
}
