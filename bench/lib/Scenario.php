<?php

require_once __DIR__.'/Fixture.php';

/**
 * A scenario is the "field" an event is simulated on: who is present each
 * round, which machines are free, how many games each group plays, and the
 * machine labels. The pairing and arena classes decide everything else.
 *
 *   [
 *     'name', 'source' => 'fixture'|'synthetic',
 *     'groupSize' => 4|2,
 *     'labelMode' => 'none' | 'slots',   // slots: game i is drawn from label slotLabels[i] (Label banks)
 *     'slotLabels' => [label, ...],
 *     'arenaLabels' => [arenaId => [label, ...]],
 *     'ratings' => [playerId => 0..1],    // skill percentile (1 = strongest)
 *     'rounds' => [['players' => [id, ...], 'arenas' => [arenaId, ...], 'amount' => n], ...],
 *   ]
 */
class Scenario
{
    /**
     * Build a scenario from an anonymized MPE export: the real attendance per
     * round, the real machines (active ones plus any the round used), the
     * real games per round, and final standings as the skill proxy.
     */
    public static function fromFixture(string $file): array
    {
        $t = Fixture::load($file);
        $raw = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        $maxGroup = 0;
        foreach ($t['rounds'] as $r) {
            foreach ($r['groups'] as $g) {
                $maxGroup = max($maxGroup, count($g['players']));
            }
        }
        $groupSize = $maxGroup > 2 ? 4 : 2;

        $arenaLabels = [];
        foreach ($t['arenas'] as $id => $a) {
            $arenaLabels[$id] = $a['labels'];
        }

        // Label banks: the label of game slot i is the most common label of
        // the machines that slot actually used.
        $labelMode = 'none';
        $slotLabels = [];
        if (($t['arenaAssignment'] ?? null) === 'category_banks' && ! array_filter($arenaLabels)) {
            // Labels were removed before export (275183): each machine was
            // only ever used in one game slot, so label it by that slot.
            foreach ($t['rounds'] as $r) {
                foreach ($r['groups'] as $g) {
                    foreach ($g['arenas'] as $i => $a) {
                        if ($a !== null) {
                            $arenaLabels[$a] = ['SLOT'.($i + 1)];
                        }
                    }
                }
            }
        }
        if (($t['arenaAssignment'] ?? null) === 'category_banks') {
            $votes = [];
            foreach ($t['rounds'] as $r) {
                foreach ($r['groups'] as $g) {
                    foreach ($g['arenas'] as $i => $a) {
                        foreach ($arenaLabels[$a] ?? [] as $l) {
                            $votes[$i][$l] = ($votes[$i][$l] ?? 0) + 1;
                        }
                    }
                }
            }
            ksort($votes);
            foreach ($votes as $i => $v) {
                arsort($v);
                $slotLabels[$i] = array_key_first($v);
            }
            if ($slotLabels) {
                $labelMode = 'slots';
            }
        }

        // Skill proxy: final standings position as a percentile.
        $ratings = [];
        $standings = $raw['standings'] ?? [];
        $n = count($standings);
        foreach ($standings as $s) {
            $ratings[$s['playerId']] = $n > 1 ? 1 - (($s['position'] - 1) / ($n - 1)) : 0.5;
        }

        $rounds = [];
        foreach ($t['rounds'] as $r) {
            $players = [];
            $amount = 1;
            foreach ($r['groups'] as $g) {
                foreach ($g['players'] as $p) {
                    $players[] = $p;
                    $ratings[$p] = $ratings[$p] ?? 0.5;
                }
                $amount = max($amount, count($g['arenas']));
            }
            if (count($players) < 2) {
                continue;
            }
            $rounds[] = ['players' => $players, 'arenas' => $r['availableArenas'], 'amount' => $amount];
        }

        return [
            'name' => 'mpe-'.$t['id'],
            'source' => 'fixture',
            'note' => sprintf('%s, %s/%s', $t['type'] ?? '?', $t['pairing'] ?? '?', $t['arenaAssignment'] ?? '?'),
            'groupSize' => $groupSize,
            'labelMode' => $labelMode,
            'slotLabels' => $slotLabels,
            'arenaLabels' => $arenaLabels,
            'ratings' => $ratings,
            'rounds' => $rounds,
        ];
    }

    /**
     * The same event as single-game rounds: each Label banks round of n
     * games becomes n rounds of 1 game with the same players and machines,
     * so every player plays the same number of games. Labels stay on the
     * machines; which label a group plays is up to the configuration.
     */
    public static function asSingleGame(array $sc): array
    {
        $rounds = [];
        foreach ($sc['rounds'] as $r) {
            $arenas = array_values(array_filter($r['arenas'], fn ($a) => ! empty($sc['arenaLabels'][$a])));
            for ($k = 0; $k < $r['amount']; $k++) {
                $rounds[] = ['players' => $r['players'], 'arenas' => $arenas, 'amount' => 1];
            }
        }
        $sc['name'] .= '-1g';
        $sc['note'] = 'same games as single-game rounds';
        $sc['labelMode'] = 'free';
        $sc['slotLabels'] = [];
        $sc['rounds'] = $rounds;

        return $sc;
    }

    /**
     * Synthetic scenario.
     *
     *   players  field size
     *   rounds   number of rounds
     *   arenas   number of machines, or ['NEW' => 10, 'MID' => 6, ...] for labelled machines
     *   amount   games per round (ignored in 'slots' mode, where it is the number of slot labels)
     *   labelMode 'none' | 'slots'
     *   slotLabels label order for slots mode (defaults to the label keys)
     *   late     [round => count] players who join at that round
     *   drop     [round => count] players who leave before that round
     *   seed     generator seed (ratings and churn only)
     */
    public static function synthetic(string $name, array $o): array
    {
        $state = mt_rand();
        mt_srand($o['seed'] ?? crc32($name));

        $nPlayers = $o['players'];
        $ids = [];
        $ratings = [];
        for ($i = 1; $i <= $nPlayers; $i++) {
            $id = sprintf('S%03d', $i);
            $ids[] = $id;
            // Normal-ish rating, turned into a percentile below.
            $ratings[$id] = (mt_rand() + mt_rand() + mt_rand()) / (3 * mt_getrandmax());
        }
        asort($ratings);
        $rank = 0;
        foreach ($ratings as $id => $_) {
            $ratings[$id] = $nPlayers > 1 ? $rank++ / ($nPlayers - 1) : 0.5;
        }

        $arenaLabels = [];
        $next = 1001;
        if (is_array($o['arenas'])) {
            foreach ($o['arenas'] as $label => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $arenaLabels[$next++] = [$label];
                }
            }
        } else {
            for ($i = 0; $i < $o['arenas']; $i++) {
                $arenaLabels[$next++] = [];
            }
        }

        $labelMode = $o['labelMode'] ?? 'none';
        $slotLabels = $labelMode === 'slots' ? ($o['slotLabels'] ?? array_keys($o['arenas'])) : [];
        $amount = $labelMode === 'slots' ? count($slotLabels) : ($o['amount'] ?? 1);

        // Churn: late arrivals are the last ids; drops are random.
        $lateTotal = array_sum($o['late'] ?? []);
        $present = array_slice($ids, 0, $nPlayers - $lateTotal);
        $waiting = array_slice($ids, $nPlayers - $lateTotal);
        $rounds = [];
        for ($r = 0; $r < $o['rounds']; $r++) {
            for ($k = 0; $k < ($o['late'][$r] ?? 0); $k++) {
                $present[] = array_shift($waiting);
            }
            for ($k = 0; $k < ($o['drop'][$r] ?? 0); $k++) {
                array_splice($present, mt_rand(0, count($present) - 1), 1);
            }
            $rounds[] = ['players' => $present, 'arenas' => array_keys($arenaLabels), 'amount' => $amount];
        }

        mt_srand($state);

        return [
            'name' => $name,
            'source' => 'synthetic',
            'note' => $o['note'] ?? '',
            'groupSize' => 4,
            'labelMode' => $labelMode,
            'slotLabels' => $slotLabels,
            'arenaLabels' => $arenaLabels,
            'ratings' => $ratings,
            'rounds' => $rounds,
        ];
    }
}
