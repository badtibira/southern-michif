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

/** Loads a word file into an empty directory language. */
function importWords(string $path): int
{
    $data = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    $id = directoryLanguage($data['language'], $data['iso_code'] ?? '');
    run('UPDATE languages SET about = COALESCE(about, ?) WHERE id = ?', [$data['about'] ?? null, $id]);
    if (value('SELECT COUNT(*) FROM words WHERE language_id = ?', [$id])) {
        return 0;
    }
    foreach ($data['words'] as $w) {
        run('INSERT INTO words (language_id, meaning_id, word, variety, speaker, source, source_place, source_url, reuse_terms, notes) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$id, meaningId($w['meaning']), $w['word'], $w['variety'], $w['speaker'], $w['source'], $w['source_place'], webLink($w['source_url']), $w['reuse_terms'], $w['notes']]);
    }
    return count($data['words']);
}
