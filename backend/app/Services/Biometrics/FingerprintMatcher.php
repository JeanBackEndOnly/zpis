<?php

namespace App\Services\Biometrics;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Identifies a fingerprint by asking an external matching engine.
 *
 * Fingerprint templates are encrypted in the database and PHP cannot compare
 * fingerprint images itself, so the probe and the enrolled samples are sent to
 * a separate service (configured in config/services.php -> fingerprint_matcher).
 *
 * Expected engine contract:
 *
 *   POST {FINGERPRINT_MATCHER_URL}
 *   Authorization: Bearer {FINGERPRINT_MATCHER_TOKEN}   (only if a token is set)
 *   {
 *     "probe": "<base64 PNG>",
 *     "candidates": [ { "id": 12, "samples": ["<base64 PNG>", ...] }, ... ]
 *   }
 *
 *   200 OK, best match above the engine's own threshold:
 *   { "matched": true, "id": 12, "score": 87.5 }       // score is 0-100
 *   or, when nobody matches:
 *   { "matched": false }
 */
class FingerprintMatcher
{
    /** True when FINGERPRINT_MATCHER_URL has been set in .env. */
    public function configured(): bool
    {
        return filled(config('services.fingerprint_matcher.url'));
    }

    /**
     * @param  string    $probe       base64 PNG of the scanned finger
     * @param  iterable  $candidates  users that have a fingerprint enrolled
     * @return array{user_id: int, score: float|null}|null  null when nobody matches
     *
     * @throws RequestException|ConnectionException  when the engine cannot be reached or errors
     */
    public function identify(string $probe, iterable $candidates): ?array
    {
        $payload = [];

        foreach ($candidates as $user) {
            $samples = $user->fingerprint_template['samples'] ?? [];

            if (! empty($samples)) {
                $payload[] = ['id' => $user->id, 'samples' => array_values($samples)];
            }
        }

        if (empty($payload)) {
            return null;
        }

        $request = Http::acceptJson()->asJson()->timeout(30);

        if (filled($token = config('services.fingerprint_matcher.token'))) {
            $request = $request->withToken($token);
        }

        $result = $request
            ->post(config('services.fingerprint_matcher.url'), [
                'probe' => $probe,
                'candidates' => $payload,
            ])
            ->throw()
            ->json();

        if (! is_array($result) || empty($result['matched']) || ! isset($result['id'])) {
            return null;
        }

        return [
            'user_id' => (int) $result['id'],
            'score' => isset($result['score']) ? (float) $result['score'] : null,
        ];
    }
}