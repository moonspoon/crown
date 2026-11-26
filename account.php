<?php
require __DIR__ . '/lib.php';

start_login_session();
$id = logged_in();
if (!$id) {
    header('Location: login.php');
    exit;
}

$error = null;
$message = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired, please try again.';
    } elseif (isset($_POST['icon'], $_POST['colour'])) {
        // Always the logged-in person's own avatar, whatever the form says.
        try {
            clean_icon((string) $_POST['icon']);
            clean_colour((string) $_POST['colour']);
            set_icon($id, (string) $_POST['icon']);
            set_colour($id, (string) $_POST['colour']);
            $message = 'Saved.';
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['next_at'], $_POST['next_game'])) {
        // Only whoever holds the crown now picks the next match's game, and only for the match still shown as next.
        $next = future_matches()[0] ?? null;
        if (current_holder()['id'] !== $id) {
            $error = 'Only the crown holder can pick the next game.';
        } elseif (!$next || $next['at'] !== $_POST['next_at']) {
            $error = 'The next match has changed, please pick again.';
        } else {
            try {
                $expansions = set_future_game($next['at'], (string) $_POST['next_game'], array_map('strval', (array) ($_POST['expansions'] ?? [])));
                $message = $_POST['next_game'] === ''
                    ? 'Next game cleared.'
                    : 'Next match: ' . $_POST['next_game'] . ($expansions ? ' + ' . implode(', ', $expansions) : '') . '.';
            } catch (InvalidArgumentException $ex) {
                $error = $ex->getMessage();
            }
        }
    } elseif (isset($_POST['current_password'], $_POST['new_password'])) {
        if (!check_login($id, (string) $_POST['current_password'])) {
            $error = 'Your current password is wrong.';
        } else {
            try {
                set_password($id, (string) $_POST['new_password']);
                $message = 'Password changed.';
            } catch (InvalidArgumentException $ex) {
                $error = $ex->getMessage();
            }
        }
    }
}

$person = people()[$id];
$isHolder = current_holder()['id'] === $id;
$next = future_matches()[0] ?? null;
page_head('My Avatar');
?>
<main class="stage admin">
    <?php if ($isHolder): ?><div class="crown">👑</div><?php endif ?>
    <h1>Hi <?= e($person['name']) ?></h1>
    <?php if ($error): ?><p class="flash error"><?= e($error) ?></p><?php endif ?>
    <?php if ($message): ?><p class="flash ok"><?= e($message) ?></p><?php endif ?>

    <?php if ($isHolder && $next): ?>
        <h2 class="label stats-title">Pick the next game</h2>
        <p class="since">
            You hold the crown, so you choose what's played on
            <strong><time datetime="<?= e($next['at']) ?>"><?= e(date('D j M, H:i', strtotime($next['at']))) ?></time></strong>
            at <?= e($next['location']) ?>.
        </p>
        <form method="post" class="next-game">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="next_at" value="<?= e($next['at']) ?>">
            <div class="chips">
                <label>
                    <input type="radio" name="next_game" value="" <?= $next['game'] === null ? 'checked' : '' ?>>
                    <span>Not decided</span>
                </label>
                <?php foreach (games() as $game): ?>
                    <label>
                        <input type="radio" name="next_game" value="<?= e($game) ?>" <?= $game === $next['game'] ? 'checked' : '' ?>>
                        <span><?= e(game_label($game)) ?></span>
                    </label>
                <?php endforeach ?>
            </div>
            <?php expansion_picker($next['game'], $next['expansions'] ?? [], [], 'next_game') ?>
            <button type="submit" class="primary">Save game</button>
        </form>
    <?php endif ?>

    <h2 class="label stats-title">Your avatar</h2>
    <form method="post" class="icon-row">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <span class="avatar"<?= avatar_style($person) ?>><?= e($person['icon']) ?></span>
        <span class="icon-name"><?= e($person['name']) ?></span>
        <input name="icon" value="<?= e($person['icon']) ?>" required aria-label="Your icon">
        <input type="color" name="colour" value="<?= e($person['colour'] ?? DEFAULT_AVATAR_COLOUR) ?>" aria-label="Your background colour">
        <button type="submit">Save</button>
        <button type="button" class="link colour-reset">Default colour</button>
    </form>
    <p class="since game-note">Type or paste an emoji (on a phone, switch to the emoji keyboard), or a couple of letters. Pick a background colour, then Save.</p>

    <?php if ($id !== superuser()): ?>
        <h2 class="label stats-title">Change password</h2>
        <form method="post" class="login">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <label for="current_password">Current password</label>
            <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
            <label for="new_password">New password</label>
            <input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="<?= MIN_PASSWORD_LENGTH ?>" required>
            <button type="submit">Change password</button>
        </form>
    <?php else: ?>
        <a href="admin.php" class="show-all">Admin</a>
    <?php endif ?>

    <a href="player.php?id=<?= e(urlencode($id)) ?>" class="show-all">Your stats</a>
    <form method="post" action="login.php" class="logout">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <button type="submit" name="logout" value="1" class="link">Log out</button>
    </form>
</main>
<a class="admin-link" href="./">← Back to the crown</a>
<script>
    // Preview the colour on the avatar before saving.
    const row = document.querySelector('.icon-row');
    const avatar = row.querySelector('.avatar');
    const colour = row.querySelector('input[type="color"]');
    colour.addEventListener('input', () => { avatar.style.background = colour.value; });
    row.querySelector('.colour-reset').addEventListener('click', () => {
        colour.value = <?= json_encode(DEFAULT_AVATAR_COLOUR) ?>;
        avatar.style.background = '';
    });
</script>
</body>
</html>
