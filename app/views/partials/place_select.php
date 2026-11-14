<?php
/**
 * One place picker for the whole site, grouped the way people think: each main city is a heading, with
 * "All of <city>", the city itself, then its towns A–Z. Native <select> + <optgroup>, so phones show their own
 * picker with city headings.
 *
 * $mode   'search' — name="place", values c<id> (city + its towns) / t<id> (just this place), with counts
 *         'scope'  — values are ids; a main city means the city and its towns (office filter)
 *         'exact'  — values are ids of one place; no "All of" (a listing or office is in one place)
 * $id, $name, $selected (string), $empty (label of the empty option, '' = none), $required, $attrs (extra HTML)
 */
$mode ??= 'exact';
$selected = (string) ($selected ?? '');
$empty ??= '';
$counts = $mode === 'search' ? live_counts_by_city() : [];
$n = static function (array $ids) use ($mode, $counts): string {
    if ($mode !== 'search') {
        return '';
    }
    $sum = 0;
    foreach ($ids as $i) {
        $sum += (int) ($counts[$i] ?? 0);
    }
    return $sum > 0 ? ' (' . $sum . ')' : '';   // empty places show just their name — a list of "(0)" reads as noise
};
$opt = static function (string $value, string $label) use ($selected): string {
    return '<option value="' . e($value) . '"' . ($value === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
};
$towns = static function (int $mainId): array {
    $list = city_towns($mainId);
    usort($list, static fn($a, $b) => strcmp(city_name($a), city_name($b)));
    return $list;
};
?>
<select id="<?= e($id) ?>" name="<?= e($name) ?>"<?= !empty($required) ? ' required' : '' ?><?= $attrs ?? '' ?>>
    <?php if ($empty !== ''): ?><option value=""><?= e($empty) ?></option><?php endif; ?>
    <?php foreach (main_cities() as $m):
        $mid = (int) $m['id'];
        $list = $towns($mid);
        $mname = city_name($m);
        $scope = [$mid, ...array_map(static fn($t) => (int) $t['id'], $list)];
        if (!$list) {      // a city without towns (Kirkuk): one plain option
            echo $opt($mode === 'search' ? 'c' . $mid : (string) $mid, $mname . $n([$mid]));
            continue;
        } ?>
        <optgroup label="<?= e($mname) ?>">
            <?php
            if ($mode === 'search') {
                echo $opt('c' . $mid, t('all_of_city', ['city' => $mname]) . $n($scope));
                echo $opt('t' . $mid, t('city_centre', ['city' => $mname]) . $n([$mid]));
            } elseif ($mode === 'scope') {
                echo $opt((string) $mid, t('all_of_city', ['city' => $mname]));
            } else {
                echo $opt((string) $mid, t('city_centre', ['city' => $mname]));
            }
            foreach ($list as $tw) {
                $tid = (int) $tw['id'];
                echo $opt($mode === 'search' ? 't' . $tid : (string) $tid, city_name($tw) . $n([$tid]));
            }
            ?>
        </optgroup>
    <?php endforeach; ?>
</select>
