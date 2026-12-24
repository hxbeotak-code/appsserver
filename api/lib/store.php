<?php
/**
 * Stockage JSON atomique et verrouillé.
 *
 * - Lecture : partagée (LOCK_SH).
 * - Écriture : exclusive (LOCK_EX) + fichier temporaire + rename() → jamais de JSON tronqué.
 * - « update() » permet un cycle lire → modifier → écrire indivisible : c'est ce qui
 *   empêche deux machines d'écraser mutuellement leurs compteurs.
 */
declare(strict_types=1);

final class JsonStore
{
    /** @param array<string,mixed> $default */
    public static function read(string $name, array $default = []): array
    {
        $path = self::path($name);
        if (!is_file($path)) {
            return $default;
        }
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            throw new RuntimeException("Lecture impossible : data/$name");
        }
        flock($fh, LOCK_SH);
        $raw = stream_get_contents($fh);
        flock($fh, LOCK_UN);
        fclose($fh);

        if ($raw === false || trim($raw) === '') {
            return $default;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException("data/$name contient un JSON invalide");
        }
        return $data;
    }

    /** @param array<string,mixed> $data */
    public static function write(string $name, array $data): void
    {
        $path = self::path($name);
        $tmp  = $path . '.tmp-' . getmypid() . '-' . bin2hex(random_bytes(4));
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException("Encodage JSON impossible pour data/$name");
        }
        if (@file_put_contents($tmp, $json . "\n") === false) {
            throw new RuntimeException("Écriture impossible : data/$name (droits du dossier data/)");
        }
        @chmod($tmp, 0666);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Remplacement impossible : data/$name");
        }
    }

    /**
     * Cycle atomique lire → transformer → écrire.
     * @param callable(array):array $fn  reçoit les données, renvoie les nouvelles données
     * @param array<string,mixed>   $default
     * @return array<string,mixed> données écrites
     */
    public static function update(string $name, callable $fn, array $default = []): array
    {
        $path = self::path($name);
        $lock = @fopen($path . '.lock', 'c+b');
        if ($lock === false) {
            throw new RuntimeException("Verrou impossible : data/$name (droits du dossier data/)");
        }
        flock($lock, LOCK_EX);
        try {
            $current = self::read($name, $default);
            $next    = $fn($current);
            if (!is_array($next)) {
                throw new RuntimeException('La transformation doit renvoyer un tableau');
            }
            self::write($name, $next);
            return $next;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function exists(string $name): bool
    {
        return is_file(self::path($name));
    }

    public static function path(string $name): string
    {
        $safe = preg_replace('/[^a-z0-9_\-\.]/i', '', $name) ?? '';
        if ($safe === '' || str_contains($safe, '..')) {
            throw new RuntimeException('Nom de fichier de données invalide');
        }
        if (!is_dir(AMZ_DATA)) {
            @mkdir(AMZ_DATA, 0777, true);
        }
        return AMZ_DATA . '/' . $safe;
    }
}
