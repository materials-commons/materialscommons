<?php

namespace App\Http\Controllers\Api\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ApiTokenRequest;
use App\Models\User;
use App\Models\UserApiToken;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class GetApiTokenApiController extends Controller
{
    public function __invoke(ApiTokenRequest $request)
    {
        $validated = $request->validated();

        $user = User::firstWhere('email', $validated['email']);
        abort_if(is_null($user), 400, "No such user");
        abort_unless(Hash::check($validated['password'], $user->password), 400, 'Invalid password');

        $token = Str::random(80);

        $name = $validated['name'] ?? sprintf(
            'API token from %s on %s',
            Str::limit($request->userAgent() ?: 'unknown client', 120, ''),
            now()->toDateString()
        );

        $baseName = $name;
        $suffix = 2;
        while (UserApiToken::query()
            ->where('owner_id', $user->id)
            ->where('name', $name)
            ->exists()) {
            $name = sprintf('%s (%d)', $baseName, $suffix++);
        }

        UserApiToken::create([
            'owner_id' => $user->id,
            'name'    => $name,
            'token'   => $token,
        ]);

        return response()->json([
            'data' => [
                'api_token' => $token,
                'name'      => $name,
                'email'     => $user->email,
                'id'        => $user->id,
            ],
        ]);
    }
}
