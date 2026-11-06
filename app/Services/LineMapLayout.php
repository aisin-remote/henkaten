<?php

namespace App\Services;

class LineMapLayout
{
    public static function forPhoto(?string $photo): ?array
    {
        if (!$photo || basename($photo) !== $photo) {
            return null;
        }
        $manifestPath = resource_path('maps/'.pathinfo($photo, PATHINFO_FILENAME).'.json');
        $workerPath = resource_path('maps/worker.svg');
        if (!is_file($manifestPath) || !is_file($workerPath)) {
            return null;
        }
        $layout = json_decode(file_get_contents($manifestPath), true);
        $sourcePath = public_path('assets/images/'.$photo);
        // A replaced plan must not silently keep displaying its old geometry.
        if (!is_string($layout['sha256'] ?? null) || !is_file($sourcePath)
            || !hash_equals($layout['sha256'], hash_file('sha256', $sourcePath))) {
            return null;
        }
        $layout['worker'] = file_get_contents($workerPath);

        return $layout;
    }
}
