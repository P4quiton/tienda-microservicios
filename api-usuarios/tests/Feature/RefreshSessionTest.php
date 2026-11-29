<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\RefreshSession;
use App\Models\User;
use App\Services\JwtService;
use App\Services\RefreshSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RefreshSessionTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'http://localhost:4200';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'refresh.allowed_origins' => [self::ORIGIN],
            'refresh.secure' => false,
        ]);
    }

    private function postEmptyObject(
        string $uri,
        array $headers = []
    ): \Illuminate\Testing\TestResponse {
        return $this->call(
            'POST',
            $uri,
            [],
            $this->prepareCookiesForRequest(),
            [],
            $this->transformHeadersToServerVars(
                array_merge([
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ], $headers)
            ),
            '{}'
        );
    }

    private function createUser(): User
    {
        return User::create([
            'nombre' => 'Cliente de prueba',
            'correo' => 'refresh@example.test',
            'password' => Hash::make('PasswordPrueba123!'),
        ]);
    }

    private function sessionHeaders(): array
    {
        return [
            'Origin' => self::ORIGIN,
            'X-Session-Refresh' => '1',
            'Sec-Fetch-Site' => 'same-origin',
        ];
    }

    public function test_refresh_token_is_stored_only_as_hash(): void
    {
        $user = $this->createUser();

        $result = app(RefreshSessionService::class)
            ->create($user);

        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            $result['token']
        );

        $this->assertDatabaseHas('sesiones_refresh', [
            'usuario_id' => $user->id,
            'token_hash' => hash('sha256', $result['token']),
        ]);

        $this->assertDatabaseMissing('sesiones_refresh', [
            'token_hash' => $result['token'],
        ]);
    }

    public function test_refresh_rotates_token_without_extending_expiration(): void
    {
        $user = $this->createUser();
        $service = app(RefreshSessionService::class);

        $original = $service->create($user);

        $rotated = $service->rotate(
            $original['token'],
            app(JwtService::class)
        );

        $this->assertNotNull($rotated);

        $this->assertNotSame(
            $original['token'],
            $rotated['token']
        );

        $this->assertSame(
            $original['expires_at'],
            $rotated['expires_at']
        );

        $old = RefreshSession::where(
            'token_hash',
            hash('sha256', $original['token'])
        )->firstOrFail();

        $this->assertNotNull($old->usado_en);
    }

    public function test_reuse_revokes_entire_family(): void
    {
        $user = $this->createUser();
        $service = app(RefreshSessionService::class);
        $jwt = app(JwtService::class);

        $original = $service->create($user);
        $rotated = $service->rotate($original['token'], $jwt);

        $this->assertNotNull($rotated);

        $this->assertNull(
            $service->rotate($original['token'], $jwt)
        );

        $this->assertNull(
            $service->rotate($rotated['token'], $jwt)
        );

        $this->assertSame(
            0,
            RefreshSession::whereNull('revocado_en')->count()
        );
    }

    public function test_expired_token_cannot_be_renewed(): void
    {
        $user = $this->createUser();
        $service = app(RefreshSessionService::class);

        $result = $service->create($user);

        RefreshSession::where(
            'token_hash',
            hash('sha256', $result['token'])
        )->update([
            'expira_en' => now()->subSecond(),
        ]);

        $this->assertNull(
            $service->rotate(
                $result['token'],
                app(JwtService::class)
            )
        );
    }

    public function test_revoked_token_cannot_be_renewed(): void
    {
        $user = $this->createUser();
        $service = app(RefreshSessionService::class);

        $result = $service->create($user);

        $service->revoke($result['token']);

        $this->assertNull(
            $service->rotate(
                $result['token'],
                app(JwtService::class)
            )
        );
    }

    public function test_refresh_requires_authorized_origin(): void
    {
        $this->postEmptyObject('/api/usuarios/refresh',
            [
                'Origin' => 'https://untrusted.example.test',
                'X-Session-Refresh' => '1',
            ]
        )->assertForbidden();
    }

    public function test_refresh_requires_custom_header(): void
    {
        $this->postEmptyObject('/api/usuarios/refresh',
            ['Origin' => self::ORIGIN]
        )->assertForbidden();
    }

    public function test_refresh_requires_valid_cookie(): void
    {
        $this->postEmptyObject('/api/usuarios/refresh',
            $this->sessionHeaders()
        )->assertUnauthorized();
    }

    public function test_persistent_login_refresh_and_logout(): void
    {
        $user = $this->createUser();

        $login = $this->postJson(
            '/api/usuarios/login',
            [
                'correo' => $user->correo,
                'contrasena' => 'PasswordPrueba123!',
            ],
            $this->sessionHeaders()
        )->assertOk()
            ->assertJsonPath('data.usuario.id', $user->id)
            ->assertCookie('nebula_refresh');

        $cookie = $login->getCookie(
            'nebula_refresh',
            false
        );

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());

        $originalToken = $cookie->getValue();

        $refresh = $this
            ->withUnencryptedCookie(
                'nebula_refresh',
                $originalToken
            )
            ->postEmptyObject('/api/usuarios/refresh',
                $this->sessionHeaders()
            )
            ->assertOk()
            ->assertJsonPath('data.usuario.id', $user->id);

        $newCookie = $refresh->getCookie(
            'nebula_refresh',
            false
        );

        $this->assertNotNull($newCookie);

        $this->assertNotSame(
            $originalToken,
            $newCookie->getValue()
        );

        $this->withUnencryptedCookie(
            'nebula_refresh',
            $newCookie->getValue()
        )->postEmptyObject('/api/usuarios/logout',
            $this->sessionHeaders()
        )->assertOk()
            ->assertCookieExpired('nebula_refresh');

        $this->assertNull(
            app(RefreshSessionService::class)->rotate(
                $newCookie->getValue(),
                app(JwtService::class)
            )
        );
    }

    public function test_refresh_rejects_json_arrays(): void
    {
        $this->postJson(
            '/api/usuarios/refresh',
            [],
            $this->sessionHeaders()
        )->assertStatus(400);
    }
}
