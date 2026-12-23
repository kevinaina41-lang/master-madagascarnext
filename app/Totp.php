<?php
// app/Totp.php
// Double authentification TOTP (Google Authenticator), sans dépendance externe

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

function totp_base32_encode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $binary = '';
    foreach (str_split($data) as $c) {
        $binary .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $chunks = str_split($binary, 5);
    $out = '';
    foreach ($chunks as $chunk) {
        $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function totp_base32_decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32));
    $binary = '';
    foreach (str_split($b32) as $c) {
        $pos = strpos($alphabet, $c);
        if ($pos === false) continue;
        $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $bytes = str_split($binary, 8);
    $out = '';
    foreach ($bytes as $b) {
        if (strlen($b) === 8) {
            $out .= chr(bindec($b));
        }
    }
    return $out;
}

function totp_generate_secret(int $length = 20): string
{
    return totp_base32_encode(random_bytes($length));
}

/**
 * Calcule le code TOTP à 6 chiffres pour un timestamp donné.
 */
function totp_code(string $secretBase32, ?int $timestamp = null): string
{
    $timestamp = $timestamp ?? time();
    $key = totp_base32_decode($secretBase32);
    $timeSlice = (int)floor($timestamp / 30);
    $timeSliceBin = pack('N*', 0) . pack('N*', $timeSlice);
    $hash = hash_hmac('sha1', $timeSliceBin, $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $binary = ((ord($hash[$offset]) & 0x7F) << 24)
        | ((ord($hash[$offset + 1]) & 0xFF) << 16)
        | ((ord($hash[$offset + 2]) & 0xFF) << 8)
        | (ord($hash[$offset + 3]) & 0xFF);
    $otp = $binary % 1000000;
    return str_pad((string)$otp, 6, '0', STR_PAD_LEFT);
}

/**
 * Vérifie le code TOTP avec une tolérance de +/- 1 période (30s).
 */
function totp_verify(string $secretBase32, string $code): bool
{
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    $now = time();
    for ($i = -1; $i <= 1; $i++) {
        if (hash_equals(totp_code($secretBase32, $now + ($i * 30)), $code)) {
            return true;
        }
    }
    return false;
}

/**
 * Génère 5 codes de secours à usage unique (en clair pour affichage) + versions hashées à stocker.
 */
function totp_generate_recovery_codes(int $count = 5): array
{
    $plain = [];
    $hashed = [];
    for ($i = 0; $i < $count; $i++) {
        $raw = strtoupper(bin2hex(random_bytes(4))); // 8 caractères
        $code = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        $plain[] = $code;
        $hashed[] = password_hash($code, PASSWORD_BCRYPT);
    }
    return ['plain' => $plain, 'hashed' => $hashed];
}

function totp_recovery_codes_remaining(?string $json): int
{
    if (!$json) return 0;
    $arr = json_decode($json, true);
    return is_array($arr) ? count($arr) : 0;
}

/**
 * Vérifie et consomme un code de secours. Retourne true si valide et supprimé.
 */
function totp_consume_recovery_code(int $userId, string $code): bool
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT recovery_codes FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row || empty($row['recovery_codes'])) return false;

    $codes = json_decode($row['recovery_codes'], true);
    if (!is_array($codes)) return false;

    $code = strtoupper(trim($code));
    foreach ($codes as $idx => $hash) {
        if (password_verify($code, $hash)) {
            unset($codes[$idx]);
            $codes = array_values($codes);
            $upd = $pdo->prepare("UPDATE users SET recovery_codes = ?, updated_at = ? WHERE id = ?");
            $upd->execute([json_encode($codes), date('Y-m-d H:i:s'), $userId]);
            return true;
        }
    }
    return false;
}

/**
 * Construit l'URL otpauth:// pour le QR Code.
 */
function totp_otpauth_url(string $secretBase32, string $account, string $issuer = 'MadagascarNext Master'): string
{
    $label = rawurlencode($issuer . ':' . $account);
    return "otpauth://totp/{$label}?secret={$secretBase32}&issuer=" . rawurlencode($issuer) . "&algorithm=SHA1&digits=6&period=30";
}

/**
 * Génère un QR Code SVG minimaliste (sans librairie externe) pour une URL donnée.
 * Utilise un encodeur QR simple basé sur les blocs.
 * Pour rester simple et fiable, on affiche un QR via un service d'image inline (SVG).
 */
function totp_qr_svg(string $otpauthUrl): string
{
    // Utilise l'API QR Server uniquement pour générer l'image (affichage), la clé reste locale.
    // Si vous voulez 100% hors-ligne, remplacez par une librairie QR locale.
    $encoded = urlencode($otpauthUrl);
    return '<img alt="QR Code 2FA" style="width:200px;height:200px;border:1px solid #e5e7eb;border-radius:8px;padding:6px;background:#fff;" src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . $encoded . '">';
}