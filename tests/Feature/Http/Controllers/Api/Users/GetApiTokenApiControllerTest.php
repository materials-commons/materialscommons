<?php

namespace Tests\Feature\Http\Controllers\Api\Users;

use App\Models\User;
use App\Models\UserApiToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GetApiTokenApiControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_an_api_token_and_returns_the_expected_json_response_shape()
    {
        $user = User::factory()->create([
            'email'    => 'user@example.com',
            'password' => bcrypt('secret'),
        ]);

        $response = $this->postJson('/api/get_apitoken', [
            'email'    => 'user@example.com',
            'password' => 'secret',
            'name'     => 'Home server',
        ]);

        $response->assertOk()
                 ->assertJsonStructure([
                     'data' => [
                         'api_token',
                         'name',
                         'email',
                         'id',
                     ],
                 ])
                 ->assertJsonPath('data.name', 'Home server')
                 ->assertJsonPath('data.email', $user->email)
                 ->assertJsonPath('data.id', $user->id);

        $plainTextToken = $response->json('data.api_token');

        $this->assertIsString($plainTextToken);
        $this->assertNotEmpty($plainTextToken);

        $apiToken = UserApiToken::query()
                                ->where('owner_id', $user->id)
                                ->where('name', 'Home server')
                                ->first();

        $this->assertNotNull($apiToken);
        $this->assertNotSame($plainTextToken, $apiToken->token);
        $this->assertSame(hash('sha256', $plainTextToken), $apiToken->token);
    }

    #[Test]
    public function it_generates_a_default_name_when_name_is_not_provided()
    {
        $user = User::factory()->create([
            'email'    => 'user@example.com',
            'password' => bcrypt('secret'),
        ]);

        $response = $this
            ->withHeader('User-Agent', 'HomeSystem/1.0')
            ->postJson('/api/get_apitoken', [
                'email'    => 'user@example.com',
                'password' => 'secret',
            ]);

        $expectedName = 'API token from HomeSystem/1.0 on ' . now()->toDateString();

        $response->assertOk()
                 ->assertJsonStructure([
                     'data' => [
                         'api_token',
                         'name',
                         'email',
                         'id',
                     ],
                 ])
                 ->assertJsonPath('data.name', $expectedName)
                 ->assertJsonPath('data.email', $user->email)
                 ->assertJsonPath('data.id', $user->id);

        $this->assertDatabaseHas('user_api_tokens', [
            'owner_id' => $user->id,
            'name'    => $expectedName,
        ]);
    }
}
