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

        foreach ($users as $user) {
            foreach (($user->face_descriptor['descriptors'] ?? []) as $stored) {
                if (count($stored) !== 128) {
                    continue;
                }
                $distance = $this->distance($probe, $stored);
                if ($best === null || $distance < $best['distance']) {
                    $best = ['user' => $user, 'distance' => $distance];
                }
            }
        }

        return ($best !== null && $best['distance'] <= $this->threshold()) ? $best : null;
    }
}