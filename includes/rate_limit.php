
<?php

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_WINDOW_MINUTES = 15;
const LOGIN_BLOCK_MINUTES = 15;

function loginRateLimitKey(string $value): string
{
    return hash('sha256', strtolower(trim($value)));
}

function isLoginBlocked(
    mysqli $conn,
    string $accountType,
    string $username
): bool {
    $usernameKey = loginRateLimitKey($username);

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ipKey = hash('sha256', $ip);

    $stmt = $conn->prepare(
        "SELECT blocked_until
         FROM login_attempt_limits
         WHERE account_type = ?
           AND username_key = ?
           AND ip_key = ?
           AND blocked_until > UTC_TIMESTAMP()"
    );

    $stmt->bind_param(
        "sss",
        $accountType,
        $usernameKey,
        $ipKey
    );

    $stmt->execute();
    $result = $stmt->get_result();

    $blocked = $result->num_rows > 0;

    $stmt->close();

    return $blocked;
}

function recordFailedLogin(
    mysqli $conn,
    string $accountType,
    string $username
): void {
    $usernameKey = loginRateLimitKey($username);

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ipKey = hash('sha256', $ip);

    $stmt = $conn->prepare(
        "INSERT INTO login_attempt_limits (
            account_type,
            username_key,
            ip_key,
            failed_attempts,
            first_attempt_at,
            last_attempt_at,
            blocked_until
        )
        VALUES (?, ?, ?, 1, UTC_TIMESTAMP(),
                UTC_TIMESTAMP(), NULL)
        ON DUPLICATE KEY UPDATE
            blocked_until = CASE
                WHEN first_attempt_at <
                     DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
                    THEN NULL
                WHEN failed_attempts + 1 >= 5
                    THEN DATE_ADD(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)
                ELSE blocked_until
            END,
            failed_attempts = CASE
                WHEN first_attempt_at <
                     DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
                    THEN 1
                ELSE failed_attempts + 1
            END,
            first_attempt_at = CASE
                WHEN first_attempt_at <
                     DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
                    THEN UTC_TIMESTAMP()
                ELSE first_attempt_at
            END,
            last_attempt_at = UTC_TIMESTAMP()"
    );

    $stmt->bind_param(
        "sss",
        $accountType,
        $usernameKey,
        $ipKey
    );

    $stmt->execute();
    $stmt->close();
}

function clearFailedLogins(
    mysqli $conn,
    string $accountType,
    string $username
): void {
    $usernameKey = loginRateLimitKey($username);

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ipKey = hash('sha256', $ip);

    $stmt = $conn->prepare(
        "DELETE FROM login_attempt_limits
         WHERE account_type = ?
           AND username_key = ?
           AND ip_key = ?"
    );

    $stmt->bind_param(
        "sss",
        $accountType,
        $usernameKey,
        $ipKey
    );

    $stmt->execute();
    $stmt->close();
}


function getLoginBlockRemainingSeconds(
    mysqli $conn,
    string $accountType,
    string $username
): int {
    $usernameKey = loginRateLimitKey($username);

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $ipKey = hash('sha256', $ip);

    $stmt = $conn->prepare(
        "SELECT GREATEST(
            0,
            TIMESTAMPDIFF(
                SECOND,
                UTC_TIMESTAMP(),
                blocked_until
            )
        ) AS remaining_seconds
        FROM login_attempt_limits
        WHERE account_type = ?
          AND username_key = ?
          AND ip_key = ?
          AND blocked_until > UTC_TIMESTAMP()
        LIMIT 1"
    );

    $stmt->bind_param(
        "sss",
        $accountType,
        $usernameKey,
        $ipKey
    );

    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $stmt->close();

    return (int) ($row['remaining_seconds'] ?? 0);
}