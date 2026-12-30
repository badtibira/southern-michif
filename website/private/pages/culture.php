<?php
declare(strict_types=1);

const KINDS = ['language' => 'Words or talking', 'song' => 'Song', 'story' => 'Story or oral history', 'art' => 'Art', 'place' => 'Place', 'document' => 'Document or writing', 'other' => 'Something else'];

function itemList(array $items): string
{
    $out = '<div class="scroll"><table><thead><tr><th>Title</th><th>Kind</th><th>Seen by</th></tr></thead><tbody>';
    foreach ($items as $i) {
        $out .= '<tr><td><a href="' . e(url('item', ['id' => $i['id']])) . '">' . e($i['title']) . '</a>' . ($i['people'] ? '<small>' . e($i['people']) . '</small>' : '') . '</td><td>' . KINDS[$i['kind']]
            . ($i['files'] ? '<small>' . $i['files'] . ((int)$i['files'] === 1 ? ' file' : ' files') . '</small>' : '') . '</td><td>' . LEVEL_NAMES[$i['visibility']] . '</td></tr>';
    }
    return $out . '</tbody></table></div>';
}

/** Loads an item this visitor may see. Everyone else gets the same answer as for one that does not exist. */
function item(int $id): array
{
    $i = row('SELECT * FROM culture_items WHERE id = ?', [$id]);
    if ($i) {
        nation((int)$i['nation_id']);
    }
    $ok = $i && canSeeLevel((int)$i['nation_id'], $i['visibility']) && (!$i['hidden_by_admin'] || canSeeLevel((int)$i['nation_id'], 'private') || (me() && me()['is_admin']));
    return $ok ? $i : stop('That item is not here, or it is private.', 404);
}

function megabytes(int $bytes): string
{
    return $bytes < 1048576 ? max(1, round($bytes / 1024)) . ' KB' : number_format($bytes / 1048576, 1) . ' MB';
}

function page_item(): array
{
    $i = item((int)input('id'));
    $n = nation((int)$i['nation_id']);
    $staff = isStaff($n);
    if (posted()) {
        if (input('do') === 'hide' && me() && me()['is_admin'] && $i['visibility'] === 'public') {
            run('UPDATE culture_items SET hidden_by_admin = 1 - hidden_by_admin WHERE id = ?', [$i['id']]);
            go('nation', ['id' => $n['id']], 'Changed.');
        }
        if (!$staff) {
            stop('Only the nation’s managers and helpers can do that.', 403);
        }
        if (input('do') === 'dropfile') {
            dropFiles((int)$i['id'], (int)input('file'));
            go('item', ['id' => $i['id']], 'File deleted.');
        }
        if (input('do') === 'delete') {
            dropFiles((int)$i['id']);
            run('DELETE FROM culture_items WHERE id = ?', [$i['id']]);
            go('nation', ['id' => $n['id']], $i['title'] . ' was deleted.');
        }
    }
    $out = '<section class="sheet"><h1>' . e($i['title']) . '</h1><p>' . KINDS[$i['kind']] . ', kept by ' . nationLink($n) . ' ' . seenBy($i['visibility']) . ($i['hidden_by_admin'] ? ' <span class="tag">hidden by an admin</span>' : '') . '</p>'
        . ($i['people'] ? '<p>' . e($i['people']) . ($i['made_on'] ? ', ' . e($i['made_on']) : '') . '</p>' : ($i['made_on'] ? '<p>' . e($i['made_on']) . '</p>' : ''));
    foreach (rows('SELECT * FROM culture_files WHERE item_id = ? ORDER BY id', [$i['id']]) as $f) {
        $src = e(url('file', ['id' => $f['id']]));
        $type = strtok($f['mime'], '/');
        $out .= '<figure>' . match ($type) {
            'audio' => '<audio controls preload="metadata" src="' . $src . '"></audio>',
            'video' => '<video controls preload="metadata" src="' . $src . '"></video>',
            'image' => '<img src="' . $src . '" alt="' . e($i['title']) . '" loading="lazy">',
            default => '',
        } . '<figcaption>' . ($type === 'audio' || $type === 'video' || $type === 'image' ? e($f['name']) : '<a href="' . $src . '" download>' . e($f['name']) . '</a>') . ', ' . megabytes((int)$f['bytes'])
            . ($staff ? form('item', ['id' => $i['id']], '<input type="hidden" name="do" value="dropfile"><input type="hidden" name="file" value="' . $f['id'] . '">', 'Delete file', 'inline') : '') . '</figcaption></figure>';
    }
    $sound = (bool)value("SELECT 1 FROM culture_files WHERE item_id = ? AND (mime LIKE 'audio/%' OR mime LIKE 'video/%') LIMIT 1", [$i['id']]);
    if ($staff && $sound) {
        $out .= '<p><a class="cta" href="' . e(url('typeup', ['id' => $i['id']])) . '">' . ($i['body'] ? 'Change what is typed up' : 'Type it up') . '</a></p>';
    }
    $out .= $i['body'] ? '<p>' . nl2br(e($i['body'])) . '</p>' : '';
    if ($i['latitude'] !== null && canSeeLevel((int)$n['id'], $i['place_visibility'])) {
        $out .= '<p>Location: ' . (float)$i['latitude'] . ', ' . (float)$i['longitude'] . ' ' . seenBy($i['place_visibility']) . '</p>';
    }
    if ($i['language_id']) {
        $args = [$i['language_id']];
        $l = row('SELECT ' . LANG_COLUMNS . ' FROM languages l ' . LANG_JOINS . ' WHERE l.id = ? AND ' . visible($args), $args);
        $out .= $l ? '<p>Language: ' . langLink($l) . '</p>' : '';
    }
    if ($staff) {
        $limit = (int)config('nation_storage_mb', 2048);
        $out .= '<p>Agreement: ' . e($i['consent']) . '</p><div class="recorder" data-item="' . $i['id'] . '" data-token="' . e($_SESSION['token']) . '"><h2>Add a recording or file</h2>'
            . '<p>Sound, video, pictures, PDF or plain text, up to ' . (int)config('file_max_mb', 500) . ' MB each. Location details that phones hide in photos, sound and video are removed.</p>'
            . '<p class="actions"><button type="button" class="go" data-record="audio">Record sound</button><button type="button" class="go" data-record="video">Record video</button><label class="go">Choose a file<input type="file" class="sr" data-upload accept="audio/*,video/*,image/jpeg,image/png,image/webp,application/pdf,text/plain"></label></p>'
            . '<video class="live" muted playsinline hidden></video><p data-status role="status"></p><p>' . megabytes(nationBytes((int)$n['id'])) . ' of ' . number_format($limit) . ' MB used by this nation.</p></div>'
            . '<p class="actions"><a class="cta" href="' . e(url('edititem', ['id' => $i['id']])) . '">Edit details, or change who can see it</a></p>'
            . form('item', ['id' => $i['id']], '<input type="hidden" name="do" value="delete">', 'Delete this and its files for good', 'inline');
    } elseif (me() && me()['is_admin'] && $i['visibility'] === 'public') {
        $out .= form('item', ['id' => $i['id']], '<input type="hidden" name="do" value="hide">', $i['hidden_by_admin'] ? 'Show again' : 'Hide from the public', 'inline');
    }
    return [$i['title'], $out . '</section>'];
}

function page_additem(): array
{
    return itemForm(nation((int)input('nation')), null);
}

function page_edititem(): array
{
    $i = item((int)input('id'));
    return itemForm(nation((int)$i['nation_id']), $i);
}

function itemForm(array $n, ?array $i): array
{
    needMe();
    if (!isStaff($n)) {
        stop('Only the nation’s managers and helpers can do that.', 403);
    }
    $v = $i ?? ['kind' => 'language', 'title' => '', 'body' => '', 'people' => '', 'made_on' => '', 'language_id' => null, 'consent' => '', 'visibility' => 'private', 'latitude' => '', 'longitude' => '', 'place_visibility' => 'private'];
    $language = $v['language_id'] && value('SELECT 1 FROM languages WHERE id = ?', [$v['language_id']]) ? '#' . $v['language_id'] : '';
    $error = '';
    if (posted()) {
        foreach (['title' => 190, 'people' => 255, 'made_on' => 60, 'consent' => 255, 'latitude' => 20, 'longitude' => 20] as $k => $max) {
            $v[$k] = input($k, $max);
        }
        $v['body'] = longInput('body', 200000);
        $v['kind'] = isset(KINDS[input('kind')]) ? input('kind') : 'other';
        foreach (['visibility', 'place_visibility'] as $k) {
            $v[$k] = isset(LEVELS[input($k)]) ? input($k) : 'private';
        }
        $language = input('language');
        $placed = $v['latitude'] !== '' || $v['longitude'] !== '';
        if ($v['title'] === '') {
            $error = 'Give it a title.';
        } elseif ($v['consent'] === '') {
            $error = 'Say who agreed to this being kept here. Do not add it if they have not agreed.';
        } elseif ($placed && !(is_numeric($v['latitude']) && is_numeric($v['longitude']) && abs((float)$v['latitude']) <= 90 && abs((float)$v['longitude']) <= 180)) {
            $error = 'Give the location as two numbers, such as 48.8577 and -100.0650.';
        } else {
            $set = [$v['kind'], $v['title'], $v['body'], $v['people'], $v['made_on'], picked($language)['id'] ?? null, $v['consent'], $v['visibility'], $placed ? $v['latitude'] : null, $placed ? $v['longitude'] : null, $v['place_visibility']];
            if ($i) {
                run('UPDATE culture_items SET kind=?, title=?, body=?, people=?, made_on=?, language_id=?, consent=?, visibility=?, latitude=?, longitude=?, place_visibility=? WHERE id=?', [...$set, $i['id']]);
                go('item', ['id' => $i['id']], 'Saved.');
            }
            run('INSERT INTO culture_items (kind, title, body, people, made_on, language_id, consent, visibility, latitude, longitude, place_visibility, nation_id, added_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$set, $n['id'], me()['id']]);
            go('item', ['id' => (int)db()->lastInsertId()], 'Saved. Now add a recording or file, if there is one.');
        }
    }
    return [$i ? 'Edit details' : 'Add a story, song, picture or document', '<section class="sheet"><h1>' . ($i ? 'Edit ' . e($i['title']) : 'Add a story, song, picture or document') . '</h1><p>Kept by ' . nationLink($n) . '</p>' . problem($error)
        . form($i ? 'edititem' : 'additem', $i ? ['id' => $i['id']] : ['nation' => $n['id']], choose('kind', 'What is it?', KINDS, $v['kind']) . field('title', 'Title', $v['title'], 'required maxlength="190"')
            . field('people', 'Who is speaking, singing or made it', $v['people'], 'maxlength="255"')
            . '<div class="field"><label for="f-body">Words, story or description</label><textarea id="f-body" name="body" rows="10">' . e($v['body']) . '</textarea></div>'
            . field('consent', 'Who agreed to this being recorded and kept here?', $v['consent'], 'required maxlength="255"', 'Name the person or family, and how they agreed. Only our managers and helpers see this.')
            . whoSees('visibility', 'Who can see it?', $v['visibility'])
            . '<details class="more"' . ($v['made_on'] || $language || (string)$v['latitude'] !== '' || (string)$v['longitude'] !== '' ? ' open' : '') . '><summary>More details: when, language, location</summary>' . field('made_on', 'When', $v['made_on'], 'maxlength="60"')
            . field('language', 'Language', $language, 'list="languages" autocomplete="off"', 'Optional. Start typing and pick from the list.') . languageList()
            . '<fieldset class="place"><legend>Location (optional)</legend><p>Public locations can put burial grounds and sacred places at risk. The location has its own setting and starts on “Only us”, even when the rest is public.</p>'
            . field('latitude', 'Latitude', (string)$v['latitude'], 'inputmode="decimal"') . field('longitude', 'Longitude', (string)$v['longitude'], 'inputmode="decimal"')
            . '<button type="button" class="as-link" data-locate>Use where I am now</button>' . whoSees('place_visibility', 'Who can see the location?', $v['place_visibility']) . '</fieldset></details>', $i ? 'Save details' : 'Save and add recordings', 'short') . '</section>'];
}

function page_file(): array
{
    $f = row('SELECT * FROM culture_files WHERE id = ?', [(int)input('id')]) ?? stop('That file is not here.', 404);
    item((int)$f['item_id']);
    sendFile($f);
}

/** Takes a file in small parts, so the host's upload limit does not matter. Answers in JSON. */
function page_upload(): array
{
    header('Content-Type: application/json');
    $answer = function (array $a, int $status = 200): never {
        http_response_code($status);
        echo json_encode($a);
        exit;
    };
    try {
        if (!posted()) {
            stop('Send this as a form.', 405);
        }
        $i = item((int)input('item'));
        $n = nation((int)$i['nation_id']);
        if (!isStaff($n)) {
            stop('Only the nation’s managers and helpers can add files.', 403);
        }
        $key = input('key', 32);
        $at = (int)input('at');
        $total = (int)input('total');
        $part = $_FILES['part']['tmp_name'] ?? '';
        if (!preg_match('/^[a-f0-9]{32}$/', $key) || !is_uploaded_file($part)) {
            stop('That part did not arrive. Try again.');
        }
        if ($total < 1 || $total > (int)config('file_max_mb', 500) * 1048576) {
            stop('That file is larger than ' . (int)config('file_max_mb', 500) . ' MB.');
        }
        if (nationBytes((int)$n['id']) + $total > (int)config('nation_storage_mb', 2048) * 1048576) {
            stop('This nation’s storage is full. Delete something or ask the site admin for more.');
        }
        foreach (glob(mediaPath('*.part')) as $old) {
            if (filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }
        // The name ties an unfinished upload to this person and item, so nobody else can add to it.
        $temp = mediaPath(hash('sha256', $key . '|' . me()['id'] . '|' . $i['id']) . '.part');
        $have = is_file($temp) ? filesize($temp) : 0;
        if ($at !== $have || $have + filesize($part) > $total) {
            @unlink($temp);
            stop('The upload got out of step. Try again.', 409);
        }
        file_put_contents($temp, file_get_contents($part), FILE_APPEND | LOCK_EX);
        clearstatcache();
        if (filesize($temp) < $total) {
            $answer(['next' => filesize($temp)]);
        }
        $mime = MEDIA[(new finfo(FILEINFO_MIME_TYPE))->file($temp)] ?? '';
        if (in_array($mime, ['video/webm', 'video/mp4'], true) && str_starts_with(input('type'), 'audio/')) {
            $mime = 'audio/' . substr($mime, 6);
        }
        if ($mime === '' || (str_starts_with($mime, 'image/') && !cleanPicture($temp, $mime))) {
            @unlink($temp);
            stop('That kind of file cannot be added. Use sound, video, JPEG, PNG, WebP, PDF or plain text.');
        }
        if (preg_match('~^(audio|video)/~', $mime)) {
            cleanCoordinates($temp);
        }
        $stored = bin2hex(random_bytes(16));
        rename($temp, mediaPath($stored));
        clearstatcache();
        run('INSERT INTO culture_files (item_id, stored_name, name, mime, bytes) VALUES (?, ?, ?, ?, ?)', [$i['id'], $stored, input('name') ?: 'recording', $mime, filesize(mediaPath($stored))]);
        $answer(['done' => true]);
    } catch (Problem $x) {
        $answer(['error' => $x->getMessage()], $x->getCode());
    }
}
