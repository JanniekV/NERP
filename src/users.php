<?php
/**
 * Users: create, change rank, (de)activate, change own password.
 * Every function checks the rules itself, so a page can never skip them.
 * Problems a user can fix are thrown as ValidationError and shown on the page.
 */

declare(strict_types=1);

const PASSWORD_MIN_LENGTH = 8;
const PASSWORD_MAX_BYTES  = 72; // bcrypt ignores everything after 72 bytes

function all_ranks(): array
{
    return db()->query('SELECT id, name, level FROM ranks ORDER BY level DESC')->fetchAll();
}

function list_users(): array
{
    return db()->query(
        'SELECT u.id, u.ingame_name, u.is_active, u.created_at,
                r.id AS rank_id, r.name AS rank_name, r.level AS rank_level
         FROM users u
         JOIN ranks r ON r.id = u.rank_id
         ORDER BY u.is_active DESC, r.level DESC, u.ingame_name'
    )->fetchAll();
}

/**
 * Ranks the actor may give to someone: only ranks below their own.
 */
function assignable_ranks(array $actor): array
{
    return array_values(array_filter(
        all_ranks(),
        fn (array $rank): bool => (int) $rank['level'] < (int) $actor['rank_level']
    ));
}

function validate_new_password(string $password, string $confirmation): void
{
    if (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        throw new ValidationError('The password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.');
    }
    if (strlen($password) > PASSWORD_MAX_BYTES) {
        throw new ValidationError('The password is too long (max ' . PASSWORD_MAX_BYTES . ' characters).');
    }
    if ($password !== $confirmation) {
        throw new ValidationError('The two passwords do not match.');
    }
}

/**
 * Trim and check an in-game name; it must be unique (except for the user being renamed).
 */
function clean_ingame_name(string $ingameName, int $exceptUserId = 0): string
{
    $ingameName = trim(preg_replace('/\s+/u', ' ', $ingameName) ?? '');
    if (mb_strlen($ingameName) < 2 || mb_strlen($ingameName) > 100) {
        throw new ValidationError('The in-game name must be between 2 and 100 characters.');
    }

    $exists = db()->prepare('SELECT 1 FROM users WHERE ingame_name = ? AND id <> ?');
    $exists->execute([$ingameName, $exceptUserId]);
    if ($exists->fetchColumn()) {
        throw new ValidationError('There is already an account with this in-game name.');
    }

    return $ingameName;
}

/**
 * Create a new account. New accounts are always Doctor. Senior Doctor and up.
 */
function create_user(array $actor, string $ingameName, string $password, string $confirmation): int
{
    if (!can('create_users', $actor)) {
        throw new ValidationError('Your rank cannot create accounts.');
    }

    $ingameName = clean_ingame_name($ingameName);
    validate_new_password($password, $confirmation);

    $stmt = db()->prepare(
        'INSERT INTO users (ingame_name, password_hash, rank_id, created_by)
         SELECT ?, ?, r.id, ? FROM ranks r WHERE r.level = ?'
    );
    $stmt->execute([$ingameName, password_hash($password, PASSWORD_DEFAULT), $actor['id'], RANK_DOCTOR]);

    return (int) db()->lastInsertId();
}

/**
 * Lock and read one user inside a transaction.
 */
function lock_user(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT u.id, u.ingame_name, u.is_active, u.rank_id, r.level AS rank_level, r.name AS rank_name
         FROM users u
         JOIN ranks r ON r.id = u.rank_id
         WHERE u.id = ?
         FOR UPDATE'
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        throw new ValidationError('This user does not exist.');
    }

    return $user;
}

/**
 * Promote or demote. Managing Doctor and up, only people below you,
 * only to a rank below your own. Logged in user_rank_changes.
 */
function change_user_rank(array $actor, int $targetId, int $newRankId): array
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $target = lock_user($targetId);

        $rank = $pdo->prepare('SELECT id, name, level FROM ranks WHERE id = ?');
        $rank->execute([$newRankId]);
        $newRank = $rank->fetch();
        if (!$newRank) {
            throw new ValidationError('This rank does not exist.');
        }

        if (!can_manage_rank($actor, (int) $target['rank_level'], (int) $newRank['level'])) {
            throw new ValidationError('You can only change the rank of people below you, to a rank below your own.');
        }
        if ((int) $target['rank_id'] === (int) $newRank['id']) {
            throw new ValidationError($target['ingame_name'] . ' already has this rank.');
        }

        $pdo->prepare('UPDATE users SET rank_id = ? WHERE id = ?')
            ->execute([$newRank['id'], $target['id']]);
        $pdo->prepare(
            'INSERT INTO user_rank_changes (user_id, old_rank_id, new_rank_id, changed_by) VALUES (?, ?, ?, ?)'
        )->execute([$target['id'], $target['rank_id'], $newRank['id'], $actor['id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['user' => $target['ingame_name'], 'old_rank' => $target['rank_name'], 'new_rank' => $newRank['name']];
}

/**
 * Deactivate or reactivate. Medical Director and up, only people below you.
 * Logged in user_status_changes.
 */
function set_user_active(array $actor, int $targetId, bool $active): string
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $target = lock_user($targetId);

        if (!can('deactivate_users', $actor)) {
            throw new ValidationError('Only the Medical Director and Medical Chief can (de)activate accounts.');
        }
        if (!can_deactivate_user($actor, (int) $target['rank_level'])) {
            throw new ValidationError('You can only (de)activate people with a lower rank than yours.');
        }
        if ((bool) $target['is_active'] === $active) {
            throw new ValidationError($target['ingame_name'] . ' is already ' . ($active ? 'active' : 'deactivated') . '.');
        }

        $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')
            ->execute([(int) $active, $target['id']]);
        if (!$active) {
            forget_all_logins((int) $target['id']);   // logged out everywhere
        }
        $pdo->prepare(
            'INSERT INTO user_status_changes (user_id, is_active, changed_by) VALUES (?, ?, ?)'
        )->execute([$target['id'], (int) $active, $actor['id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return $target['ingame_name'];
}

/**
 * One user with rank, for the user page.
 */
function find_user(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT u.id, u.ingame_name, u.is_active, u.created_at, u.rank_id,
                r.name AS rank_name, r.level AS rank_level, c.ingame_name AS created_by_name
         FROM users u
         JOIN ranks r ON r.id = u.rank_id
         LEFT JOIN users c ON c.id = u.created_by
         WHERE u.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * Rename a doctor. Managing Doctor and up, only people below you. Logged.
 */
function rename_user(array $actor, int $targetId, string $newName): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $target = lock_user($targetId);
        if (!can_edit_user($actor, (int) $target['rank_level'])) {
            throw new ValidationError('You can only rename people with a lower rank than yours.');
        }

        $newName = clean_ingame_name($newName, (int) $target['id']);
        if ($newName === $target['ingame_name']) {
            throw new ValidationError('This is already their name.');
        }

        $pdo->prepare('UPDATE users SET ingame_name = ? WHERE id = ?')->execute([$newName, $target['id']]);
        $pdo->prepare(
            "INSERT INTO user_account_changes (user_id, change_type, old_name, new_name, changed_by)
             VALUES (?, 'rename', ?, ?, ?)"
        )->execute([$target['id'], $target['ingame_name'], $newName, $actor['id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['old' => $target['ingame_name'], 'new' => $newName];
}

/**
 * A random temporary password that is easy to read out loud (no 0/O, 1/l/I).
 */
function generate_temporary_password(int $length = 12): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $password;
}

/**
 * Give a doctor a new temporary password. Managing Doctor and up, only people below you.
 * Returns the new password so it can be shown ONCE to the person who reset it. Logged.
 */
function reset_user_password(array $actor, int $targetId): array
{
    $password = generate_temporary_password();

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $target = lock_user($targetId);
        if (!can_edit_user($actor, (int) $target['rank_level'])) {
            throw new ValidationError('You can only reset the password of people with a lower rank than yours.');
        }

        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $target['id']]);
        $pdo->prepare(
            "INSERT INTO user_account_changes (user_id, change_type, changed_by) VALUES (?, 'password_reset', ?)"
        )->execute([$target['id'], $actor['id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['user' => $target['ingame_name'], 'password' => $password];
}

/**
 * Change your own password. Needs the current password.
 */
function change_own_password(array $user, string $current, string $new, string $confirmation): void
{
    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $hash = (string) $stmt->fetchColumn();

    if (!password_verify($current, $hash)) {
        throw new ValidationError('Your current password is wrong.');
    }
    validate_new_password($new, $confirmation);
    if ($new === $current) {
        throw new ValidationError('The new password must be different from the current one.');
    }

    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);

    // New session id after a password change.
    session_regenerate_id(true);
}
