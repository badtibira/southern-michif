<?php
declare(strict_types=1);

/** SQL condition: events this visitor may see. Table alias is v. */
function visibleEvents(array &$args): string
{
    $me = me() ? (int)me()['id'] : 0;
    array_push($args, $me, $me, $me);
    return "((v.nation_id IS NULL AND (v.visibility = 'public' OR v.added_by = ?))
        OR (v.nation_id IS NOT NULL AND (v.visibility = 'public'
            OR (v.visibility = 'members' AND v.nation_id IN (SELECT nation_id FROM nation_people WHERE user_id = ?))
            OR v.nation_id IN (SELECT nation_id FROM nation_people WHERE user_id = ? AND role IN ('keeper', 'helper')))))
        AND v.hidden_by_admin = 0 AND (v.nation_id IS NULL OR " . realNation('v.nation_id') . ')';
}

/** Events between two days, with yearly ones moved into that stretch. */
function eventsBetween(string $from, string $to, int $nationId = 0): array
{
    $args = [$to, $from];
    $sql = 'SELECT v.*, n.name nation FROM events v LEFT JOIN nations n ON n.id = v.nation_id WHERE ((v.yearly = 0 AND v.starts_on <= ? AND v.ends_on >= ?) OR v.yearly = 1) AND ' . visibleEvents($args);
    if ($nationId) {
        $sql .= ' AND v.nation_id = ?';
        $args[] = $nationId;
    }
    $out = [];
    foreach (rows($sql, $args) as $v) {
        if (!$v['yearly']) {
            $out[] = $v;
            continue;
        }
        $first = new DateTimeImmutable($v['starts_on']);
        $days = $first->diff(new DateTimeImmutable($v['ends_on']))->days;
        // One year back catches an event that runs over New Year.
        for ($year = max((int)$first->format('Y'), (int)substr($from, 0, 4) - 1); $year <= (int)substr($to, 0, 4); $year++) {
            // February 29 is kept on February 28 in other years.
            $day = min((int)$first->format('j'), (int)date('t', mktime(0, 0, 0, (int)$first->format('n'), 1, $year)));
            $start = new DateTimeImmutable(sprintf('%d-%s-%02d', $year, $first->format('m'), $day));
            $end = $start->modify("+$days days");
            if ($start->format('Y-m-d') <= $to && $end->format('Y-m-d') >= $from) {
                $out[] = ['starts_on' => $start->format('Y-m-d'), 'ends_on' => $end->format('Y-m-d')] + $v;
            }
        }
    }
    usort($out, fn($a, $b) => [$a['starts_on'], $a['start_time'] ?? ''] <=> [$b['starts_on'], $b['start_time'] ?? '']);
    return $out;
}

function eventWhen(array $v): string
{
    $text = date('F j, Y', strtotime($v['starts_on'])) . ($v['ends_on'] !== $v['starts_on'] ? ' to ' . date('F j, Y', strtotime($v['ends_on'])) : '');
    return $text . ($v['start_time'] ? ', ' . date('g:i A', strtotime($v['start_time'])) : '');
}

function eventList(array $events): string
{
    return '<ul class="events">' . implode('', array_map(fn($v) => '<li><a href="' . e(url('event', ['id' => $v['id']])) . '">' . e($v['title']) . '</a> <span class="by">' . eventWhen($v)
        . ($v['place'] ? ', ' . e($v['place']) : '') . '</span>' . ($v['nation'] ? '<small>' . e($v['nation']) . '</small>' : '') . ($v['visibility'] !== 'public' ? ' <span class="tag">' . ($v['nation_id'] ? $v['visibility'] : 'only you') . '</span>' : '') . '</li>', $events)) . '</ul>';
}

/** Whose calendars this person may add to: "me", "site" or a nation's id. */
function calendarChoices(): array
{
    $me = needMe();
    $out = ['me' => 'Just me'];
    if ($me['is_admin']) {
        $out['site'] = 'The whole site';
    }
    foreach (rows("SELECT n.* FROM nations n JOIN nation_people p ON p.nation_id = n.id WHERE p.user_id = ? AND p.role IN ('keeper', 'helper') ORDER BY n.name", [$me['id']]) as $n) {
        if (isStaff($n)) {
            $out[$n['id']] = $n['name'];
        }
    }
    return $out;
}

function page_calendar(): array
{
    $month = preg_match('/^(19|20|21)\d\d-(0[1-9]|1[0-2])$/', input('m')) ? input('m') : date('Y-m');
    $first = new DateTimeImmutable($month . '-01');
    $from = $first->modify('-' . $first->format('w') . ' days');
    $weeks = (int)ceil(((int)$first->format('w') + (int)$first->format('t')) / 7);
    $to = $from->modify('+' . ($weeks * 7 - 1) . ' days');
    $events = eventsBetween($from->format('Y-m-d'), $to->format('Y-m-d'));
    $grid = '';
    for ($w = 0; $w < $weeks; $w++) {
        $grid .= '<tr>';
        for ($d = 0; $d < 7; $d++) {
            $day = $from->modify('+' . ($w * 7 + $d) . ' days');
            $key = $day->format('Y-m-d');
            $here = array_filter($events, fn($v) => $v['starts_on'] <= $key && $v['ends_on'] >= $key);
            $grid .= '<td class="' . ($day->format('Y-m') === $month ? '' : 'other') . ($key === date('Y-m-d') ? ' today' : '') . '"><span class="day">' . $day->format('j') . '</span>'
                . implode('', array_map(fn($v) => '<a href="' . e(url('event', ['id' => $v['id']])) . '">' . e($v['title']) . '</a>', $here)) . '</td>';
        }
        $grid .= '</tr>';
    }
    $inMonth = array_filter($events, fn($v) => $v['starts_on'] <= $first->format('Y-m-t') && $v['ends_on'] >= $first->format('Y-m-d'));
    $link = fn(string $change, string $text) => '<a href="' . e(url('calendar', ['m' => $first->modify($change)->format('Y-m')])) . '">' . $text . '</a>';
    return ['Calendar', '<section class="sheet"><h1>' . $first->format('F Y') . '</h1><p class="pager">' . $link('-1 month', 'Previous month') . ' ' . $link('+1 month', 'Next month') . ' <a href="' . e(url('calendar')) . '">This month</a></p>'
        . (me() ? '<p><a class="cta" href="' . e(url('addevent', ['on' => $month === date('Y-m') ? date('Y-m-d') : $month . '-01'])) . '">Add an event</a></p>' : '<p><a href="' . e(url('login')) . '">Sign in</a> to add events.</p>')
        . '<table class="month"><thead><tr>' . implode('', array_map(fn($d) => '<th scope="col">' . $d . '</th>', ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'])) . '</tr></thead><tbody>' . $grid . '</tbody></table>'
        . '<h2>Events this month</h2>' . ($inMonth ? eventList($inMonth) : '<p>Nothing is on the calendar for ' . $first->format('F') . '.</p>') . '</section>'];
}

function event(int $id): array
{
    $args = [$id];
    return row('SELECT v.*, n.name nation FROM events v LEFT JOIN nations n ON n.id = v.nation_id WHERE v.id = ? AND ' . visibleEvents($args), $args) ?? stop('That event is not here, or it is private.', 404);
}

function canEditEvent(array $v): bool
{
    if (!me()) {
        return false;
    }
    if ($v['nation_id']) {
        return isStaff(nation((int)$v['nation_id']));
    }
    return $v['visibility'] === 'public' ? (bool)me()['is_admin'] : (int)$v['added_by'] === (int)me()['id'];
}

function page_event(): array
{
    $v = event((int)input('id'));
    $edit = canEditEvent($v);
    if (posted()) {
        if (!$edit) {
            stop('You cannot delete that event.', 403);
        }
        run('DELETE FROM events WHERE id = ?', [$v['id']]);
        go('calendar', ['m' => substr($v['starts_on'], 0, 7)], $v['title'] . ' was deleted.');
    }
    $who = $v['nation_id'] ? 'From ' . nationLink(['id' => $v['nation_id'], 'name' => $v['nation']]) : ($v['visibility'] === 'public' ? 'A site event' : 'Only you can see this');
    return [$v['title'], '<section class="sheet"><h1>' . e($v['title']) . '</h1><p>' . eventWhen($v) . ($v['yearly'] ? ', every year' : '') . '</p>' . ($v['place'] ? '<p>' . e($v['place']) . '</p>' : '') . '<p>' . $who
        . ($v['nation_id'] ? ' <span class="tag">' . $v['visibility'] . '</span>' : '') . '</p>' . ($v['details'] ? '<p>' . nl2br(e($v['details'])) . '</p>' : '')
        . ($edit ? '<p><a class="cta" href="' . e(url('editevent', ['id' => $v['id']])) . '">Edit event</a></p>' . form('event', ['id' => $v['id']], '', 'Delete event', 'inline') : '')
        . '<p><a href="' . e(url('calendar', ['m' => substr($v['starts_on'], 0, 7)])) . '">Back to the calendar</a></p></section>'];
}

function page_addevent(): array
{
    return eventForm(null);
}

function page_editevent(): array
{
    $v = event((int)input('id'));
    return canEditEvent($v) ? eventForm($v) : stop('You cannot change that event.', 403);
}

function eventForm(?array $old): array
{
    $choices = calendarChoices();
    $on = preg_match('/^\d{4}-\d\d-\d\d$/', input('on')) ? input('on') : date('Y-m-d');
    $v = $old ?? ['title' => '', 'details' => '', 'place' => '', 'starts_on' => $on, 'ends_on' => '', 'start_time' => '', 'yearly' => 0, 'visibility' => 'members', 'nation_id' => null];
    $whose = $old ? ($v['nation_id'] ?: ($v['visibility'] === 'public' ? 'site' : 'me')) : (isset($choices[input('nation')]) ? input('nation') : 'me');
    $error = '';
    if (posted()) {
        $isDay = fn(string $d) => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
        foreach (['title' => 190, 'place' => 190, 'starts_on' => 10, 'ends_on' => 10, 'start_time' => 5] as $k => $max) {
            $v[$k] = input($k, $max);
        }
        $v['details'] = longInput('details');
        $v['yearly'] = input('yearly') === '1' ? 1 : 0;
        $v['visibility'] = isset(LEVELS[input('visibility')]) ? input('visibility') : 'private';
        $whose = input('whose');
        $end = $v['ends_on'] ?: $v['starts_on'];
        if ($v['title'] === '') {
            $error = 'Give the event a name.';
        } elseif (!$isDay($v['starts_on']) || !$isDay($end)) {
            $error = 'Choose a date.';
        } elseif ($end < $v['starts_on'] || (strtotime($end) - strtotime($v['starts_on'])) / 86400 > 366) {
            $error = 'The last day must be on or after the first day, within a year.';
        } elseif ($v['start_time'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v['start_time'])) {
            $error = 'Give the time as hours and minutes.';
        } elseif (!isset($choices[$whose])) {
            $error = 'Choose a calendar you can add to.';
        } else {
            $seen = $whose === 'me' ? 'private' : ($whose === 'site' ? 'public' : $v['visibility']);
            $set = [ctype_digit((string)$whose) ? (int)$whose : null, $v['title'], $v['details'], $v['place'], $v['starts_on'], $end, $v['start_time'] ?: null, $v['yearly'], $seen];
            if ($old) {
                run('UPDATE events SET nation_id=?, title=?, details=?, place=?, starts_on=?, ends_on=?, start_time=?, yearly=?, visibility=?, added_by=? WHERE id=?', [...$set, $whose === 'me' ? me()['id'] : $old['added_by'], $old['id']]);
            } else {
                run('INSERT INTO events (nation_id, title, details, place, starts_on, ends_on, start_time, yearly, visibility, added_by) VALUES (?,?,?,?,?,?,?,?,?,?)', [...$set, me()['id']]);
            }
            go('calendar', ['m' => substr($v['starts_on'], 0, 7)], $v['title'] . ' was saved.');
        }
    }
    return [$old ? 'Edit event' : 'Add an event', '<section class="sheet"><h1>' . ($old ? 'Edit ' . e($old['title']) : 'Add an event') . '</h1>' . problem($error)
        . form($old ? 'editevent' : 'addevent', $old ? ['id' => $old['id']] : [], field('title', 'Event', $v['title'], 'required maxlength="190"') . field('starts_on', 'First day', $v['starts_on'], 'type="date" required')
            . field('ends_on', 'Last day', $v['ends_on'], 'type="date"', 'Leave empty for one day.') . field('start_time', 'Start time', substr((string)$v['start_time'], 0, 5), 'type="time"', 'Leave empty for all day.')
            . choose('yearly', 'Repeats', ['0' => 'No', '1' => 'Every year on this date'], (string)$v['yearly']) . field('place', 'Where', $v['place'], 'maxlength="190"') . area('details', 'Details', (string)$v['details'])
            . choose('whose', 'Whose calendar?', $choices, (string)$whose)
            . (array_filter(array_keys($choices), 'is_int') ? choose('visibility', 'For a nation’s event, who can see it?', LEVELS, $v['visibility']) : ''), 'Save event', 'short') . '</section>'];
}
