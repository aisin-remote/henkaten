<?php

namespace App\Services;

class LineMapLayout
{
    /**
     * Ada model ISO untuk gambar ini? Satu stat(), tanpa membaca manifest dan
     * tanpa hash berkas denahnya -- dipakai di perulangan daftar line, yang
     * cuma perlu tahu "tombol petanya ditampilkan atau tidak".
     */
    public static function tersedia(?string $photo): bool
    {
        return $photo && basename($photo) === $photo
            && is_file(resource_path('maps/'.pathinfo($photo, PATHINFO_FILENAME).'.json'));
    }

    /**
     * @param int $arah arah pandang 0..3 (diputar 90 derajat); 0 = berkas tanpa akhiran
     */
    public static function forPhoto(?string $photo, int $arah = 0): ?array
    {
        $akhiran = $arah > 0 && $arah < 4 ? '@'.$arah : '';
        if (!$photo || basename($photo) !== $photo) {
            return null;
        }
        $manifestPath = resource_path('maps/'.pathinfo($photo, PATHINFO_FILENAME).$akhiran.'.json');
        $workerPath = resource_path('maps/worker'.$akhiran.'.svg');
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
