<?php
require __DIR__ . '/lib.php';

start_login_session();
// Only the superuser gets in; everyone else is sent to log in (or to their own page).
if (!is_superuser()) {
    header('Location: ' . (logged_in() ? 'account.php' : 'login.php'));
    exit;
}

$error = null;
$message = null;
// Person tapped in the picker, waiting for the game and players to be filled in.
$pending = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $error = 'Session expired, please try again.';
    } elseif (isset($_POST['password_for'], $_POST['new_password'])) {
        $id = (string) $_POST['password_for'];
        try {
            set_password($id, (string) $_POST['new_password']);
            $message = people()[$id]['name'] . "'s password set.";
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['icon_for'], $_POST['icon'])) {
        $id = (string) $_POST['icon_for'];
        try {
            // Check both before saving either, so a bad colour doesn't half-save the row.
            clean_icon((string) $_POST['icon']);
            if (isset($_POST['colour'])) {
                clean_colour((string) $_POST['colour']);
            }
            set_icon($id, (string) $_POST['icon']);
            if (isset($_POST['colour'])) {
                set_colour($id, (string) $_POST['colour']);
            }
            $message = people()[$id]['name'] . "'s details saved.";
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['add_location'])) {
        try {
            $message = add_location((string) $_POST['add_location']) . ' added.';
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['rename_location_from'], $_POST['rename_location_to'])) {
        $from = (string) $_POST['rename_location_from'];
        try {
            $to = rename_location($from, (string) $_POST['rename_location_to']);
            $message = $to === $from ? 'No change.' : "$from renamed to $to.";
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['default_location'])) {
        try {
            set_default_location((string) $_POST['default_location']);
            $message = 'New matches will default to ' . $_POST['default_location'] . '.';
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['delete_location'])) {
        try {
            delete_location((string) $_POST['delete_location']);
            $message = $_POST['delete_location'] . ' removed from the list.';
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['add_game'])) {
        try {
            $message = add_game((string) $_POST['add_game']) . ' added.';
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['rename_from'], $_POST['rename_to'])) {
        $from = (string) $_POST['rename_from'];
        try {
            // Check the icon and player numbers first, so a bad one doesn't leave the game half saved.
            $icon = trim((string) ($_POST['game_icon'] ?? ''));
            if ($icon !== '') {
                clean_icon($icon);
            }
            $hasPlayers = isset($_POST['min_players'], $_POST['max_players']);
            $range = $hasPlayers ? clean_game_players((string) $_POST['min_players'], (string) $_POST['max_players']) : null;
            $iconChanged = isset($_POST['game_icon']) && $icon !== (game_icons()[$from] ?? '');
            $playersChanged = $hasPlayers && $range != (game_players()[$from] ?? ['min' => null, 'max' => null]);
            $hasLinks = isset($_POST['has_links']);
            $links = $hasLinks ? clean_game_links((array) ($_POST['link_name'] ?? []), (array) ($_POST['link_url'] ?? [])) : null;
            $linksChanged = $hasLinks && $links !== (game_links()[$from] ?? []);
            $hasExpansions = isset($_POST['has_expansions']);
            $expansions = $hasExpansions ? clean_game_expansions((array) ($_POST['expansion'] ?? [])) : null;
            $expansionsChanged = $hasExpansions && $expansions !== (game_expansions()[$from] ?? []);
            $to = rename_game($from, (string) $_POST['rename_to']);
            if ($hasLinks) {
                set_game_links($to, $links);
            }
            if ($hasExpansions) {
                set_game_expansions($to, $expansions);
            }
            if (isset($_POST['game_icon'])) {
                set_game_icon($to, $icon);
            }
            if ($hasPlayers) {
                set_game_players($to, (string) $_POST['min_players'], (string) $_POST['max_players']);
            }
            $message = match (true) {
                $to !== $from => "$from renamed to $to.",
                $iconChanged || $playersChanged || $linksChanged || $expansionsChanged => "$to saved.",
                default => 'No change.',
            };
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['delete_game'])) {
        try {
            delete_game((string) $_POST['delete_game']);
            $message = $_POST['delete_game'] . ' removed from the list.';
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['add_entry'])) {
        $winner = (string) ($_POST['winner'] ?? '');
        try {
            $at = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', (string) ($_POST['at'] ?? ''));
            if (!$at) {
                throw new InvalidArgumentException('Enter when the match was played.');
            }
            $game = (string) ($_POST['game'] ?? '');
            $players = array_map('strval', (array) ($_POST['players'] ?? []));
            $location = (string) ($_POST['location'] ?? '');
            $expansions = array_map('strval', (array) ($_POST['expansions'] ?? []));
            // A match the crown wasn't at stake in: kept in the history, but not part of the crown's story or stats.
            $type = (string) ($_POST['type'] ?? 'crown');
            if ($type !== 'crown') {
                $typedGame = trim((string) ($_POST['other_game'] ?? ''));
                $converting = isset($_POST['edit_at'], $_POST['edit_to']);
                if ($converting && !find_history_entry((string) $_POST['edit_at'], (string) $_POST['edit_to'])) {
                    throw new InvalidArgumentException('That history entry no longer exists.');
                }
                save_other_match(isset($_POST['edit_other']) ? (string) $_POST['edit_other'] : null, $type, $at, $typedGame !== '' ? $typedGame : $game,
                    $players, array_map('strval', (array) ($_POST['winners'] ?? [])), $location, (string) ($_POST['note'] ?? ''), $typedGame !== '' ? [] : $expansions);
                // Only once it's safely saved as a non-crown match does it stop being a crown one.
                if ($converting) {
                    delete_history_entry((string) $_POST['edit_at'], (string) $_POST['edit_to']);
                }
                header('Location: admin.php?' . ($converting || isset($_POST['edit_other']) ? 'edited' : 'added') . '=other');
            } elseif (isset($_POST['edit_other'])) {
                if (!find_other_match((string) $_POST['edit_other'])) {
                    throw new InvalidArgumentException('That match no longer exists.');
                }
                add_history_entry($at, $winner, $game, $players, $location, $expansions);
                delete_other_match((string) $_POST['edit_other']);
                header('Location: admin.php?edited');
            } elseif (isset($_POST['edit_at'], $_POST['edit_to'])) {
                update_history_entry((string) $_POST['edit_at'], (string) $_POST['edit_to'], $at, $winner, $game, $players, $location, $expansions);
                header('Location: admin.php?edited');
            } elseif (isset($_POST['edit_future'])) {
                update_future_match((string) $_POST['edit_future'], $at, $game, $players, $location, $expansions);
                header('Location: admin.php?edited=future');
            } elseif ($at->getTimestamp() > time()) {
                // A date still to come arranges a match; it has no winner and stays out of the history.
                add_future_match($at, $game, $players, $location, $expansions);
                header('Location: admin.php?added=future');
            } else {
                add_history_entry($at, $winner, $game, $players, $location, $expansions);
                header('Location: admin.php?added');
            }
            exit;
        } catch (InvalidArgumentException $ex) {
            $error = $ex->getMessage();
        }
    } elseif (isset($_POST['delete_at'], $_POST['delete_to'])) {
        if (delete_history_entry((string) $_POST['delete_at'], (string) $_POST['delete_to'])) {
            $message = 'History entry deleted.';
        } else {
            $error = 'That history entry no longer exists.';
        }
    } elseif (isset($_POST['delete_other'])) {
        if (delete_other_match((string) $_POST['delete_other'])) {
            $message = 'Non-crown match deleted.';
        } else {
            $error = 'That match no longer exists.';
        }
    } elseif (isset($_POST['delete_future'])) {
        if (delete_future_match((string) $_POST['delete_future'])) {
            $message = 'Future match deleted.';
        } else {
            $error = 'That future match no longer exists.';
        }
    } elseif (isset($_POST['holder'])) {
        $id = (string) $_POST['holder'];
        if (!isset(people()[$id])) {
            $error = 'Unknown person.';
        } elseif (!isset($_POST['confirm'])) {
            $pending = $id;
        } else {
            try {
                $kept = current_holder()['id'] === $id;
                set_holder($id, (string) ($_POST['game'] ?? ''), array_map('strval', (array) ($_POST['players'] ?? [])), (string) ($_POST['location'] ?? ''),
                    array_map('strval', (array) ($_POST['expansions'] ?? [])));
                $message = $kept
                    ? people()[$id]['name'] . ' kept the crown.'
                    : 'Crown passed to ' . people()[$id]['name'] . '.';
            } catch (InvalidArgumentException $ex) {
                $error = $ex->getMessage();
                $pending = $id;
            }
        }
    }
}

if (isset($_GET['added']) && !$error) {
    $message = ['future' => 'Future match added.', 'other' => 'Non-crown match added.'][$_GET['added']] ?? 'History entry added.';
}
if (isset($_GET['edited']) && !$error) {
    $message = ['future' => 'Future match updated.', 'other' => 'Non-crown match updated.'][$_GET['edited']] ?? 'History entry updated.';
}

// The history entry or future match being edited with the add form, if any.
$editing = null;
if (isset($_GET['edit'], $_GET['to'])) {
    $editing = find_history_entry((string) $_GET['edit'], (string) $_GET['to']);
} elseif (isset($_GET['edit_other'])) {
    $editing = find_other_match((string) $_GET['edit_other']);
} elseif (isset($_GET['edit_future'])) {
    $editing = find_future_match((string) $_GET['edit_future']);
}
if ((isset($_GET['edit']) || isset($_GET['edit_other']) || isset($_GET['edit_future'])) && !$editing && !$error) {
    $error = 'That entry no longer exists.';
}

$holder = current_holder();
page_head('Crown Admin');
?>
<main class="stage admin">
    <h1>Crown admin</h1>

    <?php if ($error): ?><p class="flash error"><?= e($error) ?></p><?php endif ?>
    <?php if ($message): ?><p class="flash ok"><?= e($message) ?></p><?php endif ?>

        <?php if ((config()['admin_password'] ?? null) === 'change-me'): ?>
            <p class="flash error">You're still using the default password. Change it in config.local.php.</p>
        <?php endif ?>
        <?php if (isset($_GET['locations'])): ?>
            <h2 class="label stats-title">Locations</h2>
            <form method="post" class="game-add">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input name="add_location" placeholder="New location" maxlength="60" required aria-label="New location name">
                <button type="submit">Add</button>
            </form>
            <?php $counts = location_counts() ?>
            <div class="game-list">
                <?php foreach (locations() as $place): ?>
                    <?php $played = $counts[$place] ?? 0 ?>
                    <div class="game-row location-row">
                        <form method="post" class="game-rename">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="rename_location_from" value="<?= e($place) ?>">
                            <input name="rename_location_to" value="<?= e($place) ?>" maxlength="60" required aria-label="Name for <?= e($place) ?>">
                            <button type="submit">Save</button>
                        </form>
                        <span class="game-played"><?= $played ?>×</span>
                        <?php if ($place === default_location()): ?>
                            <span class="default-badge">Default</span>
                        <?php else: ?>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                                <input type="hidden" name="default_location" value="<?= e($place) ?>">
                                <button type="submit" class="link default-button">Make default</button>
                            </form>
                        <?php endif ?>
                        <form method="post" class="game-delete"
                              data-confirm="Are you sure you want to remove <?= e($place) ?> from the list?<?= $played ? ' Its ' . $played . ' past ' . ($played === 1 ? 'match stays' : 'matches stay') . ' in the history.' : '' ?>">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="delete_location" value="<?= e($place) ?>">
                            <button type="submit" class="link">Delete</button>
                        </form>
                    </div>
                <?php endforeach ?>
            </div>
            <p class="since game-note">Renaming a location also renames it in the history. × is how many recorded matches were played there. The default is preselected for new matches.</p>
            <a href="admin.php" class="show-all">← Back to admin</a>
            <script>
                document.querySelectorAll('.game-delete').forEach(form => {
                    form.addEventListener('submit', ev => {
                        if (!confirm(form.dataset.confirm)) ev.preventDefault();
                    });
                });
            </script>
        <?php elseif (isset($_GET['icons'])): ?>
            <h2 class="label stats-title">Player details</h2>
            <div class="game-list">
                <?php foreach (people() as $id => $p): ?>
                    <form method="post" class="icon-row">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="icon_for" value="<?= e($id) ?>">
                        <span class="avatar"<?= avatar_style($p) ?>><?= e($p['icon']) ?></span>
                        <span class="icon-name"><?= e($p['name']) ?></span>
                        <input name="icon" value="<?= e($p['icon']) ?>" required aria-label="Icon for <?= e($p['name']) ?>">
                        <input type="color" name="colour" value="<?= e($p['colour'] ?? DEFAULT_AVATAR_COLOUR) ?>"
                               aria-label="Background colour for <?= e($p['name']) ?>">
                        <button type="submit">Save</button>
                        <button type="button" class="link colour-reset">Default colour</button>
                    </form>
                <?php endforeach ?>
            </div>
            <p class="since game-note">Type or paste an emoji (on a phone, switch to the emoji keyboard), or a couple of letters. Pick a background colour for the avatar, then Save.</p>

            <h2 class="label stats-title">Logins</h2>
            <div class="game-list">
                <?php foreach (people() as $id => $p): ?>
                    <?php if ($id === superuser()) continue ?>
                    <form method="post" class="password-row">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="password_for" value="<?= e($id) ?>">
                        <span class="icon-name"><?= e($p['name']) ?></span>
                        <span class="game-played"><?= has_password($id) ? 'Can log in' : 'No password yet' ?></span>
                        <input type="password" name="new_password" minlength="<?= MIN_PASSWORD_LENGTH ?>" required autocomplete="new-password"
                               placeholder="<?= has_password($id) ? 'New password' : 'Password' ?>" aria-label="Password for <?= e($p['name']) ?>">
                        <button type="submit">Set</button>
                    </form>
                <?php endforeach ?>
            </div>
            <p class="since game-note">Each player logs in on the Log in page to change their own icon and colour, and can change the password you give them. Your own login is the admin password in config.local.php.</p>
            <a href="admin.php" class="show-all">← Back to admin</a>
            <script>
                // Preview the colour on the avatar before saving.
                document.querySelectorAll('.icon-row').forEach(row => {
                    const avatar = row.querySelector('.avatar');
                    const colour = row.querySelector('input[type="color"]');
                    colour.addEventListener('input', () => { avatar.style.background = colour.value; });
                    row.querySelector('.colour-reset').addEventListener('click', () => {
                        colour.value = <?= json_encode(DEFAULT_AVATAR_COLOUR) ?>;
                        avatar.style.background = '';
                    });
                });
            </script>
        <?php elseif (isset($_GET['games'])): ?>
            <h2 class="label stats-title">Games</h2>
            <form method="post" class="game-add">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input name="add_game" placeholder="New game" maxlength="60" required aria-label="New game name">
                <button type="submit">Add</button>
            </form>
            <?php $counts = game_counts() ?>
            <div class="game-list">
                <?php foreach (games() as $game): ?>
                    <?php $played = $counts[$game] ?? 0 ?>
                    <div class="game-row">
                        <form method="post" class="game-rename">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="rename_from" value="<?= e($game) ?>">
                            <input name="game_icon" class="game-icon" value="<?= e(game_icons()[$game] ?? '') ?>" placeholder="🎲"
                                   aria-label="Icon for <?= e($game) ?>">
                            <input name="rename_to" value="<?= e($game) ?>" maxlength="60" required aria-label="Name for <?= e($game) ?>">
                            <button type="submit">Save</button>
                            <?php $range = game_players()[$game] ?? [] ?>
                            <span class="game-players">
                                Players
                                <input type="number" name="min_players" min="1" max="20" value="<?= e((string) ($range['min'] ?? '')) ?>"
                                       placeholder="min" aria-label="Minimum players for <?= e($game) ?>">
                                to
                                <input type="number" name="max_players" min="1" max="20" value="<?= e((string) ($range['max'] ?? '')) ?>"
                                       placeholder="max" aria-label="Maximum players for <?= e($game) ?>">
                            </span>
                            <?php $links = game_links()[$game] ?? [] ?>
                            <details class="game-sub-edit">
                                <summary>Links<?= $links ? ' (' . count($links) . ')' : '' ?></summary>
                                <input type="hidden" name="has_links" value="1">
                                <?php foreach ([...$links, ['name' => '', 'url' => '']] as $link): ?>
                                    <span class="game-sub-row game-link-row">
                                        <input name="link_name[]" value="<?= e($link['name']) ?>" maxlength="60" placeholder="Name"
                                               aria-label="Link name for <?= e($game) ?>">
                                        <input name="link_url[]" inputmode="url" value="<?= e($link['url']) ?>" maxlength="500" placeholder="https://…"
                                               aria-label="Link web address for <?= e($game) ?>">
                                        <button type="button" class="link row-remove" aria-label="Remove link">×</button>
                                    </span>
                                <?php endforeach ?>
                                <button type="button" class="link row-add">+ Add link</button>
                            </details>
                            <?php $expansions = game_expansions()[$game] ?? [] ?>
                            <details class="game-sub-edit">
                                <summary>Expansions<?= $expansions ? ' (' . count($expansions) . ')' : '' ?></summary>
                                <input type="hidden" name="has_expansions" value="1">
                                <?php foreach ([...$expansions, ''] as $expansion): ?>
                                    <span class="game-sub-row game-expansion-row">
                                        <input name="expansion[]" value="<?= e($expansion) ?>" maxlength="80" placeholder="Expansion name"
                                               aria-label="Expansion for <?= e($game) ?>">
                                        <button type="button" class="link row-remove" aria-label="Remove expansion">×</button>
                                    </span>
                                <?php endforeach ?>
                                <button type="button" class="link row-add">+ Add expansion</button>
                            </details>
                        </form>
                        <span class="game-played"><?= $played ?>×</span>
                        <form method="post" class="game-delete"
                              data-confirm="Are you sure you want to remove <?= e($game) ?> from the list?<?= $played ? ' Its ' . $played . ' past ' . ($played === 1 ? 'match stays' : 'matches stay') . ' in the history.' : '' ?>">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="delete_game" value="<?= e($game) ?>">
                            <button type="submit" class="link">Delete</button>
                        </form>
                    </div>
                <?php endforeach ?>
            </div>
            <p class="since game-note">The first box is the game's icon: an emoji, or leave it empty for none. Players is the minimum and maximum who can play; leave either empty if not known. Renaming a game also renames it in the history. Links (rules, reviews, videos…) and expansions show on the game's page; × removes one, then Save. × is how many recorded matches it has.</p>
            <a href="admin.php" class="show-all">← Back to admin</a>
            <script>
                document.querySelectorAll('.game-sub-edit').forEach(box => {
                    const add = box.querySelector('.row-add');
                    add.addEventListener('click', () => {
                        const row = box.querySelector('.game-sub-row').cloneNode(true);
                        row.querySelectorAll('input').forEach(input => input.value = '');
                        add.before(row);
                        row.querySelector('input').focus();
                    });
                    box.addEventListener('click', ev => {
                        const remove = ev.target.closest('.row-remove');
                        if (!remove) return;
                        const row = remove.closest('.game-sub-row');
                        // Keep one row to type into; clearing it removes the item just the same.
                        if (box.querySelectorAll('.game-sub-row').length > 1) row.remove();
                        else row.querySelectorAll('input').forEach(input => input.value = '');
                    });
                });
                document.querySelectorAll('.game-delete').forEach(form => {
                    form.addEventListener('submit', ev => {
                        if (!confirm(form.dataset.confirm)) ev.preventDefault();
                    });
                });
            </script>
        <?php elseif (isset($_GET['add']) || $editing): ?>
            <?php
            // Keep the admin's choices after a validation error; otherwise start from the entry being
            // edited, or with everyone playing for a new match.
            $isFuture = isset($_GET['edit_future']);
            $isOther = $editing && isset($editing['type']);
            $chosenType = $_POST['type'] ?? ($editing['type'] ?? 'crown');
            $chosenWinners = isset($_POST['add_entry']) ? (array) ($_POST['winners'] ?? []) : ($editing['winners'] ?? []);
            // From the Future matches list, start a week ahead at the usual 7:45pm so the form opens for a future match.
            $chosenAt = $_POST['at'] ?? ($editing
                ? date('Y-m-d\TH:i', strtotime($editing['at']))
                : date('Y-m-d\TH:i', isset($_GET['future']) ? strtotime('+1 week 19:45') : time()));
            $chosenWinner = $_POST['winner'] ?? ($editing['to'] ?? ($editing['winners'][0] ?? null));
            $chosenGame = $_POST['game'] ?? ($editing['game'] ?? null);
            // A non-crown match's game might not be in the list, in which case it goes in the box to type it.
            $typedGame = $_POST['other_game'] ?? ($isOther && !in_array($chosenGame, [null, ...games()], true) ? $chosenGame : '');
            if ($typedGame !== '') {
                $chosenGame = null;
            }
            $chosenExpansions = isset($_POST['add_entry']) ? (array) ($_POST['expansions'] ?? []) : ($editing['expansions'] ?? []);
            $chosenPlayers = isset($_POST['add_entry'])
                ? (array) ($_POST['players'] ?? [])
                : ($editing ? array_merge($isFuture || $isOther ? [] : [$editing['to']], $editing['players'] ?? []) : array_keys(people()));
            ?>
            <form method="post" class="confirm add-entry">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <?php if ($editing && $isFuture): ?>
                    <input type="hidden" name="edit_future" value="<?= e($editing['at']) ?>">
                <?php elseif ($isOther): ?>
                    <input type="hidden" name="edit_other" value="<?= e($editing['id']) ?>">
                <?php elseif ($editing): ?>
                    <input type="hidden" name="edit_at" value="<?= e($editing['at']) ?>">
                    <input type="hidden" name="edit_to" value="<?= e($editing['to']) ?>">
                <?php endif ?>
                <h2 class="label"><?= $editing ? 'Edit match' : 'Add a match' ?></h2>

                <fieldset>
                    <legend class="label">When</legend>
                    <input type="datetime-local" name="at" value="<?= e($chosenAt) ?>" required>
                    <p class="since future-note" hidden>A future date arranges the match: it shows as the next match, not in the history or stats.</p>
                </fieldset>

                <?php if (!$isFuture): ?>
                    <fieldset class="type-field">
                        <legend class="label">Type of match</legend>
                        <div class="chips">
                            <?php foreach (['crown' => '👑 Crown match'] + OTHER_MATCH_TYPES as $type => $label): ?>
                                <label>
                                    <input type="radio" name="type" value="<?= e($type) ?>" <?= $type === $chosenType ? 'checked' : '' ?>>
                                    <span><?= e($label) ?></span>
                                </label>
                            <?php endforeach ?>
                        </div>
                        <p class="since other-note" hidden>The crown isn't at stake: it shows in the history, but doesn't count in any stats.</p>
                    </fieldset>
                <?php endif ?>

                <?php location_picker($_POST['location'] ?? ($editing ? entry_location($editing) : null)) ?>

                <fieldset class="winner-field">
                    <legend class="label">Who won</legend>
                    <div class="chips">
                        <?php foreach (people() as $id => $p): ?>
                            <label>
                                <input type="radio" name="winner" value="<?= e($id) ?>" required
                                    <?= $id === $chosenWinner ? 'checked' : '' ?>>
                                <span><?= e($p['icon']) ?> <?= e($p['name']) ?></span>
                            </label>
                        <?php endforeach ?>
                    </div>
                </fieldset>

                <fieldset class="winners-field" hidden disabled>
                    <legend class="label">Who won <span class="optional">(optional, more than one for a draw or a team)</span></legend>
                    <div class="chips">
                        <?php foreach (people() as $id => $p): ?>
                            <label>
                                <input type="checkbox" name="winners[]" value="<?= e($id) ?>"
                                    <?= in_array($id, $chosenWinners, true) ? 'checked' : '' ?>>
                                <span><?= e($p['icon']) ?> <?= e($p['name']) ?></span>
                            </label>
                        <?php endforeach ?>
                    </div>
                </fieldset>

                <fieldset>
                    <legend class="label" data-other="Game" data-past="Game won" data-future="Game">Game won</legend>
                    <div class="chips">
                        <label>
                            <input type="radio" name="game" value="" <?= in_array($chosenGame, [null, ''], true) ? 'checked' : '' ?>>
                            <span data-past="Unknown" data-future="Not decided">Unknown</span>
                        </label>
                        <?php foreach (games() as $game): ?>
                            <label>
                                <input type="radio" name="game" value="<?= e($game) ?>"
                                    <?= $game === $chosenGame ? 'checked' : '' ?>>
                                <span><?= e(game_label($game)) ?></span>
                            </label>
                        <?php endforeach ?>
                    </div>
                </fieldset>

                <fieldset class="other-game-field" hidden disabled>
                    <legend class="label">Or a game not in the list</legend>
                    <input type="text" name="other_game" value="<?= e($typedGame) ?>" maxlength="60" list="unlisted-games" placeholder="Game name" aria-label="Game not in the list">
                    <datalist id="unlisted-games">
                        <?php foreach (unlisted_games() as $game): ?><option value="<?= e($game) ?>"></option><?php endforeach ?>
                    </datalist>
                </fieldset>

                <?php
                // An expansion since removed from the game's list is still offered on the match it was played in.
                expansion_picker($chosenGame, $chosenExpansions, $editing && !empty($editing['game']) ? [$editing['game'] => $editing['expansions'] ?? []] : []);
                ?>

                <fieldset>
                    <legend class="label" data-past="Who played" data-future="Who's playing">Who played</legend>
                    <div class="chips">
                        <?php foreach (people() as $id => $p): ?>
                            <label>
                                <input type="checkbox" name="players[]" value="<?= e($id) ?>"
                                    <?= in_array($id, $chosenPlayers, true) ? 'checked' : '' ?>>
                                <span><?= e($p['icon']) ?> <?= e($p['name']) ?></span>
                            </label>
                        <?php endforeach ?>
                    </div>
                </fieldset>

                <fieldset class="note-field" hidden disabled>
                    <legend class="label">Note <span class="optional">(optional)</span></legend>
                    <input type="text" name="note" value="<?= e($_POST['note'] ?? ($editing['note'] ?? '')) ?>" maxlength="200" aria-label="Note">
                </fieldset>

                <?php if ($editing): ?>
                    <button type="submit" name="add_entry" value="1" class="primary">Save changes</button>
                <?php else: ?>
                    <button type="submit" name="add_entry" value="1" class="primary" data-past="Add to history" data-future="Add future match">Add to history</button>
                <?php endif ?>
                <a href="admin.php" class="cancel">Cancel</a>
            </form>
            <script>
                // A future date has no winner yet, so hide that question and reword the rest.
                const addForm = document.querySelector('.add-entry');
                // Nor does a match that isn't for the crown need one, but it can have several.
                const show = (selector, shown) => {
                    const field = addForm.querySelector(selector);
                    field.hidden = !shown;
                    field.disabled = !shown; // so it isn't sent
                };
                const updateForFuture = () => {
                    const future = new Date(addForm.at.value) > new Date();
                    const typeField = addForm.querySelector('.type-field');
                    const other = !future && !!typeField && typeField.querySelector(':checked').value !== 'crown';
                    if (typeField) {
                        show('.type-field', !future);
                        addForm.querySelector('.other-note').hidden = !other;
                    }
                    show('.winners-field', other);
                    show('.other-game-field', other);
                    show('.note-field', other);
                    addForm.querySelector('.winner-field').hidden = future || other;
                    addForm.querySelectorAll('input[name="winner"]').forEach(r => { r.required = !future && !other; });
                    addForm.querySelector('.future-note').hidden = !future;
                    addForm.querySelectorAll('[data-future]').forEach(el => {
                        el.textContent = future ? el.dataset.future : (other && el.dataset.other) || el.dataset.past;
                    });
                };
                addForm.at.addEventListener('input', updateForFuture);
                addForm.querySelectorAll('input[name="type"]').forEach(r => r.addEventListener('change', updateForFuture));
                // Picking a listed game clears a typed one, and typing one unpicks the listed one.
                const typedGame = addForm.elements.other_game;
                addForm.querySelectorAll('input[name="game"]').forEach(r => r.addEventListener('change', () => { typedGame.value = ''; }));
                typedGame.addEventListener('input', () => {
                    const none = addForm.querySelector('input[name="game"][value=""]');
                    if (typedGame.value && !none.checked) {
                        const typed = typedGame.value;
                        none.click();
                        typedGame.value = typed;
                    }
                });
                updateForFuture();
            </script>
        <?php elseif ($pending): ?>
            <?php
            // Keep the admin's choices after a validation error; otherwise start from today's future match
            // if one was arranged, or else assume the old holder played.
            $today = array_values(array_filter(future_matches(), fn($m) => substr($m['at'], 0, 10) === date('Y-m-d')))[0] ?? null;
            $chosenGame = $_POST['game'] ?? ($today['game'] ?? null);
            $chosenExpansions = isset($_POST['confirm']) ? (array) ($_POST['expansions'] ?? []) : ($today['expansions'] ?? []);
            $chosenPlayers = isset($_POST['confirm'])
                ? (array) ($_POST['players'] ?? [])
                : (($today['players'] ?? []) ?: array_filter([$holder['id']]));
            $chosenLocation = $_POST['location'] ?? ($today['location'] ?? null);
            ?>
            <form method="post" class="confirm">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="holder" value="<?= e($pending) ?>">
                <?php $keeping = $pending === $holder['id'] ?>
                <p class="label"><?= $keeping ? 'Crown stays with' : 'Crown goes to' ?></p>
                <span class="avatar"<?= avatar_style(people()[$pending]) ?>><?= e(people()[$pending]['icon']) ?></span>
                <h2><?= e(people()[$pending]['name']) ?></h2>

                <?php location_picker($chosenLocation) ?>

                <fieldset>
                    <legend class="label">Game won</legend>
                    <div class="chips">
                        <?php foreach (games() as $game): ?>
                            <label>
                                <input type="radio" name="game" value="<?= e($game) ?>" required
                                    <?= $game === $chosenGame ? 'checked' : '' ?>>
                                <span><?= e(game_label($game)) ?></span>
                            </label>
                        <?php endforeach ?>
                    </div>
                </fieldset>

                <?php expansion_picker($chosenGame, $chosenExpansions) ?>

                <fieldset>
                    <legend class="label">Who else played</legend>
                    <div class="chips">
                        <?php foreach (people() as $id => $p): ?>
                            <?php if ($id === $pending) continue ?>
                            <label>
                                <input type="checkbox" name="players[]" value="<?= e($id) ?>"
                                    <?= in_array($id, $chosenPlayers, true) ? 'checked' : '' ?>>
                                <span><?= e($p['icon']) ?> <?= e($p['name']) ?></span>
                            </label>
                        <?php endforeach ?>
                    </div>
                </fieldset>

                <button type="submit" name="confirm" value="1" class="primary"><?= $keeping ? 'Keep the crown' : 'Pass the crown' ?></button>
                <a href="admin.php" class="cancel">Cancel</a>
            </form>
            <script>
                // The server also rejects this, but don't let the button be pressed until someone is ticked.
                const confirmForm = document.querySelector('.confirm');
                const passButton = confirmForm.querySelector('button.primary');
                const updatePassButton = () => {
                    passButton.disabled = !confirmForm.querySelector('input[name="players[]"]:checked');
                };
                confirmForm.addEventListener('change', updatePassButton);
                updatePassButton();
            </script>
        <?php else: ?>
        <p class="label">Tap who has the crown</p>
        <form method="post" class="picker">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <?php foreach (people() as $id => $p): ?>
                <button type="submit" name="holder" value="<?= e($id) ?>"
                        class="<?= $id === $holder['id'] ? 'has-crown' : '' ?>">
                    <span class="avatar"<?= avatar_style($p) ?>><?= e($p['icon']) ?></span>
                    <span class="name"><?= e($p['name']) ?></span>
                </button>
            <?php endforeach ?>
        </form>
        <nav class="home-links">
            <a href="admin.php?games" class="show-all">Manage games</a>
            <a href="admin.php?locations" class="show-all">Locations</a>
            <a href="admin.php?icons" class="show-all">Player details</a>
        </nav>
        <h2 class="label history-title">Future matches</h2>
        <a href="admin.php?add&amp;future" class="show-all add-entry-link">+ Add an entry</a>
        <?php future_list(future_matches(), $_SESSION['csrf']) ?>
        <h2 class="label history-title">History</h2>
        <a href="admin.php?add" class="show-all add-entry-link">+ Add an entry</a>
        <?php
        // Show the latest changes unless ?all is set; fetch one extra to know if there are more.
        $historyLimit = 50;
        $showAll = isset($_GET['all']);
        $history = full_history($showAll ? null : $historyLimit + 1);
        $hasMore = !$showAll && count($history) > $historyLimit;
        $history = $hasMore ? array_slice($history, 0, $historyLimit) : $history;
        ?>
        <?php history_list($history, $_SESSION['csrf']) ?>
        <?php if ($hasMore): ?>
            <a href="admin.php?all" class="show-all">Show all</a>
        <?php elseif ($showAll): ?>
            <a href="admin.php" class="show-all">Show latest only</a>
        <?php endif ?>
        <?php endif ?>

        <form method="post" action="login.php" class="logout">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <button type="submit" name="logout" value="1" class="link">Log out</button>
        </form>
</main>
<a class="admin-link" href="./">← Back to the crown</a>
</body>
</html>
