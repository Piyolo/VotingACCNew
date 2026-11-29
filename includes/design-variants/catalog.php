<?php

function designVariantCatalog(): array
{
    return [
        'noticeboard' => [
            'number' => '01',
            'name' => 'The Noticeboard',
            'summary' => 'Warm paper, strong headlines, and a practical live agenda.',
            'tags' => ['Warm', 'Structured', 'Student-facing'],
            'colors' => ['#F4F0E5', '#173F35', '#E3A72F'],
        ],
        'forum' => [
            'number' => '02',
            'name' => 'Open Forum',
            'summary' => 'Bold cobalt blocks and a conversational, student-led rhythm.',
            'tags' => ['Bold', 'Expressive', 'High contrast'],
            'colors' => ['#2457D6', '#F6D44A', '#F4F5F7'],
        ],
        'desk' => [
            'number' => '03',
            'name' => 'The Ballot Desk',
            'summary' => 'Forest-green utility with a clear election desk and three-step rail.',
            'tags' => ['Focused', 'Trust-first', 'Compact'],
            'colors' => ['#103B2C', '#F7F5ED', '#E8A816'],
        ],
        'union' => [
            'number' => '04',
            'name' => 'Student Union',
            'summary' => 'Friendly yellow-and-ink bands with a lively, welcoming structure.',
            'tags' => ['Friendly', 'Energetic', 'Campus-native'],
            'colors' => ['#F4D35E', '#20231F', '#FAF8F1'],
        ],
        'signal' => [
            'number' => '05',
            'name' => 'Civic Signal',
            'summary' => 'A crisp Swiss grid with compact status and confident typography.',
            'tags' => ['Precise', 'Minimal', 'Information-first'],
            'colors' => ['#F2F3EF', '#151A17', '#2D7A55'],
        ],
        'assembly' => [
            'number' => '06',
            'name' => 'Assembly',
            'summary' => 'High-contrast red and cream with numbered, easy-to-scan sections.',
            'tags' => ['Direct', 'Graphic', 'Confident'],
            'colors' => ['#B6402D', '#F7F1E6', '#20201D'],
        ],
        'campus' => [
            'number' => '07',
            'name' => 'Campus Common',
            'summary' => 'Airy green and white with a calm side rail and open content.',
            'tags' => ['Calm', 'Open', 'Accessible'],
            'colors' => ['#E8EFE8', '#FFFFFF', '#285B45'],
        ],
        'night' => [
            'number' => '08',
            'name' => 'Night Polls',
            'summary' => 'Deep green after-hours interface with amber highlights.',
            'tags' => ['After-hours', 'Focused', 'Dramatic'],
            'colors' => ['#0B2C21', '#F7F5ED', '#E8A816'],
        ],
        'field' => [
            'number' => '09',
            'name' => 'Field Notes',
            'summary' => 'Organic green and sand with an open, journal-like layout.',
            'tags' => ['Human', 'Organic', 'Unhurried'],
            'colors' => ['#DDE5D2', '#F4F0E4', '#355E3B'],
        ],
        'commons' => [
            'number' => '10',
            'name' => 'The Commons',
            'summary' => 'A two-tone community board with a prominent election ticker.',
            'tags' => ['Community', 'Layered', 'Live'],
            'colors' => ['#253B32', '#EEF0E8', '#D8A128'],
        ],
    ];
}
