<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$user = require_permission('create_users');
$canManage = can('manage_users', $user);         // change ranks: Managing Doctor+
$canDeactivate = can('deactivate_users', $user);  // (de)activate: Medical Director+

$formErrors = [];
$newName = '';

if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        switch ($action) {
            case 'create':
                $newName = (string) ($_POST['ingame_name'] ?? '');
                create_user($user, $newName, (string) ($_POST['password'] ?? ''), (string) ($_POST['password_confirmation'] ?? ''));
                flash('success', 'Account created', trim($newName) . ' can now log in as Doctor with the password you chose.');
                redirect('users.php');

            case 'change_rank':
                $result = change_user_rank($user, (int) ($_POST['user_id'] ?? 0), (int) ($_POST['rank_id'] ?? 0));
                flash('success', 'Rank changed', $result['user'] . ': ' . $result['old_rank'] . ' → ' . $result['new_rank'] . '.');
                redirect('users.php');

            case 'deactivate':
            case 'reactivate':
                $active = $action === 'reactivate';
                $name = set_user_active($user, (int) ($_POST['user_id'] ?? 0), $active);
                flash('success', $active ? 'Account reactivated' : 'Account deactivated', $name . ($active ? ' can log in again.' : ' can no longer log in.'));
                redirect('users.php');

            default:
                throw new ValidationError('Unknown action.');
        }
    } catch (ValidationError $e) {
        if ($action === 'create') {
            $formErrors[] = $e->getMessage();   // shown next to the form, input kept
        } else {
            flash('danger', 'Not changed', $e->getMessage());
            redirect('users.php');
        }
    }
}

$users = list_users();
$assignable = assignable_ranks($user);

view('header', ['pageTitle' => 'Users', 'user' => $user]);
?>
<h1>Users</h1>

<div class="sl-page-grid">
    <section class="sl-table-wrap" aria-labelledby="users-heading">
        <h2 id="users-heading" class="sl-visually-hidden">All users</h2>
        <table class="sl-table">
            <thead>
                <tr>
                    <th>In-game name</th>
                    <th>Rank</th>
                    <th>Status</th>
                    <th>Created</th>
                    <?php if ($canManage): ?><th>Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $row): ?>
                    <?php
                    $rankChangeable = $canManage && can_manage_rank($user, (int) $row['rank_level']);
                    $deactivatable = can_deactivate_user($user, (int) $row['rank_level']);
                    ?>
                    <tr>
                        <td><a href="<?= e(url('user.php?id=' . (int) $row['id'])) ?>"><?= e($row['ingame_name']) ?></a><?= (int) $row['id'] === (int) $user['id'] ? ' <span class="sl-muted">(you)</span>' : '' ?></td>
                        <td><?= e($row['rank_name']) ?></td>
                        <td>
                            <?php if ((int) $row['is_active']): ?>
                                <span class="sl-badge sl-badge--success">Active</span>
                            <?php else: ?>
                                <span class="sl-badge sl-badge--danger">Deactivated</span>
                            <?php endif; ?>
                        </td>
                        <td class="sl-small"><?= time_tag($row['created_at']) ?></td>
                        <?php if ($canManage): ?>
                            <td>
                                <?php if ($rankChangeable || $deactivatable): ?>
                                    <div class="sl-row sl-row--tight">
                                        <?php if ($rankChangeable): ?>
                                        <form method="post" class="sl-row sl-row--tight">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="change_rank">
                                            <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                            <label class="sl-visually-hidden" for="rank-<?= (int) $row['id'] ?>">New rank for <?= e($row['ingame_name']) ?></label>
                                            <select class="sl-select sl-select--sm" id="rank-<?= (int) $row['id'] ?>" name="rank_id">
                                                <?php foreach ($assignable as $rank): ?>
                                                    <option value="<?= (int) $rank['id'] ?>" <?= (int) $rank['id'] === (int) $row['rank_id'] ? 'selected' : '' ?>><?= e($rank['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="sl-btn sl-btn--sm" type="submit">Change rank</button>
                                        </form>
                                        <?php endif; ?>
                                        <?php if ($deactivatable): ?>
                                        <form method="post"
                                              onsubmit="return confirm('<?= (int) $row['is_active'] ? 'Deactivate' : 'Reactivate' ?> <?= e(addslashes($row['ingame_name'])) ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="user_id" value="<?= (int) $row['id'] ?>">
                                            <?php if ((int) $row['is_active']): ?>
                                                <input type="hidden" name="action" value="deactivate">
                                                <button class="sl-btn sl-btn--danger sl-btn--sm" type="submit">Deactivate</button>
                                            <?php else: ?>
                                                <input type="hidden" name="action" value="reactivate">
                                                <button class="sl-btn sl-btn--sm" type="submit">Reactivate</button>
                                            <?php endif; ?>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="sl-muted sl-small">—</span>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section class="sl-card" aria-labelledby="create-heading">
        <h2 id="create-heading" class="sl-card__title">New account</h2>
        <p class="sl-card__meta">New accounts always start as Doctor. Give the password to the new doctor yourself; they can change it under My account.</p>

        <?php foreach ($formErrors as $error): ?>
            <div class="sl-alert sl-alert--danger sl-flash" role="alert">
                <div><p class="sl-alert__title"><?= e($error) ?></p></div>
            </div>
        <?php endforeach; ?>

        <form method="post" class="sl-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="sl-field">
                <label class="sl-label" for="ingame_name">In-game name</label>
                <input class="sl-input" id="ingame_name" name="ingame_name" type="text" maxlength="100"
                       value="<?= e($newName) ?>" autocomplete="off" required>
            </div>
            <div class="sl-field">
                <label class="sl-label" for="password">Temporary password</label>
                <input class="sl-input" id="password" name="password" type="password"
                       minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required>
                <span class="sl-hint">At least <?= PASSWORD_MIN_LENGTH ?> characters.</span>
            </div>
            <div class="sl-field">
                <label class="sl-label" for="password_confirmation">Repeat password</label>
                <input class="sl-input" id="password_confirmation" name="password_confirmation" type="password"
                       minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required>
            </div>
            <button class="sl-btn sl-btn--primary" type="submit">Create account</button>
        </form>
    </section>
</div>
<?php view('footer'); ?>
