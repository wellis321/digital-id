<?php
/**
 * Who may be shown a stored photograph, signature or logo. view-image.php and api/proxy-image.php ask here and nowhere else.
 *
 * Allowed:
 *  - someone signed in to the SAME organisation: its logo (anyone), and a person's photograph or signature only if it is their own or they
 *    administer the organisation (the platform administrator may see any);
 *  - nobody signed in at all, only through a short-lived signed link made by the verification page after a check has just succeeded, for the
 *    approved photograph and the logo it shows. A photograph awaiting approval is never given such a link.
 * A file no record points at is shown to nobody.
 */
class ImageAccess
{
    public const LINK_SECONDS = 600;
    private const PENDING = 'uploads/employees/pending/';

    /** The ending an uploaded picture is saved with, from what the file IS (getimagesize()), never from the name it arrived with. */
    public static function extensionFor(array $imageInfo): ?string
    {
        return [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'][$imageInfo[2] ?? 0] ?? null;
    }

    /** The tidy "uploads/..." name of a file that really is inside uploads, or null. */
    public static function normalise(string $path): ?string
    {
        $root = realpath(dirname(__DIR__, 2) . '/uploads');
        if ($root === false || $path === '' || str_contains($path, "\0")) return null;
        $full = realpath(dirname(__DIR__, 2) . '/' . ltrim($path, '/'));
        if ($full === false || !is_file($full) || !str_starts_with($full, $root . DIRECTORY_SEPARATOR)) return null;
        return 'uploads/' . str_replace('\\', '/', substr($full, strlen($root) + 1));
    }

    /** A link that works for a few minutes without signing in. Only for the verification page, only after a successful check. */
    public static function link(string $path): ?string
    {
        $p = self::normalise($path);
        if ($p === null || str_starts_with($p, self::PENDING)) return null;
        $until = time() + self::LINK_SECONDS;
        return url('view-image.php?path=' . urlencode($p) . '&until=' . $until . '&sig=' . self::signature($p, $until));
    }

    private static function signature(string $path, int $until): string { return CareCore::signature('image|' . $path . '|' . $until); }

    /** Is this a signed link of ours for this file, still in date? $path must already be normalised. */
    public static function signedFor(string $path, string $until, string $sig): bool
    {
        if (!ctype_digit($until) || $sig === '' || str_starts_with($path, self::PENDING)) return false;
        $u = (int) $until;
        return $u >= time() && $u <= time() + self::LINK_SECONDS && hash_equals(self::signature($path, $u), $sig);
    }

    /** May the person signed in see this file? $path must already be normalised. */
    public static function userMay(string $path): bool
    {
        if (!Auth::isLoggedIn()) return false;
        CareCore::ensureSchema();
        $db = getDbConnection();
        if (RBAC::isSuperAdmin()) return true;
        $org = (int) Auth::getOrganisationId();
        if ($org < 1) return false;
        $s = $db->prepare('SELECT 1 FROM organisations WHERE id = ? AND logo_path = ?');
        $s->execute([$org, $path]);
        if ($s->fetchColumn()) return true;
        $s = $db->prepare('SELECT user_id FROM employees WHERE organisation_id = ? AND (photo_path = ? OR photo_pending_path = ? OR signature_path = ?)');
        $s->execute([$org, $path, $path, $path]);
        $owners = $s->fetchAll(PDO::FETCH_COLUMN);
        if (!$owners) return false;
        return RBAC::isOrganisationAdmin() || in_array((int) Auth::getUserId(), array_map('intval', $owners), true);
    }

    /** May the person signed in see the photograph or signature of this member of staff (already known to be in their organisation)? */
    public static function mayOf(int $ownerUserId): bool
    {
        return Auth::isLoggedIn() && (RBAC::isAdmin() || (int) Auth::getUserId() === $ownerUserId);
    }

    /**
     * Save an uploaded picture by drawing it again, so that nothing hidden comes with it (a phone writes where and when a photograph was taken, and sometimes the
     * phone's name, into the file). A phone photograph's "which way up" note is applied first. Large pictures are made smaller (longest side $maxSide).
     * @param array|false $imageInfo what getimagesize() said about $tmp (the type is trusted from the file's content, never its name)
     */
    public static function save(string $tmp, string $dest, $imageInfo, int $maxSide = 1600): bool
    {
        if (!is_uploaded_file($tmp)) return false;
        return self::redraw($tmp, $dest, $imageInfo, $maxSide);
    }

    /** The same without the "was it uploaded" check, so that it can be tested. */
    public static function redraw(string $tmp, string $dest, $imageInfo, int $maxSide = 1600): bool
    {
        if (!$imageInfo || !in_array($imageInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || !function_exists('imagecreatefromstring')) return false;
        [$w, $h] = $imageInfo;
        if ($w < 1 || $h < 1 || $w * $h > 30_000_000) return false;
        $img = @imagecreatefromstring((string) file_get_contents($tmp));
        if (!$img) return false;
        if ($imageInfo[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($tmp)['Orientation'] ?? 1)] ?? 0;
            if ($turn && ($r = imagerotate($img, $turn, 0))) { $img = $r; $w = imagesx($img); $h = imagesy($img); }
        }
        if (max($w, $h) > $maxSide) {
            $k = $maxSide / max($w, $h); $nw = max(1, (int) round($w * $k)); $nh = max(1, (int) round($h * $k));
            $s = imagecreatetruecolor($nw, $nh); imagealphablending($s, false); imagesavealpha($s, true);
            imagecopyresampled($s, $img, 0, 0, 0, 0, $nw, $nh, $w, $h); $img = $s;
        }
        imagepalettetotruecolor($img); imagealphablending($img, false); imagesavealpha($img, true);
        $ok = $imageInfo[2] === IMAGETYPE_JPEG ? imagejpeg($img, $dest, 88) : imagepng($img, $dest, 6);
        if ($ok) @chmod($dest, 0640);
        return $ok;
    }
}
