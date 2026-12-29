<?php
declare(strict_types=1);

const SEEN_BY = ['public' => 'Everyone', 'private' => 'Only its owner and invited people'];

function page_branch(): array
{
    $me = needMe();
    $start = (int)input('from') ? pickLabel(language((int)input('from'))) : input('start');
    $tribe = (int)input('nation') && ctype_digit(input('nation')) ? nationLabel(row('SELECT * FROM nations WHERE id = ?', [(int)input('nation')]) ?? stop('That tribe is not here.', 404)) : input('nation');
    $error = '';
    if (posted()) {
        $nation = pickedNation(input('nation'));
        $official = input('official') === '1';
        if ($official && !($nation && isStaff($nation, true))) {
            stop('Only the nation’s keepers can start its own database.', 403);
        }
        $from = picked(input('start'));
        $name = input('name', 150);
        if ($name === '') {
            $error = 'Give your branch a name.';
        } elseif (!allowed('branch', (string)$me['id'], 30, 86400)) {
            $error = 'You have made 30 branches today. Try again tomorrow.';
        } else {
            db()->beginTransaction();
            run('INSERT INTO languages (name, owner_id, branched_from, nation_id, official, family, about, visibility) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$name, $official ? null : $me['id'], $from['id'] ?? null, $nation['id'] ?? null, $official ? 1 : 0, $from['family'] ?? '', longInput('about'), input('visibility') === 'public' ? 'public' : 'private']);
            $id = (int)db()->lastInsertId();
            if ($from && input('copy') === 'yes') {
                // Copies keep their speaker, source and reuse terms.
                run('INSERT INTO words (language_id, meaning_id, word, word_key, by_sound, variety, speaker, source, source_place, source_url, reuse_terms, notes, added_by)
                     SELECT ?, meaning_id, word, word_key, by_sound, variety, speaker, source, source_place, source_url, reuse_terms, notes, added_by FROM words WHERE language_id = ? AND draft = 0', [$id, $from['id']]);
            }
            db()->commit();
            go('language', ['id' => $id], 'Your branch is ready.');
        }
    }
    return ['Start a branch', '<section class="sheet"><h1>Start a branch</h1><p>This makes your own copy of a language to build on. The original does not change.' . (input('official') === '1' ? ' This one will be the nation’s own database, run by its keepers and helpers.' : '') . '</p>' . problem($error)
        . form('branch', [], (input('official') === '1' ? '<input type="hidden" name="official" value="1">' : '') . field('name', 'Name of your language or dialect', input('name', 150), 'required maxlength="150"') . letterPad('name')
            . field('nation', 'Tribe or nation (optional)', $tribe, 'list="nations" autocomplete="off"', 'Your branch appears in this tribe’s section. Start typing and pick from the list.') . nationOptions()
            . field('start', 'Branch from (optional)', $start, 'list="languages" autocomplete="off"', 'Start typing and pick from the list. Leave empty to start fresh.') . languageList()
            . choose('copy', 'Bring its words with it?', ['yes' => 'Yes, with their speakers and sources', 'no' => 'No, start empty'], input('copy') ?: 'yes')
            . area('about', 'About it: where it is spoken, by whom', longInput('about')) . choose('visibility', 'Who can see it?', SEEN_BY, input('visibility') ?: 'public'), 'Create branch', 'short') . '</section>'];
}

function managed(): array
{
    needMe();
    $l = language((int)input('id'));
    return canManage($l) ? $l : stop('Only the owner of this language can do that.', 403);
}

function page_derivative(): array
{
    $l = managed();
    if (posted()) {
        if (input('remove') !== '') {
            run('DELETE FROM derivatives WHERE parent_id = ? AND child_id = ?', [$l['id'], (int)input('remove')]);
        } elseif ($child = picked(input('child'))) {
            if ((int)$child['id'] === (int)$l['id']) {
                stop('A language cannot be placed under itself.');
            }
            run('INSERT IGNORE INTO derivatives (parent_id, child_id, added_by) VALUES (?, ?, ?)', [$l['id'], $child['id'], me()['id']]);
        }
    }
    go('language', ['id' => $l['id']], 'Saved.');
}

function page_settings(): array
{
    $l = managed();
    $id = (int)$l['id'];
    $error = '';
    if (posted()) {
        switch (input('do')) {
            case 'details':
                if (input('name', 150) === '') {
                    $error = 'The name cannot be empty.';
                    break;
                }
                run('UPDATE languages SET name = ?, about = ?, visibility = ?, nation_id = ? WHERE id = ?', [input('name', 150), longInput('about'), input('visibility') === 'public' ? 'public' : 'private', $l['official'] ? $l['nation_id'] : (pickedNation(input('nation'))['id'] ?? null), $id]);
                go('language', ['id' => $id], 'Settings saved.');
            case 'invite':
                $u = row('SELECT id FROM users WHERE handle = ? AND suspended = 0', [ltrim(strtolower(input('handle', 31)), '@')]);
                if (!$u) {
                    $error = 'No profile has that address. Ask the person for the address on their profile.';
                    break;
                }
                run('INSERT IGNORE INTO language_editors (language_id, user_id) VALUES (?, ?)', [$id, $u['id']]);
                go('settings', ['id' => $id], 'Added.');
            case 'uninvite':
                run('DELETE FROM language_editors WHERE language_id = ? AND user_id = ?', [$id, (int)input('user')]);
                go('settings', ['id' => $id], 'Removed.');
            case 'delete':
                if (input('confirm', 150) !== $l['name']) {
                    $error = 'To delete, type the name exactly as shown.';
                    break;
                }
                run('DELETE FROM languages WHERE id = ?', [$id]);
                go('profile', [], $l['name'] . ' was deleted.');
        }
    }
    $shared = isShared($l);
    $tribe = $l['nation_id'] ? nationLabel(row('SELECT * FROM nations WHERE id = ?', [$l['nation_id']])) : '';
    $do = fn(string $v) => '<input type="hidden" name="do" value="' . $v . '">';
    $editors = '';
    foreach (rows('SELECT u.id, u.handle, u.display_name FROM language_editors e JOIN users u ON u.id = e.user_id WHERE e.language_id = ? ORDER BY u.display_name', [$id]) as $u) {
        $editors .= '<li>' . personLink($u) . form('settings', ['id' => $id], $do('uninvite') . '<input type="hidden" name="user" value="' . $u['id'] . '">', 'Remove', 'inline') . '</li>';
    }
    return ['Settings', '<section class="sheet"><h1>Settings for ' . e($l['name']) . '</h1><p><a href="' . e(url('language', ['id' => $id])) . '">Back to ' . e($l['name']) . '</a></p>' . problem($error)
        . form('settings', ['id' => $id], $do('details') . field('name', 'Name', $l['name'], 'required maxlength="150"') . ($l['official'] ? '' : field('nation', 'Tribe or nation (optional)', $tribe, 'list="nations" autocomplete="off"') . nationOptions()) . area('about', 'About it', (string)$l['about']) . choose('visibility', 'Who can see it?', SEEN_BY, $l['visibility']), 'Save settings', 'short')
        . '<h2>' . ($shared ? 'People who check words' : 'People who can add and change words') . '</h2>' . ($shared ? '<p>Choose people who know this language. They approve or decline what others suggest, but never their own words.</p>' : '') . ($editors ? '<ul class="plain">' . $editors . '</ul>' : '<p>Nobody else yet.</p>')
        . form('settings', ['id' => $id], $do('invite') . field('handle', 'Their profile address', '', 'required maxlength="31"'), $shared ? 'Add checker' : 'Add editor', 'short')
        . '<h2>Delete</h2><p>This removes the language and its ' . value('SELECT COUNT(*) FROM words WHERE language_id = ?', [$id]) . ' words for good. Branches other people made from it stay.</p>'
        . form('settings', ['id' => $id], $do('delete') . field('confirm', 'Type ' . $l['name'] . ' to confirm', '', 'required autocomplete="off"'), 'Delete for good', 'short') . '</section>'];
}
