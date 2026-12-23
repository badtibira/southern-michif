<?php
declare(strict_types=1);

// Finds words that look alike across languages. This compares spelling only.
// A match is a lead for a speaker or linguist to check, not proof of a shared origin.

const ALIKE = 0.6;

/** Lowercase letters without accents or punctuation, so spelling habits matter less. */
function plainLetters(string $word): string
{
    $w = mb_strtolower($word);
    if (class_exists('Normalizer')) {
        $w = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($w, Normalizer::FORM_D) ?: $w);
    } else {
        $w = strtr($w, ['á'=>'a','à'=>'a','â'=>'a','ä'=>'a','ã'=>'a','ā'=>'a','ą'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','ē'=>'e','ę'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ī'=>'i','į'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','ö'=>'o','õ'=>'o','ō'=>'o','ǫ'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ū'=>'u','ų'=>'u','ñ'=>'n','ń'=>'n','ç'=>'c','č'=>'c','ć'=>'c','š'=>'s','ś'=>'s','ž'=>'z','ź'=>'z','ǧ'=>'g','ȟ'=>'h','ý'=>'y']);
    }
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $w);
}

/** 1 means the same letters, 0 means nothing in common. */
function likeness(string $a, string $b): float
{
    $a = plainLetters($a);
    $b = plainLetters($b);
    if ($a === '' || $b === '') {
        return 0.0;
    }
    if ($a === $b) {
        return 1.0;
    }
    $x = mb_str_split($a);
    $y = mb_str_split($b);
    $longest = max(count($x), count($y));
    // Very short words look alike by chance, so they only count when identical.
    if ($longest <= 3) {
        return 0.0;
    }
    $prev = range(0, count($y));
    foreach ($x as $i => $cx) {
        $cur = [$i + 1];
        foreach ($y as $j => $cy) {
            $cur[] = min($prev[$j + 1] + 1, $cur[$j] + 1, $prev[$j] + ($cx === $cy ? 0 : 1));
        }
        $prev = $cur;
    }
    return 1 - end($prev) / $longest;
}

/** Best likeness between two lists of words for the same meaning. */
function bestLikeness(array $a, array $b): float
{
    $best = 0.0;
    foreach ($a as $x) {
        foreach ($b as $y) {
            $best = max($best, likeness($x, $y));
        }
    }
    return $best;
}

/** [meaning_id => ['meaning' => text, 'words' => [language_id => [word, ...]]]] for the chosen languages. */
function sideBySide(array $ids): array
{
    $table = [];
    foreach (rows('SELECT w.language_id, w.word, m.id, m.meaning FROM words w JOIN meanings m ON m.id = w.meaning_id
                   WHERE w.language_id IN (' . marks($ids) . ') ORDER BY m.meaning, w.id', $ids) as $r) {
        $table[$r['id']]['meaning'] = $r['meaning'];
        $table[$r['id']]['words'][$r['language_id']][] = $r['word'];
    }
    return array_filter($table, fn($t) => count($t['words']) > 1);
}

/** Every visible language that shares meanings with this one, most alike first. */
function closest(int $id, int $limit = 8): array
{
    $mine = [];
    foreach (rows('SELECT meaning_id, word FROM words WHERE language_id = ?', [$id]) as $r) {
        $mine[$r['meaning_id']][] = $r['word'];
    }
    if (!$mine) {
        return [];
    }
    $args = [$id, $id];
    $theirs = [];
    foreach (rows('SELECT w.language_id, w.meaning_id, w.word FROM words w JOIN languages l ON l.id = w.language_id
                   WHERE w.language_id <> ? AND w.meaning_id IN (SELECT meaning_id FROM words WHERE language_id = ?)
                   AND ' . visible($args), $args) as $r) {
        $theirs[$r['language_id']][$r['meaning_id']][] = $r['word'];
    }
    $out = [];
    foreach ($theirs as $other => $meanings) {
        $alike = 0;
        foreach ($meanings as $m => $words) {
            $alike += bestLikeness($mine[$m], $words) >= ALIKE ? 1 : 0;
        }
        $out[] = ['language' => language($other), 'shared' => count($meanings), 'alike' => $alike];
    }
    usort($out, fn($a, $b) => [$b['alike'] / $b['shared'], $b['alike']] <=> [$a['alike'] / $a['shared'], $a['alike']]);
    return array_slice($out, 0, $limit);
}
