<?php

namespace App\Services\Biometrics;

use App\Models\User;

/**
 * Compares a face descriptor (128 numbers from face-api.js) with the enrolled ones.
 * Descriptors are encrypted in the database, so matching is done here in PHP.
 */
class FaceMatcher
{
    public function threshold(): float
    {
        return (float) config('services.face.threshold', 0.5);
    }

    /** Euclidean distance between two descriptors (0 = identical). */
    public function distance(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $i => $value) {
            $diff = (float) $value - (float) ($b[$i] ?? 0);
            $sum += $diff * $diff;
        }

        return sqrt($sum);
    }

    /**
     * @param  iterable<User>  $users  users that have a face enrolled
     * @return array{user: User, distance: float}|null  the closest user, or null if nobody is close enough
     */
    public function identify(array $probe, iterable $users): ?array
    {
        $best = null;
        // Work with squared distances and stop adding up a descriptor as soon as it is already
        // farther than the best one so far: same result, far fewer calculations.
        $bestSquared = INF;

        foreach ($users as $user) {
            foreach (($user->face_descriptor['descriptors'] ?? []) as $stored) {
                if (count($stored) !== 128) {
                    continue;
                }
                $sum = 0.0;
                foreach ($probe as $i => $value) {
                    $diff = (float) $value - (float) ($stored[$i] ?? 0);
                    $sum += $diff * $diff;
                    if ($sum >= $bestSquared) {
                        continue 2; // cannot beat the best match
                    }
                }
                $bestSquared = $sum;
                $best = ['user' => $user, 'distance' => sqrt($sum)];
            }
        }

        return ($best !== null && $best['distance'] <= $this->threshold()) ? $best : null;
    }
}