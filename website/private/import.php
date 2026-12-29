<?php
declare(strict_types=1);

/** Creates or finds a shared directory language by name. */
function directoryLanguage(string $name, string $iso = '', string $family = ''): int
{
    $id = value('SELECT id FROM languages WHERE name = ? AND owner_id IS NULL AND official = 0', [$name]);
    if ($id) {
        run("UPDATE languages SET iso_code = IF(iso_code = '', ?, iso_code), family = IF(family = '', ?, family) WHERE id = ?", [$iso, $family, $id]);
        return (int)$id;
    }
    run('INSERT INTO languages (name, iso_code, family) VALUES (?, ?, ?)', [$name, $iso, $family]);
    return (int)db()->lastInsertId();
}

/** Loads directory.csv: nation, country, region, language, iso_code, language_family, source_url, needs_check. Safe to run again. */
function importDirectory(string $path): int
{
    $f = fopen($path, 'r');
    $head = array_map(fn($h) => trim($h, "\xEF\xBB\xBF \t"), fgetcsv($f, null, ',', '"', '') ?: []);
    $count = 0;
    while (($r = fgetcsv($f, null, ',', '"', '')) !== false) {
        if (count($r) !== count($head)) {
            continue;
        }
        $r = array_map('trim', array_combine($head, $r));
        $languageId = ($r['language'] ?? '') !== '' ? directoryLanguage($r['language'], $r['iso_code'] ?? '', $r['language_family'] ?? '') : 0;
        if (($r['nation'] ?? '') !== '') {
            run('INSERT IGNORE INTO nations (name, country, region, source_url, needs_check) VALUES (?, ?, ?, ?, ?)',
                [$r['nation'], $r['country'] ?? '', $r['region'] ?? '', webLink($r['source_url'] ?? ''), (int)($r['needs_check'] ?? 0)]);
            $nationId = value('SELECT id FROM nations WHERE name = ? AND country = ?', [$r['nation'], $r['country'] ?? '']);
            if ($languageId) {
                run('INSERT IGNORE INTO nation_languages (nation_id, language_id) VALUES (?, ?)', [$nationId, $languageId]);
            }
        }
        $count++;
    }
    fclose($f);
    return $count;
}

/**
 * Loads languages.json (Glottolog 5.4 and ASJP 21) into the shared directory. Run it after importDirectory.
 * A language already there by the same name keeps its row and its tribes, and gains the details and words.
 */
function importLanguages(string $path): int
{
    $data = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    $ids = [];
    foreach ($data['groups'] as $g) {
        $ids[$g['name']] = directoryLanguage($g['name']);
        run('UPDATE languages SET region = ? WHERE id = ?', [$g['region'], $ids[$g['name']]]);
    }
    $meanings = [];
    $new = [];
    foreach ($data['languages'] as $l) {
        $id = directoryLanguage($l['name'], $l['iso'], $l['family']);
        // Glottolog's current family name wins over the one in the tribes list.
        run('UPDATE languages SET family = ?, glottocode = ?, kind = ?, region = ?, countries = ?, place = ?, vitality = ?, other_names = ?, dialects = ?, books = ? WHERE id = ?',
            [$l['family'], $l['glottocode'], $l['kind'], $l['region'], $l['countries'], $l['place'], $l['vitality'],
             implode("\n", $l['names']) ?: null, implode("\n", $l['dialects']) ?: null, implode("\n", $l['books']) ?: null, $id]);
        if ($l['under'] !== null) {
            run('INSERT IGNORE INTO derivatives (parent_id, child_id) VALUES (?, ?)', [$ids[$l['under']], $id]);
        }
        if (value('SELECT 1 FROM words WHERE language_id = ? AND by_sound = 1 LIMIT 1', [$id])) {
            continue;
        }
        foreach ($l['words'] as [$meaning, $word, $source]) {
            $meanings[$meaning] ??= meaningId($meaning);
            $from = $data['sources'][$source];
            $new[] = [$id, $meanings[$meaning], $word, wordKey($word), 1, 'ASJP Database 21' . ($from !== '' ? ', from ' . $from : ''), 'https://asjp.clld.org', 'open'];
        }
    }
    foreach (array_chunk($new, 500) as $rows) {
        run('INSERT INTO words (language_id, meaning_id, word, word_key, by_sound, source, source_url, reuse_terms) VALUES ' . implode(',', array_fill(0, count($rows), '(?,?,?,?,?,?,?,?)')), array_merge(...$rows));
    }
    return count($new);
}

/** Loads a word file as drafts. Nobody but admins sees them until they are approved. */
function importDrafts(string $path): int
{
    $data = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    $id = directoryLanguage($data['language'], $data['iso_code'] ?? '');
    if (value('SELECT COUNT(*) FROM words WHERE language_id = ? AND by_sound = 0', [$id])) {
        return 0;
    }
    foreach ($data['words'] as $w) {
        run('INSERT INTO words (language_id, meaning_id, word, word_key, draft, variety, speaker, source, source_place, source_url, reuse_terms, notes) VALUES (?,?,?,?,1,?,?,?,?,?,?,?)',
            [$id, meaningId($w['meaning']), $w['word'], wordKey($w['word']), $w['variety'], $w['speaker'], $w['source'], $w['source_place'], webLink($w['source_url']), $w['reuse_terms'], $w['notes']]);
    }
    return count($data['words']);
}
