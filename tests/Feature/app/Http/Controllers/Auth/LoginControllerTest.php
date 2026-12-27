<?php

namespace Tests\Feature\app\Http\Controllers\Auth;

use App\Services\SupabaseAuthService;
use Exception;
use Mockery;
use Tests\PmappTestCase;

class LoginControllerTest extends PmappTestCase
{
    private const IPHONE_USER_AGENT = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) '
        . 'AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

    private const ANDROID_PHONE_USER_AGENT = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) '
        . 'AppleWebKit/537.36 (KHTML, like Gecko) Chrome/123.0.0.0 Mobile Safari/537.36';

    private const DESKTOP_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) '
        . 'AppleWebKit/537.36 (KHTML, like Gecko) Chrome/123.0.0.0 Safari/537.36';

    private const IPAD_USER_AGENT = 'Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) '
        . 'AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

    private const ANDROID_TABLET_USER_AGENT = 'Mozilla/5.0 (Linux; Android 14; SM-X700) '
        . 'AppleWebKit/537.36 (KHTML, like Gecko) Chrome/123.0.0.0 Safari/537.36';

    /**
     * @dataProvider smartphoneLoginDenialCases
     */
    public function test_管理者とWEB一般ユーザーはスマートフォンでログインできないこと(
        string $userProperty,
        string $userAgent
    ): void {
        $user = $this->{$userProperty};
        $user->update(['uid' => 'uid-smartphone-denied']);

        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldNotReceive('signIn');
        $this->app->instance(SupabaseAuthService::class, $mock);

        $response = $this->postJson(route('auth.login'), [
            'email' => $user->email,
            'password' => 'test-password',
        ], ['User-Agent' => $userAgent]);

        $response->assertStatus(422)->assertExactJson([
            'message' => 'ログインに失敗しました。',
        ]);
    }

    public static function smartphoneLoginDenialCases(): array
    {
        return [
            'admin on iPhone' => ['adminUser', self::IPHONE_USER_AGENT],
            'admin on Android' => ['adminUser', self::ANDROID_PHONE_USER_AGENT],
            'web user on iPhone' => ['webUser', self::IPHONE_USER_AGENT],
            'web user on Android' => ['webUser', self::ANDROID_PHONE_USER_AGENT],
        ];
    }

    /**
     * @dataProvider allowedLoginCases
     */
    public function test_許可された端末とロールの組み合わせではログインが成功すること(
        string $userProperty,
        ?string $userAgent,
        string $topPageUrl
    ): void {
        $user = $this->{$userProperty};
        $user->update([
            'email' => 'login-success@example.com',
            'uid' => 'uid-success',
        ]);

        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldReceive('signIn')
            ->once()
            ->with('login-success@example.com', 'test-password')
            ->andReturn([
                'access_token' => 'test-token',
            ]);
        $this->app->instance(SupabaseAuthService::class, $mock);

        $response = $this->postJson(route('auth.login'), [
            'email' => 'login-success@example.com',
            'password' => 'test-password',
        ], ['User-Agent' => $userAgent]);

        $response->assertOk();
        $response->assertExactJson([
            'access_token' => 'test-token',
            'top_page_url' => $topPageUrl,
        ]);
    }

    public static function allowedLoginCases(): array
    {
        return [
            'mobile user on iPhone' => ['mobileUser', self::IPHONE_USER_AGENT, '/passwords'],
            'mobile user on Android phone' => ['mobileUser', self::ANDROID_PHONE_USER_AGENT, '/passwords'],
            'admin on desktop' => ['adminUser', self::DESKTOP_USER_AGENT, '/applications'],
            'web user on desktop' => ['webUser', self::DESKTOP_USER_AGENT, '/passwords'],
            'mobile user on desktop' => ['mobileUser', self::DESKTOP_USER_AGENT, '/passwords'],
            'admin on iPad' => ['adminUser', self::IPAD_USER_AGENT, '/applications'],
            'web user on Android tablet' => ['webUser', self::ANDROID_TABLET_USER_AGENT, '/passwords'],
            'admin with unknown user agent' => ['adminUser', 'UnknownClient/1.0', '/applications'],
            'web user without user agent' => ['webUser', null, '/passwords'],
        ];
    }

    public function test_バリデーションエラー時は422になること(): void
    {
        $response = $this->postJson(route('auth.login'), [
            'email' => 'invalid-email',
            'password' => '',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'email',
            'password',
        ]);
    }

    public function test_ユーザーが存在しない場合は422になること(): void
    {
        $response = $this->postJson(route('auth.login'), [
            'email' => 'not-found@example.com',
            'password' => 'test-password',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'message' => 'ログインに失敗しました。',
        ]);
    }

    public function test_supabase認証に失敗した場合は422になること(): void
    {
        $user = $this->webUser;
        $user->update([
            'email' => 'login-fail@example.com',
            'uid' => 'uid-fail',
        ]);

        $mock = Mockery::mock(SupabaseAuthService::class);
        $mock->shouldReceive('signIn')
            ->once()
            ->with('login-fail@example.com', 'test-password')
            ->andThrow(new Exception('Auth failed'));
        $this->app->instance(SupabaseAuthService::class, $mock);

        $response = $this->postJson(route('auth.login'), [
            'email' => 'login-fail@example.com',
            'password' => 'test-password',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'message' => 'ログインに失敗しました。',
        ]);
    }
}
