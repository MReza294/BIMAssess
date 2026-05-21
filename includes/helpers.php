<?php
// ============================================================
//  helpers.php — Shared utility functions
// ============================================================

/**
 * Generate a cryptographically secure random hex token.
 */
function generate_token(int $bytes = 32): string {
    return bin2hex(random_bytes($bytes));
}

/**
 * Generate a short, human-readable certificate ID.
 * Format: CERT-XXXXXX-XXXXXX  (uppercase hex)
 */
function generate_certificate_id(): string {
    $a = strtoupper(bin2hex(random_bytes(3)));
    $b = strtoupper(bin2hex(random_bytes(3)));
    return "CERT-{$a}-{$b}";
}

/**
 * Validate a share token:
 *   - Must exist in share_tokens
 *   - Must not be expired (expires_at IS NULL or in the future)
 *   - Must not have exceeded max_uses (max_uses = 0 means unlimited)
 *
 * Returns the token row on success, null on failure.
 */
function validate_share_token(string $token): ?array {
    if ($token === '') return null;

    $stmt = db()->prepare("
        SELECT * FROM share_tokens
        WHERE token = ?
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $row = $stmt->fetch();

    if (!$row) return null;

    // Check expiry
    if ($row['expires_at'] !== null && strtotime($row['expires_at']) < time()) {
        return null;
    }

    // Check max uses (0 = unlimited)
    if ((int)$row['max_uses'] > 0 && (int)$row['use_count'] >= (int)$row['max_uses']) {
        return null;
    }

    return $row;
}

/**
 * Increment the use_count for a share token.
 */
function bump_token_use(int $share_token_id): void {
    db()->prepare("
        UPDATE share_tokens SET use_count = use_count + 1 WHERE id = ?
    ")->execute([$share_token_id]);
}

/**
 * Find an existing user by email, or create a new one.
 * Returns the user ID.
 */
function find_or_create_user(string $email, string $name = '', ?int $company_id = null): int {
    $email = strtolower(trim($email));

    $stmt = db()->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $existing = $stmt->fetchColumn();

    if ($existing) {
        // Optionally update name / company if provided
        if ($name || $company_id) {
            $upd = [];
            $params = [];
            if ($name)       { $upd[] = 'name = ?';       $params[] = $name; }
            if ($company_id) { $upd[] = 'company_id = ?'; $params[] = $company_id; }
            $params[] = (int)$existing;
            db()->prepare("UPDATE users SET " . implode(', ', $upd) . " WHERE id = ?")
                ->execute($params);
        }
        return (int)$existing;
    }

    db()->prepare("
        INSERT INTO users (email, name, company_id) VALUES (?, ?, ?)
    ")->execute([$email, $name ?: $email, $company_id]);

    return (int)db()->lastInsertId();
}

/**
 * Check whether a user / email is allowed to take a test.
 * Returns ['allowed' => bool, 'reason' => string|null].
 *
 * Currently no hard lockout policy is enforced at the DB level;
 * extend this function when a retake-cooldown feature is added.
 */
function can_take_test(int $test_id, ?int $user_id, ?string $email): array {
    // No lockout logic configured — always allow
    return ['allowed' => true, 'reason' => null];
}

/**
 * Format a duration in seconds into a human-readable string.
 * e.g. 3661 → "1h 01m 01s"
 */
function format_duration(int $seconds): string {
    if ($seconds <= 0) return '0s';

    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;

    $parts = [];
    if ($h > 0) $parts[] = "{$h}h";
    if ($m > 0) $parts[] = ($h > 0 ? str_pad($m, 2, '0', STR_PAD_LEFT) : $m) . 'm';
    if ($s > 0 || empty($parts)) $parts[] = ($m > 0 || $h > 0 ? str_pad($s, 2, '0', STR_PAD_LEFT) : $s) . 's';

    return implode(' ', $parts);
}
