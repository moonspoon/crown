<?php
require __DIR__ . '/lib.php';

// Oldest first, so each change lasts until the next one (the last until now).
$changes = array_reverse(history(null));
$hasPrePandemic = $changes && is_pre_pandemic($changes[0]);
if (!include_pre_pandemic()) {
    $changes = array_values(array_filter($changes, fn($c) => !is_pre_pandemic($c)));
}
$now = time();

// When each person last stopped holding the crown; the current holder's spell ends now.
// Worked out over every match whatever year is picked, as it is about today.
$lastHeldUntil = array_fill_keys(array_keys(people()), null);
foreach ($changes as $i => $c) {
    if (array_key_exists($c['to'], $lastHeldUntil)) {
        $lastHeldUntil[$c['to']] = isset($changes[$i + 1]) ? strtotime($changes[$i + 1]['at']) : $now;
    }
}
$holderId = $changes ? end($changes)['to'] : null;

// When each game was last played, longest ago first (also about today, so over every match).
$gameLastPlayed = [];
$gameLastExpansions = [];
foreach ($changes as $c) {
    if (!empty($c['game'])) {
        $gameLastPlayed[$c['game']] = strtotime($c['at']);
        $gameLastExpansions[$c['game']] = expansions_text($c);
    }
}
asort($gameLastPlayed);

// The year filter: newest year first; anything else (or nothing) means all years.
$years = array_values(array_unique(array_map(fn($c) => (int) date('Y', strtotime($c['at'])), $changes)));
rsort($years);
$year = in_array((int) ($_GET['year'] ?? 0), $years, true) ? (int) $_GET['year'] : null;
// A past year's charts stop at the end of that year rather than now.
$pastYear = $year !== null && $year < (int) date('Y', $now);

// $timeline is $changes plus, for a year, whoever held the crown going into it from 1 January,
// so time-based charts count only time within the year. That carried-in entry is not a match.
$timeline = $changes;
if ($year !== null) {
    $yearStart = strtotime("$year-01-01 00:00:00");
    $yearEnd = strtotime(($year + 1) . '-01-01 00:00:00');
    $before = array_filter($changes, fn($c) => strtotime($c['at']) < $yearStart);
    $changes = array_values(array_filter($changes, fn($c) => (int) date('Y', strtotime($c['at'])) === $year));
    $timeline = $changes;
    if ($before) {
        array_unshift($timeline, ['at' => date('c', $yearStart), 'to' => end($before)['to'], 'carried' => true]);
    }
    if ($pastYear) {
        $now = $yearEnd - 1;
    }
}

$heldFor = array_fill_keys(array_keys(people()), 0);
foreach ($timeline as $i => $c) {
    $start = strtotime($c['at']);
    $end = isset($timeline[$i + 1]) ? strtotime($timeline[$i + 1]['at']) : $now;
    if (isset($heldFor[$c['to']])) {
        $heldFor[$c['to']] += max(0, $end - $start);
    }
}
$totalHeld = array_sum($heldFor);
arsort($heldFor);

// Each person's longest unbroken spell with the crown; matches they kept it at don't break a spell.
// The same spells give each person's most matches won in a row (keeping the crown counts as a win).
$longestReign = array_fill_keys(array_keys(people()), null);
$longestStreak = array_fill_keys(array_keys(people()), null);
$reignStart = null;
$reignWins = 0;
$streakStart = null;
foreach ($timeline as $i => $c) {
    $reignStart ??= strtotime($c['at']);
    if (empty($c['carried'])) {
        $streakStart ??= strtotime($c['at']);
        $reignWins++;
    }
    $next = $timeline[$i + 1] ?? null;
    if ($next && $next['to'] === $c['to']) {
        continue;
    }
    $reignEnd = $next ? strtotime($next['at']) : $now;
    $length = $reignEnd - $reignStart;
    if (isset(people()[$c['to']])) {
        if ($length > ($longestReign[$c['to']]['length'] ?? -1)) {
            $longestReign[$c['to']] = ['length' => $length, 'from' => $reignStart, 'to' => $reignEnd, 'ongoing' => !$next && !$pastYear];
        }
        if ($reignWins > ($longestStreak[$c['to']]['wins'] ?? 0)) {
            $longestStreak[$c['to']] = ['wins' => $reignWins, 'from' => $streakStart, 'last' => strtotime($c['at']), 'ongoing' => !$next && !$pastYear];
        }
    }
    $reignStart = null;
    $streakStart = null;
    $reignWins = 0;
}
uasort($longestReign, fn($a, $b) => ($b['length'] ?? -1) <=> ($a['length'] ?? -1));
$maxReign = max(1, ...array_values(array_map(fn($r) => $r['length'] ?? 0, $longestReign)));
uasort($longestStreak, fn($a, $b) => ($b['wins'] ?? 0) <=> ($a['wins'] ?? 0));
$maxStreak = max(1, ...array_values(array_map(fn($s) => $s['wins'] ?? 0, $longestStreak)));

// Days since each person last had the crown, longest wait first; null means never held it.
$daysSince = [];
foreach ($lastHeldUntil as $id => $until) {
    $daysSince[$id] = $until === null ? null : ($id === $holderId ? 0 : (int) floor((time() - $until) / 86400));
}
uasort($daysSince, fn($a, $b) => ($b ?? PHP_INT_MAX) <=> ($a ?? PHP_INT_MAX));
$maxDaysSince = max(1, ...array_values(array_map(fn($d) => $d ?? 0, $daysSince)));
$gameCounts = [];
foreach ($changes as $c) {
    if (!empty($c['game'])) {
        $gameCounts[$c['game']] = ($gameCounts[$c['game']] ?? 0) + 1;
    }
}
arsort($gameCounts);
// [label, count, unknown?] rows, with matches that have no game recorded last.
$gameRows = array_map(null, array_keys($gameCounts), array_values($gameCounts), array_fill(0, count($gameCounts), false));
$unknownGames = count(array_filter($changes, fn($c) => empty($c['game'])));
if ($unknownGames) {
    $gameRows[] = ['Unknown', $unknownGames, true];
}
$maxGame = $gameRows ? max(array_column($gameRows, 1)) : 0;

$maxGameDaysSince = $gameLastPlayed ? max(1, (int) floor((time() - reset($gameLastPlayed)) / 86400)) : 1;

// Matches per day of the week, Monday first, in the site's time zone.
$weekdays = array_fill_keys(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], 0);
foreach ($changes as $c) {
    $weekdays[date('l', strtotime($c['at']))]++;
}
$maxWeekday = max($weekdays);

// How many matches had each number of players (the winner plus everyone they played against).
$playerCounts = [];
foreach ($changes as $c) {
    $n = count(array_unique([$c['to'], ...($c['players'] ?? [])]));
    $playerCounts[$n] = ($playerCounts[$n] ?? 0) + 1;
}
krsort($playerCounts);
$maxPlayerCount = $playerCounts ? max($playerCounts) : 0;

// Matches each person played in, as winner or one of the other players.
$attended = array_fill_keys(array_keys(people()), 0);
foreach ($changes as $c) {
    foreach (array_unique([$c['to'], ...($c['players'] ?? [])]) as $id) {
        if (isset($attended[$id])) {
            $attended[$id]++;
        }
    }
}
arsort($attended);

// Matches each person won, split into taking the crown and keeping it.
$winTotals = array_fill_keys(array_keys(people()), ['total' => 0, 'kept' => 0]);
foreach ($changes as $c) {
    if (isset($winTotals[$c['to']])) {
        $winTotals[$c['to']]['total']++;
        if ($c['from'] === $c['to']) {
            $winTotals[$c['to']]['kept']++;
        }
    }
}
uasort($winTotals, fn($a, $b) => $b['total'] <=> $a['total']);
$maxWins = max(1, ...array_values(array_column($winTotals, 'total')));

// Each person's share of the matches they played that they won, best first.
$winRates = [];
foreach ($winTotals as $id => $w) {
    $winRates[$id] = $attended[$id] ? 100 * $w['total'] / $attended[$id] : 0;
}
arsort($winRates);

// Each person's most won game, with every game tied for the top spot.
$winsByGame = array_fill_keys(array_keys(people()), []);
foreach ($changes as $c) {
    if (!empty($c['game']) && isset($winsByGame[$c['to']])) {
        $winsByGame[$c['to']][$c['game']] = ($winsByGame[$c['to']][$c['game']] ?? 0) + 1;
    }
}
$topWins = [];
foreach ($heldFor as $id => $_) {
    $wins = $winsByGame[$id];
    $best = $wins ? max($wins) : 0;
    $games = array_keys(array_filter($wins, fn($n) => $n === $best));
    sort($games, SORT_NATURAL | SORT_FLAG_CASE);
    $topWins[$id] = ['games' => $games, 'wins' => $best];
}

$personColour = person_colours();

// Matches per location, most used first.
$byLocation = array_fill_keys(locations(), 0);
foreach ($changes as $c) {
    $place = entry_location($c);
    $byLocation[$place] = ($byLocation[$place] ?? 0) + 1;
}
$locationColour = location_colours(array_keys($byLocation));
arsort($byLocation);

page_head('Crown Stats');
?>
<main class="stage stats">
    <h1>Crown stats</h1>
    <?php if ($hasPrePandemic) pre_pandemic_toggle($year !== null ? ['year' => $year] : []) ?>
    <?php if ($years): ?>
        <form method="get" class="year-filter">
            <?php if (include_pre_pandemic()): ?><input type="hidden" name="pre" value="1"><?php endif ?>
            <label>
                Year
                <select name="year" onchange="this.form.submit()">
                    <option value="">All</option>
                    <?php foreach ($years as $y): ?>
                        <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <noscript><button type="submit">Update</button></noscript>
        </form>
    <?php endif ?>
    <?php if (!$changes): ?>
        <p class="since">No matches recorded yet.</p>
    <?php else: ?>
        <?php if ($year !== null): ?>
            <p class="since"><?= count($changes) ?> <?= count($changes) === 1 ? 'match' : 'matches' ?> in <?= $year ?></p>
        <?php else: ?>
            <p class="since">Since <?= e(date('j M Y', strtotime($changes[0]['at']))) ?></p>
        <?php endif ?>

        <h2 class="label stats-title">Time with the crown</h2>
        <div class="donut-wrap">
            <?php donut(array_map(fn($id, $secs) => [
                'value' => $secs,
                'colour' => $personColour[$id],
                'tip' => person_name($id) . ': ' . days($secs) . ' (' . round(100 * $secs / $totalHeld) . '%)',
            ], array_keys($heldFor), $heldFor), 'Share of time each person has held the crown') ?>
            <div class="legend">
                <?php foreach ($heldFor as $id => $secs): ?>
                    <div class="legend-row" data-tip="<?= e(person_name($id) . ': ' . days($secs)) ?>">
                        <span class="swatch" style="background: <?= $personColour[$id] ?>"></span>
                        <span class="who"><?= player_link($id) ?></span>
                        <span class="value"><?= e(days($secs)) ?> · <?= $totalHeld ? round(100 * $secs / $totalHeld) : 0 ?>%</span>
                    </div>
                <?php endforeach ?>
            </div>
        </div>

        <h2 class="label stats-title">Wins</h2>
        <div class="bars" aria-label="Number of crown matches each person won">
            <?php foreach ($winTotals as $id => $w): ?>
                <?php
                $taken = $w['total'] - $w['kept'];
                $tip = person_name($id) . ': ' . $w['total'] . ($w['total'] === 1 ? ' win' : ' wins')
                    . " ($taken taking the crown, {$w['kept']} keeping it), won " . round($winRates[$id]) . '% of matches played';
                ?>
                <div class="bar-row" data-tip="<?= e($tip) ?>">
                    <span class="bar-label"><?= player_link($id) ?></span>
                    <span class="bar-track">
                        <?php if ($w['total']): ?><span class="bar" style="width: <?= round(100 * $w['total'] / $maxWins, 1) ?>%; background: <?= $personColour[$id] ?>"></span><?php endif ?>
                    </span>
                    <span class="bar-value"><?= $w['total'] ?></span>
                </div>
            <?php endforeach ?>
        </div>

        <h2 class="label stats-title">Win %</h2>
        <div class="bars" aria-label="Share of the matches they played that each person won">
            <?php foreach ($winRates as $id => $rate): ?>
                <?php $won = $winTotals[$id]['total'] ?>
                <div class="bar-row" data-tip="<?= e(person_name($id) . ': won ' . $won . ' of ' . $attended[$id] . ($attended[$id] === 1 ? ' match' : ' matches') . ' played (' . round($rate) . '%)') ?>">
                    <span class="bar-label"><?= player_link($id) ?></span>
                    <span class="bar-track">
                        <?php if ($rate): ?><span class="bar" style="width: <?= round($rate, 1) ?>%; background: <?= $personColour[$id] ?>"></span><?php endif ?>
                    </span>
                    <span class="bar-value"><?= round($rate) ?>%</span>
                </div>
            <?php endforeach ?>
        </div>

        <h2 class="label stats-title">Longest time with the crown</h2>
        <div class="bars since-crown" aria-label="Each person's longest unbroken spell holding the crown">
            <?php foreach ($longestReign as $id => $reign): ?>
                <?php
                $tip = $reign === null
                    ? person_name($id) . ' has never held the crown'
                    : person_name($id) . ': ' . days($reign['length']) . ', ' . date('j M Y', $reign['from'])
                        . ($reign['ongoing'] ? ' to now (still holding)' : ' to ' . date('j M Y', $reign['to']));
                ?>
                <div class="bar-row" data-tip="<?= e($tip) ?>">
                    <span class="bar-label"><?= player_link($id) ?></span>
                    <span class="bar-track">
                        <?php if ($reign): ?><span class="bar" style="width: <?= round(100 * $reign['length'] / $maxReign, 1) ?>%; background: <?= $personColour[$id] ?>"></span><?php endif ?>
                    </span>
                    <span class="bar-value"><?= $reign ? e(days($reign['length'])) . ($reign['ongoing'] ? '*' : '') : 'Never' ?></span>
                </div>
            <?php endforeach ?>
        </div>
        <?php if (array_filter(array_column(array_filter($longestReign), 'ongoing'))): ?>
            <p class="since chart-note">* still holding the crown</p>
        <?php endif ?>

        <h2 class="label stats-title">Most wins in a row</h2>
        <div class="bars since-crown" aria-label="Each person's most crown matches won in a row">
            <?php foreach ($longestStreak as $id => $streak): ?>
                <?php
                $tip = $streak === null
                    ? person_name($id) . ' has never won the crown'
                    : person_name($id) . ': ' . $streak['wins'] . ' in a row'
                        . ($streak['wins'] > 1 ? ', ' . date('j M Y', $streak['from']) . ' to ' . date('j M Y', $streak['last']) : ' on ' . date('j M Y', $streak['from']))
                        . ($streak['ongoing'] ? ' (still going)' : '');
                ?>
                <div class="bar-row" data-tip="<?= e($tip) ?>">
                    <span class="bar-label"><?= player_link($id) ?></span>
                    <span class="bar-track">
                        <?php if ($streak): ?><span class="bar" style="width: <?= round(100 * $streak['wins'] / $maxStreak, 1) ?>%; background: <?= $personColour[$id] ?>"></span><?php endif ?>
                    </span>
                    <span class="bar-value"><?= $streak ? $streak['wins'] . ($streak['wins'] === 1 ? ' win' : ' wins') . ($streak['ongoing'] ? '*' : '') : 'None' ?></span>
                </div>
            <?php endforeach ?>
        </div>
        <?php if (array_filter(array_column(array_filter($longestStreak), 'ongoing'))): ?>
            <p class="since chart-note">* still going</p>
        <?php endif ?>

        <?php if (!$pastYear): ?>
        <h2 class="label stats-title">Days since last holding the crown</h2>
        <div class="bars since-crown" aria-label="Days since each person last held the crown">
            <?php foreach ($daysSince as $id => $d): ?>
                <?php
                $text = match (true) {
                    $d === null => 'Never',
                    $id === $holderId => 'Has it now',
                    default => days($d * 86400),
                };
                ?>
                <div class="bar-row" data-tip="<?= e(person_name($id) . ': ' . ($id === $holderId ? 'holds the crown now' : ($d === null ? 'has never held the crown' : days($d * 86400) . ' since they last had it'))) ?>">
                    <span class="bar-label"><?= player_link($id) ?></span>
                    <span class="bar-track">
                        <?php if ($d): ?><span class="bar" style="width: <?= round(100 * $d / $maxDaysSince, 1) ?>%; background: <?= $personColour[$id] ?>"></span><?php endif ?>
                    </span>
                    <span class="bar-value"><?= e($text) ?></span>
                </div>
            <?php endforeach ?>
        </div>

        <h2 class="label stats-title">Games played</h2>
        <div class="bars" aria-label="Number of crown matches per game">
            <?php foreach ($gameRows as [$game, $count, $unknown]): ?>
                <div class="bar-row<?= $unknown ? ' unknown' : '' ?>" data-tip="<?= e($game . ': ' . $count . ($count === 1 ? ' match' : ' matches')) ?>">
                    <span class="bar-label"><?= $unknown ? e($game) : game_link($game) ?></span>
                    <span class="bar-track"><span class="bar" style="width: <?= round(100 * $count / $maxGame, 1) ?>%"></span></span>
                    <span class="bar-value"><?= $count ?></span>
                </div>
            <?php endforeach ?>
        </div>

        <?php endif ?>

        <?php if ($gameLastPlayed && !$pastYear): ?>
            <h2 class="label stats-title">Days since game last played</h2>
            <div class="bars since-crown" aria-label="Days since each game was last played">
                <?php foreach ($gameLastPlayed as $game => $at): ?>
                    <?php $d = (int) floor((time() - $at) / 86400) ?>
                    <div class="bar-row" data-tip="<?= e($game . ': last played ' . date('j M Y', $at) . $gameLastExpansions[$game] . ($d ? ' (' . days($d * 86400) . ' ago)' : ' (today)')) ?>">
                        <span class="bar-label"><?= game_link($game) ?></span>
                        <span class="bar-track">
                            <?php if ($d): ?><span class="bar" style="width: <?= round(100 * $d / $maxGameDaysSince, 1) ?>%"></span><?php endif ?>
                        </span>
                        <span class="bar-value"><?= $d ? e(days($d * 86400)) : 'Today' ?></span>
                    </div>
                <?php endforeach ?>
            </div>
        <?php endif ?>

        <h2 class="label stats-title">Most won game</h2>
        <div class="legend top-wins">
            <?php foreach ($topWins as $id => $top): ?>
                <div class="legend-row">
                    <span class="who"><?= player_link($id) ?></span>
                    <?php if ($top['games']): ?>
                        <span class="top-game">
                            <?= implode(', ', array_map('game_link', $top['games'])) ?>
                            <span class="value">· <?= $top['wins'] ?> <?= $top['wins'] === 1 ? 'win' : 'wins' ?></span>
                        </span>
                    <?php else: ?>
                        <span class="value">No wins yet</span>
                    <?php endif ?>
                </div>
            <?php endforeach ?>
        </div>

        <h2 class="label stats-title">Attendance</h2>
        <div class="bars" aria-label="Number of crown matches each person played">
            <?php foreach ($attended as $id => $count): ?>
                <?php $share = round(100 * $count / count($changes)) ?>
                <div class="bar-row" data-tip="<?= e(person_name($id) . ': played ' . $count . ' of ' . count($changes) . ' matches (' . $share . '%)') ?>">
                    <span class="bar-label"><?= player_link($id) ?></span>
                    <span class="bar-track">
                        <?php if ($count): ?><span class="bar" style="width: <?= $share ?>%; background: <?= $personColour[$id] ?>"></span><?php endif ?>
                    </span>
                    <span class="bar-value"><?= $count ?></span>
                </div>
            <?php endforeach ?>
        </div>

        <h2 class="label stats-title">Location</h2>
        <div class="donut-wrap">
            <?php donut(array_map(fn($place, $count) => [
                'value' => $count,
                'colour' => $locationColour[$place],
                'tip' => $place . ': ' . $count . ' matches (' . round(100 * $count / count($changes)) . '%)',
            ], array_keys($byLocation), $byLocation), 'Share of crown matches at each location') ?>
            <div class="legend">
                <?php foreach ($byLocation as $place => $count): ?>
                    <div class="legend-row">
                        <span class="swatch" style="background: <?= $locationColour[$place] ?>"></span>
                        <span class="who">📍 <?= e($place) ?></span>
                        <span class="value"><?= $count ?> <?= $count === 1 ? 'match' : 'matches' ?> · <?= round(100 * $count / count($changes)) ?>%</span>
                    </div>
                <?php endforeach ?>
            </div>
        </div>

        <h2 class="label stats-title">Day of the week</h2>
        <div class="bars" aria-label="Number of crown matches per day of the week">
            <?php foreach ($weekdays as $day => $count): ?>
                <div class="bar-row" data-tip="<?= e($day . ': ' . $count . ($count === 1 ? ' match' : ' matches')) ?>">
                    <span class="bar-label"><?= e($day) ?></span>
                    <span class="bar-track">
                        <?php if ($count): ?><span class="bar" style="width: <?= round(100 * $count / $maxWeekday, 1) ?>%"></span><?php endif ?>
                    </span>
                    <span class="bar-value"><?= $count ?></span>
                </div>
            <?php endforeach ?>
        </div>

        <h2 class="label stats-title">Players per match</h2>
        <div class="bars" aria-label="Number of crown matches by how many people played">
            <?php foreach ($playerCounts as $n => $count): ?>
                <div class="bar-row" data-tip="<?= e($n . ' players: ' . $count . ($count === 1 ? ' match' : ' matches') . ' (' . round(100 * $count / count($changes)) . '%)') ?>">
                    <span class="bar-label"><?= $n ?> players</span>
                    <span class="bar-track"><span class="bar" style="width: <?= round(100 * $count / $maxPlayerCount, 1) ?>%"></span></span>
                    <span class="bar-value"><?= $count ?></span>
                </div>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</main>
<a class="admin-link" href="./">← Back to the crown</a>
<?php chart_tooltip() ?>
</body>
</html>
