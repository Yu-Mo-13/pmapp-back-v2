<?php

namespace App\Http\Controllers\Profile;

use App\Helpers\ApiResponseFormatter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ProfileUpdateRequest;
use App\Services\SupabaseAuthService;
use Exception;
use Illuminate\Http\JsonResponse;

class ProfileUpdateController extends Controller
{
    private SupabaseAuthService $supabaseAuth;

    public function __construct(SupabaseAuthService $supabaseAuth)
    {
        $this->supabaseAuth = $supabaseAuth;
    }

    public function __invoke(ProfileUpdateRequest $request): JsonResponse
    {
        $user = $request->user();

        // メールアドレスが変更される場合は、先にSupabase側の変更を申請する。
        // 実際の変更は新しいメールアドレス宛の確認メールによる
        // 所有確認が完了した時点で確定するため、ローカルDBの
        // メールアドレスはここでは更新しない。
        // 確定後のメールアドレスは、次回以降のリクエスト時に
        // SupabaseGuardがSupabaseの情報と同期する。
        // Supabase側の申請に失敗した場合は、氏名の更新も保存しない。
        if ($request->input('profile.email') !== $user->email) {
            try {
                $this->supabaseAuth->updateUser($request->bearerToken(), [
                    'email' => $request->input('profile.email'),
                ]);
            } catch (Exception $e) {
                info('Profile update failed: ' . $e->getMessage());
                return ApiResponseFormatter::unprocessible('メールアドレスの変更に失敗しました。');
            }
        }

        if ($request->input('profile.name') !== $user->name) {
            $user->name = $request->input('profile.name');
            $user->save();
        }

        return ApiResponseFormatter::ok([
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }
}
