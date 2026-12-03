<?php

$root = dirname(__DIR__);
require_once $root . '/includes/functions.php';

$failures = 0;
function checkTieContract(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

$position = static fn(string $title, int $winnerCount, array $votes): array => [
    'title' => $title,
    'winner_count' => $winnerCount,
    'candidates' => array_map(static fn($id, $votes) => ['id' => $id, 'vote_count' => $votes], array_keys($votes), array_values($votes)),
];

if (function_exists('electionTieOutcome')) {
    $cases = [
        ['single tied leader', [$position('President', 1, [1 => 12, 2 => 12, 3 => 4])], true],
        ['clear single winner', [$position('President', 1, [1 => 12, 2 => 11, 3 => 4])], false],
        ['multiple winners with cutoff tie', [$position('Senator', 2, [1 => 20, 2 => 12, 3 => 12, 4 => 5])], true],
        ['multiple winners without cutoff tie', [$position('Senator', 2, [1 => 20, 2 => 12, 3 => 11, 4 => 5])], false],
        ['zero votes are not a tie', [$position('President', 1, [1 => 0, 2 => 0])], false],
        ['fewer candidates than seats is not a tie', [$position('Senator', 3, [1 => 8, 2 => 7])], false],
        ['one tied position flags the election', [$position('President', 1, [1 => 9, 2 => 8]), $position('Secretary', 1, [3 => 6, 4 => 6])], true],
    ];
    foreach ($cases as [$name, $positions, $expected]) {
        $outcome = electionTieOutcome($positions, 'closed');
        checkTieContract($name, $outcome['has_tie'] === $expected);
    }
    checkTieContract('ongoing elections never expose a tie outcome', electionTieOutcome([$position('President', 1, [1 => 5, 2 => 5])], 'ongoing')['has_tie'] === false);
    checkTieContract('legacy ended elections can expose a tie outcome', electionTieOutcome([$position('President', 1, [1 => 5, 2 => 5])], 'ended')['has_tie'] === true);
    $rankedOutcome = electionTieOutcome([[
        'title' => 'Senator',
        'winner_count' => 2,
        'candidates' => [
            ['id' => 4, 'vote_count' => 5],
            ['id' => 2, 'vote_count' => 12, 'rank' => 99, 'is_winner' => false],
            ['id' => 1, 'vote_count' => 20],
            ['id' => 3, 'vote_count' => 12],
        ],
    ]], 'closed')['positions'][0]['candidates'];
    checkTieContract('shared outcomes return candidates in tally order', array_column($rankedOutcome, 'id') === [1, 2, 3, 4]);
    checkTieContract('shared outcomes replace stale ranks with competition ranks', array_column($rankedOutcome, 'rank') === [1, 2, 2, 4]);
    checkTieContract('shared outcomes replace stale winner metadata', array_column($rankedOutcome, 'is_winner') === [true, false, false, false]);
    $multiSeatTie = electionTieOutcome([[
        'title' => 'Senator',
        'winner_count' => 3,
        'candidates' => [
            ['id' => 1, 'vote_count' => 120],
            ['id' => 2, 'vote_count' => 90],
            ['id' => 3, 'vote_count' => 90],
            ['id' => 4, 'vote_count' => 90],
            ['id' => 5, 'vote_count' => 50],
        ],
    ]], 'closed');
    checkTieContract('multi-seat cutoff ties mark only candidates above the cutoff as winners', array_column($multiSeatTie['positions'][0]['candidates'], 'is_winner') === [true, false, false, false, false]);
    checkTieContract('multi-seat cutoff ties expose every cutoff candidate', $multiSeatTie['positions'][0]['tied_candidate_ids'] === [2, 3, 4]);
    $zeroVoteOutcome = electionTieOutcome([$position('President', 2, [1 => 0, 2 => 0])], 'closed');
    checkTieContract('shared outcomes do not invent zero-vote winners', array_column($zeroVoteOutcome['positions'][0]['candidates'], 'is_winner') === [false, false]);
} else {
    checkTieContract('shared server tie outcome helper exists', false);
}

$admin = file_get_contents($root . '/admin/dashboard.php');
$api = file_get_contents($root . '/admin/api/elections.php');
checkTieContract('admin cards render a Tie label from server metadata', str_contains($admin, 'e.has_tie') && str_contains($admin, '>Tie</span>'));
checkTieContract('tied results expose no special Re-run action', !str_contains($admin, 'openRerunElection(') && !str_contains($admin, '>Re-run<'));
checkTieContract('the election API has no rerun request branch', !str_contains($api, 'rerunOf') && !str_contains($api, 'createElectionRerun('));
checkTieContract('active schemas carry no rerun lineage rule', !str_contains(file_get_contents($root . '/database/schema.sql'), 'rerun_of_election_id') && !str_contains(file_get_contents($root . '/database/schema.mysql.sql'), 'rerun_of_election_id'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} election tie contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: election tie and rerun contracts are intact\n";
