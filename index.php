<?php
require __DIR__ . '/lib.php';

$holder = current_holder();
$people = people();
$current = $holder['id'] ? $people[$holder['id']] : null;
// The matches the current holder has won in a row, newest first: the one they took the crown at,
// and any they've kept it at since.
$wins = [];
foreach (history(null) as $entry) {
    if ($entry['to'] !== $holder['id']) {
        break;
    }
    $wins[] = $entry;
}
// A single win is only worth showing if it was recorded with a game or players.
if (count($wins) === 1 && empty($wins[0]['game']) && empty($wins[0]['players'])) {
    $wins = [];
}
$next = future_matches()[0] ?? null;
// Who's logged in, for the corner link; visitors who never logged in don't get a session started for them.
if (isset($_COOKIE[session_name()])) {
    start_login_session();
}
$me = logged_in();

page_head('The Crown');
?>
<main class="stage">
    <p class="label">Current holder of the crown</p>
    <div class="holder" id="holder">
        <?php if ($current): ?>
            <div class="crown">👑</div>
            <a class="player-link" href="player.php?id=<?= e(urlencode($holder['id'])) ?>">
                <div class="avatar big"<?= avatar_style($current) . badge_attrs($holder['id']) ?>><?= e($current['icon']) ?></div>
                <h1><?= e($current['name']) ?></h1>
            </a>
            <p class="since" data-since="<?= e($holder['since']) ?>"></p>
            <?php if (count($wins) > 1): ?>
                <p class="label win-run-title">Won <?= count($wins) ?> in a row</p>
            <?php endif ?>
            <?php foreach ($wins as $win): ?>
                <p class="won<?= count($wins) > 1 ? ' win-run' : '' ?>">
                    <?php if (count($wins) > 1): ?>
                        <time class="win-date" datetime="<?= e($win['at']) ?>"><?= e(date('j M Y', strtotime($win['at']))) ?></time><br>
                    <?php endif ?>
                    <?php if (!empty($win['game'])): ?>
                        Won at <strong><?= game_link($win['game']) ?></strong><?= expansions_html($win) ?>
                        <?php if (!empty($win['players'])): ?><br>against<?php endif ?>
                    <?php elseif (!empty($win['players'])): ?>
                        Won against
                    <?php endif ?>
                    <?= implode(', ', array_map(fn($id) => player_link($id, false), $win['players'] ?? [])) ?>
                    <?php if (!empty($win['game']) || !empty($win['players'])): ?><br><?php endif ?>
                    📍 <?= e(entry_location($win)) ?>
                </p>
            <?php endforeach ?>
        <?php else: ?>
            <div class="avatar big empty">?</div>
            <h1>Nobody yet</h1>
        <?php endif ?>
    </div>

    <ul class="court">
        <?php foreach ($people as $id => $p): ?>
            <li class="<?= $id === $holder['id'] ? 'has-crown' : '' ?>">
                <a class="player-link" href="player.php?id=<?= e(urlencode($id)) ?>">
                    <span class="avatar"<?= avatar_style($p) . badge_attrs($id) ?>><?= e($p['icon']) ?></span>
                    <span class="name"><?= e($p['name']) ?></span>
                </a>
            </li>
        <?php endforeach ?>
    </ul>

    <?php if ($next): ?>
        <p class="won next-match">
            Next match <strong><time datetime="<?= e($next['at']) ?>"><?= e($next['at']) ?></time></strong>
            <?php if ($next['game']): ?><br>playing <strong><?= game_link($next['game']) ?></strong><?= expansions_html($next) ?><?php endif ?>
            <?php if ($next['players']): ?><br>with <?= implode(', ', array_map(fn($id) => player_link($id, false), $next['players'])) ?><?php endif ?>
            <br>📍 <?= e($next['location']) ?>
        </p>
    <?php endif ?>

    <nav class="home-links">
        <a href="history.php" class="show-all">Crown history</a>
        <a href="future.php" class="show-all">Future matches</a>
        <a href="stats.php" class="show-all">Stats</a>
        <a href="games.php" class="show-all">Game details</a>
    </nav>
</main>
<?php if ($me): ?>
    <div class="admin-link signed-in">
        <a href="<?= e(home_page($me)) ?>">Logged in as <?= e(trim($people[$me]['icon'] . ' ' . $people[$me]['name'])) ?></a>
        <span aria-hidden="true">·</span>
        <form method="post" action="login.php">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <button type="submit" name="logout" value="1" class="link">Log out</button>
        </form>
    </div>
<?php else: ?>
    <a class="admin-link" href="login.php">Log in</a>
<?php endif ?>

<script>
const shownId = <?= json_encode($holder['id']) ?>;

const since = document.querySelector('.since');
if (since && since.dataset.since) {
    since.textContent = 'since ' + new Date(since.dataset.since).toLocaleString();
}
document.querySelectorAll('.next-match time').forEach(t => { t.textContent = match_time(t.dateTime); });
document.querySelectorAll('.win-date').forEach(t => {
    t.textContent = new Date(t.dateTime).toLocaleDateString([], {weekday: 'short', day: 'numeric', month: 'short', year: 'numeric'});
});

// Pick up changes made from the admin page without a manual refresh.
async function poll() {
    try {
        const res = await fetch('api.php', {cache: 'no-store'});
        const data = await res.json();
        if (data.id !== shownId) location.reload();
    } catch (_) { /* offline: try again next tick */ }
}
setInterval(poll, 15000);
document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
</script>
</body>
</html>
