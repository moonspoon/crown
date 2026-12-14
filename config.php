<?php
// Edit this file to set the six contenders and the starting games.
// The admin password lives in config.local.php, which is not committed: copy config.local.example.php to make it.

return [
    // The person whose login opens the admin area; their password is admin_password in config.local.php.
    // Everyone else logs in to change their own avatar, with a password set on the admin page.
    'superuser' => 'p1',

    // Times entered on the admin page are in this time zone.
    'timezone' => 'Europe/London',

    // id => [name, icon]. Icon can be an emoji or a couple of letters.
    // Icons changed on the admin page are saved in data/icons.json and override these.
    // Keep the ids stable: the current holder is stored by id.
    'people' => [
        'p1' => ['name' => 'Spoon', 'icon' => '🤖'],
        'p2' => ['name' => 'Henry', 'icon' => '🐌'],
        'p3' => ['name' => 'Leo', 'icon' => '🦁'],
        'p4' => ['name' => 'Drew', 'icon' => '🐼'],
        'p5' => ['name' => 'Mark', 'icon' => '🐯'],
        'p6' => ['name' => 'Gareth', 'icon' => '🐸'],
    ],

    // Starting list of where matches are played. Once locations are changed on the admin
    // page, the list and default live in data/locations.json and these two are ignored.
    'locations' => [
        'Mill Hill Road',
        "Gareth's",
    ],
    // Preselected when passing the crown or adding a match.
    'default_location' => "Gareth's",
    // Where older history entries recorded without a location were played.
    'unrecorded_location' => 'Mill Hill Road',

    // Starting list of games the crown can be won at. Once a game is added, renamed or
    // deleted on the admin page, the list lives in data/games.json and this one is ignored.
    'games' => [
        'Power Grid',
        'Dominion',
        'Catan',
        'Catan Seafarers',
        'Catan Starfarers',
        'Catan Hawaii',
        'Ticket to Ride',
        'Carcassonne',
        'Heat',
        'Hot Streak',
        'Wingspan',
        'Deep Regrets',
        'Ra',
        'Forest Shuffle',
        'Samurai',
        'Ingenious',
        'Tzolkin',
        'The Quest for El Dorado',
        'Pandemic: Contagion',
        '7 Wonders',
    ],

    // Starting links shown on each game's page, by game name. Once any game's links are changed
    // on the admin page, all links live in data/game_links.json and this list is ignored.
    'game_links' => [
        '7 Wonders' => [['name' => 'Website', 'url' => 'https://www.rprod.com/en/games/7-wonders']],
        'Carcassonne' => [['name' => 'Website', 'url' => 'https://www.zmangames.com/game/carcassonne/']],
        'Catan' => [['name' => 'Website', 'url' => 'https://www.catan.com/catan']],
        'Catan Hawaii' => [['name' => 'Website', 'url' => 'https://www.catan.com/hawaii']],
        'Catan Seafarers' => [['name' => 'Website', 'url' => 'https://www.catan.com/seafarers']],
        'Catan Starfarers' => [['name' => 'Website', 'url' => 'https://www.catan.com/starfarers']],
        'Deep Regrets' => [['name' => 'Website', 'url' => 'https://tettixgames.com/pages/deep-regrets']],
        'Dominion' => [['name' => 'Website', 'url' => 'https://www.riograndegames.com/games/dominion/']],
        'Forest Shuffle' => [['name' => 'Website', 'url' => 'https://www.lookout-spiele.de/en/games/forrestshuffle.html']],
        'Heat' => [['name' => 'Website', 'url' => 'https://www.daysofwonder.com/game/heat/']],
        'Hot Streak' => [['name' => 'Website', 'url' => 'https://www.cmyk.games/products/hot-streak']],
        'Ingenious' => [['name' => 'Website', 'url' => 'https://www.kosmos.de/en/products/einfach-genial']],
        'Pandemic: Contagion' => [['name' => 'Website', 'url' => 'https://zmangames.com/en/products/pandemic-contagion']],
        'Power Grid' => [['name' => 'Website', 'url' => 'https://www.riograndegames.com/games/power-grid']],
        'Ra' => [['name' => 'Website', 'url' => 'https://25thcenturygames.com/products/ra-regular-edition']],
        'Samurai' => [['name' => 'Website', 'url' => 'https://www.knizia.de/our-euro-classics-series/']],
        'The Quest for El Dorado' => [['name' => 'Website', 'url' => 'https://www.ravensburger.co.uk/en-GB/products/games/strategy-games/the-quest-for-el-dorado-game-27456']],
        'Ticket to Ride' => [['name' => 'Website', 'url' => 'https://www.daysofwonder.com/game/ticket-to-ride/']],
        'Tzolkin' => [['name' => 'Website', 'url' => 'https://www.czechgames.com/games/tzolkin-the-mayan-calendar']],
        'Wingspan' => [['name' => 'Website', 'url' => 'https://stonemaiergames.com/games/wingspan/']],
    ],

    // Starting expansions shown on each game's page, by game name. Once any game's expansions are
    // changed on the admin page, they all live in data/game_expansions.json and this list is ignored.
    'game_expansions' => [
        'Power Grid' => [
            'France',
            'Italy',
            'Benelux',
            'Central Europe',
            'China',
            'Korea',
            'Brazil',
            'Spain & Portugal',
            'Russia',
            'Japan',
            'Québec',
            'Baden-Württemberg',
            'Northern Europe',
            'UK & Ireland',
            'Australia',
            'Indian Subcontinent',
            'Middle East',
            'South Africa',
            'Europe',
            'North America',
            'Bremen',
            'Manhattan',
        ],
        'Carcassonne' => [
            'Inns & Cathedrals (Expansion 1 – Major)',
            'Traders & Builders (Expansion 2 – Major)',
            'The Abbot (Mini-expansion)',
            'The River (Mini-expansion)',
            'The Flying Machines (Mini-expansion)',
            'The Ferries (Mini-expansion)',
            'The Messengers / The Dispatches (Mini-expansion)',
            'The Gold Mines (Mini-expansion)',
            'Mage & Witch (Mini-expansion)',
            'The Robbers (Mini-expansion)',
            'The Crop Circles (Mini-expansion)',
        ],
        'Dominion' => [
            'Standard 2nd Edition',
            'Intrigue 2nd Edition',
            'Prosperity 2nd Edition',
            'Seaside',
            'Alchemy',
        ],
    ],
];
