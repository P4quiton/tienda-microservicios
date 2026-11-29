<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RefreshSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RefreshSessionService
{
    public function create(User $user): array
    {
        $token = $this->generateToken();
        $expiresAt = now()->addSeconds(
            (int) config('refresh.ttl_seconds')
        );

        RefreshSession::create([
            'familia_id' => (string) Str::uuid(),
            'usuario_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expira_en' => $expiresAt,
            'creado_en' => now(),
        ]);

        return [
            'token' => $token,
            'expires_at' => $expiresAt->timestamp,
        ];
    }

    public function rotate(
        string $token,
        JwtService $jwt
    ): ?array {
        if (! $this->validFormat($token)) {
            return null;
        }

        $hash = hash('sha256', $token);

        return DB::transaction(function () use ($hash, $jwt) {
            $candidate = RefreshSession::where(
                'token_hash',
                $hash
            )->first();

            if ($candidate === null) {
                return null;
            }

            $this->lockFamily($candidate->familia_id);

            $session = RefreshSession::where(
                'token_hash',
                $hash
            )->lockForUpdate()->first();

            if ($session === null) {
                return null;
            }

            if ($session->expira_en->isPast()) {
                return null;
            }

            if ($session->usado_en !== null) {
                $this->revokeFamily($session->familia_id);

                return null;
            }

            if ($session->revocado_en !== null) {
                return null;
            }

            $user = $session->usuario;

            if ($user === null) {
                $this->revokeFamily($session->familia_id);

                return null;
            }

            $jwt->assertReady();

            $accessToken = $jwt->issue($user);
            $newToken = $this->generateToken();

            $session->usado_en = now();
            $session->save();

            RefreshSession::create([
                'familia_id' => $session->familia_id,
                'usuario_id' => $session->usuario_id,
                'token_hash' => hash('sha256', $newToken),
                'expira_en' => $session->expira_en,
                'creado_en' => now(),
            ]);

            return [
                'token' => $newToken,
                'expires_at' => $session->expira_en->timestamp,
                'access_token' => $accessToken,
                'user' => $user,
            ];
        }, 3);
    }

    public function revoke(string $token): void
    {
        if (! $this->validFormat($token)) {
            return;
        }

        DB::transaction(function () use ($token) {
            $session = RefreshSession::where(
                'token_hash',
                hash('sha256', $token)
            )->first();

            if ($session === null) {
                return;
            }

            $this->lockFamily($session->familia_id);
            $this->revokeFamily($session->familia_id);
        }, 3);
    }

    private function revokeFamily(string $familyId): void
    {
        RefreshSession::where('familia_id', $familyId)
            ->whereNull('revocado_en')
            ->update([
                'revocado_en' => now(),
            ]);
    }

    private function lockFamily(string $familyId): void
    {
        DB::select(
            'SELECT pg_advisory_xact_lock(hashtextextended(CAST(? AS text), 0))',
            ['refresh:'.$familyId]
        );
    }

    private function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function validFormat(string $token): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
    }
}
